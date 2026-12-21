<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE participation_revisions (
                id bigserial PRIMARY KEY,
                kind varchar(16) NOT NULL CHECK (kind IN ('individual','family','group')),
                family_roster_id bigint REFERENCES family_rosters ON DELETE RESTRICT,
                study_group_id bigint REFERENCES study_groups ON DELETE RESTRICT,
                version integer NOT NULL CHECK (version > 0),
                tutor_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                payer_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                customer_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                format varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (format LIKE 'format%'),
                language varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (language LIKE 'teach%'),
                created_at timestamptz NOT NULL DEFAULT now(),
                CHECK ((family_roster_id IS NULL) = (kind = 'group') AND (study_group_id IS NOT NULL) = (kind = 'group')),
                CHECK (tutor_id <> customer_id AND tutor_id <> payer_id AND (kind <> 'group' OR payer_id = customer_id))
            );
            CREATE INDEX participation_family ON participation_revisions (family_roster_id, version);
            CREATE INDEX participation_group ON participation_revisions (study_group_id, version);
            CREATE INDEX participation_host ON participation_revisions (tutor_id, id);
            CREATE TABLE participation_members (
                id bigserial PRIMARY KEY,
                revision_id bigint NOT NULL REFERENCES participation_revisions DEFERRABLE INITIALLY DEFERRED,
                user_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                guardian_link_id bigint REFERENCES guardian_links ON DELETE RESTRICT,
                grade varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (grade LIKE 'grade%'),
                UNIQUE (revision_id, user_id)
            );
            CREATE INDEX participation_link ON participation_members (guardian_link_id, revision_id);
            CREATE INDEX participation_learner ON participation_members (user_id, revision_id);
            CREATE TABLE participation_subjects (
                member_id bigint NOT NULL REFERENCES participation_members ON DELETE RESTRICT,
                subject varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (subject LIKE 'subject%'),
                PRIMARY KEY(member_id, subject)
            );

            -- Insert the header last. Its presence seals the roster, including against later additions.
            CREATE OR REPLACE FUNCTION borututor_open_roster() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE parent_id bigint;
            BEGIN
                IF TG_TABLE_NAME = 'participation_members' THEN
                    parent_id := NEW.revision_id;
                ELSE
                    SELECT revision_id INTO STRICT parent_id FROM participation_members WHERE id = NEW.member_id;
                END IF;
                IF EXISTS (SELECT FROM participation_revisions WHERE id = parent_id) THEN
                    RAISE EXCEPTION 'Participation roster is sealed';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER open_participants BEFORE INSERT ON participation_members
                FOR EACH ROW EXECUTE FUNCTION borututor_open_roster();
            CREATE TRIGGER open_subjects BEFORE INSERT ON participation_subjects
                FOR EACH ROW EXECUTE FUNCTION borututor_open_roster();
            SQL);
        foreach (['participation_revisions', 'participation_members', 'participation_subjects'] as $table) {
            DB::statement("CREATE TRIGGER sealed_history BEFORE UPDATE OR DELETE OR TRUNCATE ON $table
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history()");
        }
    }

    public function down(): void
    {
        if (DB::table('participation_revisions')->exists()) {
            throw new LogicException('Retain sealed participation history.');
        }
        DB::statement('DROP TABLE participation_subjects, participation_members, participation_revisions');
        DB::statement('DROP FUNCTION borututor_open_roster()');
    }
};
