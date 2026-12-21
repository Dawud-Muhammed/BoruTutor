<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutoring_requests (
                id bigserial PRIMARY KEY,
                public_id uuid UNIQUE NOT NULL,
                creator_id bigint NOT NULL REFERENCES users,
                customer_id bigint NOT NULL REFERENCES users,
                payer_id bigint NOT NULL REFERENCES users,
                target_id bigint REFERENCES users,
                status varchar(12) NOT NULL CHECK (status IN ('draft','open','closed','withdrawn','hired')),
                revision integer NOT NULL CHECK (revision >= 1),
                version integer NOT NULL CHECK (version >= revision),
                published_at timestamptz,
                created_at timestamptz NOT NULL,
                updated_at timestamptz NOT NULL,
                CHECK (target_id NOT IN (creator_id, customer_id, payer_id)),
                CHECK ((status = 'draft' AND published_at IS NULL) OR status = 'withdrawn'
                    OR (status IN ('open','closed','hired') AND published_at IS NOT NULL))
            );
            CREATE INDEX request_creator ON tutoring_requests(creator_id,id DESC);
            CREATE INDEX request_customer ON tutoring_requests(customer_id,status,id DESC);
            CREATE INDEX request_target ON tutoring_requests(target_id) WHERE target_id IS NOT NULL;
            CREATE INDEX request_market ON tutoring_requests(published_at DESC, id DESC)
                WHERE status='open' AND target_id IS NULL;

            CREATE TABLE request_revisions (
                id bigserial PRIMARY KEY,
                request_id bigint NOT NULL REFERENCES tutoring_requests,
                revision integer NOT NULL CHECK (revision > 0),
                author_id bigint NOT NULL REFERENCES users,
                operation_id uuid NOT NULL,
                fingerprint char(64) NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                kind varchar(12) NOT NULL CHECK (kind IN ('self','linked','family','group')),
                source_version integer,
                family_roster_id bigint REFERENCES family_rosters,
                study_group_id bigint REFERENCES study_groups,
                learner_count integer NOT NULL CHECK (learner_count > 0),
                title varchar(100),
                brief varchar(600),
                objective varchar(400),
                language varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (language LIKE 'teach%'),
                method varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (method LIKE 'method%'),
                format varchar(48) NOT NULL REFERENCES reference_values(code),
                area varchar(48),
                days jsonb NOT NULL CHECK (jsonb_typeof(days)='array' AND jsonb_array_length(days) BETWEEN 1 AND 7),
                starts smallint NOT NULL CHECK (starts BETWEEN 0 AND 1439),
                ends smallint NOT NULL CHECK (ends BETWEEN 1 AND 1440),
                start_date date NOT NULL,
                timezone varchar(32) NOT NULL DEFAULT 'Africa/Addis_Ababa' CHECK (timezone='Africa/Addis_Ababa'),
                duration smallint NOT NULL CHECK (duration BETWEEN 15 AND 240 AND starts+duration<=ends),
                frequency smallint NOT NULL CHECK (frequency BETWEEN 1 AND jsonb_array_length(days)),
                sessions smallint NOT NULL CHECK (sessions BETWEEN frequency AND 32767),
                calendar varchar(12) NOT NULL CHECK (calendar IN ('gregorian','ethiopian')),
                unit varchar(12) NOT NULL CHECK (unit IN ('session','hour','week','month')),
                amount_santim bigint CHECK (amount_santim BETWEEN 1 AND 999999999999999),
                per_person boolean NOT NULL,
                support jsonb NOT NULL DEFAULT '[]' CHECK (jsonb_typeof(support)='array'),
                private_support text,
                UNIQUE (request_id,revision),
                UNIQUE (author_id,operation_id),
                CHECK ((kind IN ('self','linked') AND family_roster_id IS NULL AND study_group_id IS NULL
                        AND learner_count=1 AND source_version IS NULL AND NOT per_person)
                    OR (kind='family' AND family_roster_id IS NOT NULL AND study_group_id IS NULL
                        AND learner_count>=2 AND source_version IS NOT NULL)
                    OR (kind='group' AND study_group_id IS NOT NULL AND family_roster_id IS NULL
                        AND learner_count>=2 AND source_version IS NOT NULL)),
                CHECK ((format='formatOnline' AND area IS NULL) OR (format='formatInPerson' AND area IS NOT NULL)),
                CHECK (unit<>'session' OR sessions=1),
                CHECK (unit<>'week' OR sessions=frequency),
                CHECK (unit<>'month' OR sessions<=frequency*5),
                CHECK (NOT per_person OR amount_santim <= 9223372036854775807 / learner_count)
            );
            ALTER TABLE tutoring_requests ADD CONSTRAINT request_current_revision FOREIGN KEY(id,revision)
                REFERENCES request_revisions(request_id,revision) DEFERRABLE INITIALLY DEFERRED;
            CREATE INDEX request_search ON request_revisions(format,language,unit,request_id);
            CREATE INDEX request_plan ON request_revisions(family_roster_id) WHERE family_roster_id IS NOT NULL;
            CREATE INDEX request_group ON request_revisions(study_group_id) WHERE study_group_id IS NOT NULL;

            CREATE TABLE request_requirements (
                revision_id bigint NOT NULL REFERENCES request_revisions,
                user_id bigint NOT NULL REFERENCES users,
                guardian_link_id bigint REFERENCES guardian_links,
                subject varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (subject LIKE 'subject%'),
                grade varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (grade LIKE 'grade%'),
                PRIMARY KEY (revision_id,user_id,subject,grade)
            );
            CREATE INDEX request_subject_grade ON request_requirements(subject,grade,revision_id);
            CREATE INDEX request_learner ON request_requirements(user_id,revision_id);
            CREATE TRIGGER preserve_request_revisions BEFORE UPDATE OR DELETE ON request_revisions
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER preserve_request_requirements BEFORE UPDATE OR DELETE ON request_requirements
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER preserve_request_roles BEFORE UPDATE OF creator_id,customer_id,payer_id,target_id,public_id ON tutoring_requests
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutoring_requests')->exists()) {
            throw new LogicException('Preserve tutoring requests and revisions before rollback.');
        }
        DB::statement('DROP TABLE request_requirements,request_revisions,tutoring_requests');
    }
};
