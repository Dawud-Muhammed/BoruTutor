<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE guardian_links (
                id bigserial PRIMARY KEY,
                guardian_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                learner_id bigint REFERENCES users ON DELETE SET NULL,
                target_hash char(64) NOT NULL,
                target_suffix char(4) NOT NULL CHECK (target_suffix ~ '^[0-9]{4}$'),
                status varchar(12) NOT NULL DEFAULT 'pending',
                expires_at timestamptz NOT NULL,
                accepted_at timestamptz,
                ended_at timestamptz,
                created_at timestamptz NOT NULL,
                updated_at timestamptz NOT NULL,
                UNIQUE (id, guardian_id),
                CONSTRAINT guardian_not_self CHECK (guardian_id <> learner_id),
                CONSTRAINT guardian_lifecycle CHECK (
                    (status = 'pending' AND accepted_at IS NULL AND ended_at IS NULL) OR
                    (status = 'accepted' AND accepted_at IS NOT NULL AND ended_at IS NULL) OR
                    (status = 'revoked' AND accepted_at IS NOT NULL AND ended_at IS NOT NULL) OR
                    (status IN ('declined','cancelled','expired') AND accepted_at IS NULL AND ended_at IS NOT NULL)
                ),
                CONSTRAINT guardian_recipient CHECK (learner_id IS NOT NULL OR status IN ('pending','declined','cancelled','expired')),
                CONSTRAINT guardian_timely_acceptance CHECK (accepted_at IS NULL OR accepted_at < expires_at)
            );
            -- Deleting the recipient of an unsolicited request must remain possible.
            -- A masked receipt may be detached, never retargeted or reactivated.
            CREATE TRIGGER guardian_request_identity BEFORE DELETE OR UPDATE OF id,guardian_id,target_hash,target_suffix,created_at,expires_at
                ON guardian_links FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER guardian_request_recipient BEFORE UPDATE OF learner_id ON guardian_links
                FOR EACH ROW WHEN (NEW.learner_id IS NOT NULL OR OLD.accepted_at IS NOT NULL)
                EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER guardian_closed_request BEFORE UPDATE OF status,accepted_at,ended_at ON guardian_links
                FOR EACH ROW WHEN (OLD.status <> 'pending' AND NOT (
                    OLD.status = 'accepted' AND NEW.status = 'revoked' AND NEW.accepted_at = OLD.accepted_at
                )) EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE UNIQUE INDEX guardian_active_pair ON guardian_links
                (LEAST(guardian_id, learner_id), GREATEST(guardian_id, learner_id))
                WHERE learner_id IS NOT NULL AND status IN ('pending','accepted');
            CREATE UNIQUE INDEX guardian_pending_target ON guardian_links (guardian_id, target_hash) WHERE status = 'pending';
            CREATE INDEX guardian_target_history ON guardian_links (guardian_id, target_hash, created_at);
            CREATE INDEX guardian_outgoing ON guardian_links (guardian_id, id);
            CREATE INDEX guardian_incoming ON guardian_links (learner_id, id);

            CREATE TABLE family_rosters (
                id bigserial PRIMARY KEY,
                guardian_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                payer_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                customer_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                version integer NOT NULL CHECK (version > 0),
                format varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (format LIKE 'format%'),
                language varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (language LIKE 'teach%'),
                fingerprint char(64) NOT NULL,
                created_at timestamptz NOT NULL,
                updated_at timestamptz NOT NULL,
                UNIQUE (guardian_id, fingerprint),
                UNIQUE (id, guardian_id)
            );
            CREATE INDEX family_drafts ON family_rosters (guardian_id, updated_at DESC, id DESC);
            CREATE TABLE family_roster_members (
                id bigserial PRIMARY KEY,
                roster_id bigint NOT NULL,
                guardian_id bigint NOT NULL,
                link_id bigint NOT NULL,
                grade varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (grade LIKE 'grade%'),
                UNIQUE (roster_id, link_id),
                FOREIGN KEY (roster_id, guardian_id) REFERENCES family_rosters (id, guardian_id) ON DELETE CASCADE,
                FOREIGN KEY (link_id, guardian_id) REFERENCES guardian_links (id, guardian_id) ON DELETE RESTRICT
            );
            CREATE INDEX family_member_link ON family_roster_members (link_id, roster_id);
            CREATE TABLE family_roster_subjects (
                member_id bigint NOT NULL REFERENCES family_roster_members ON DELETE CASCADE,
                subject varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (subject LIKE 'subject%'),
                PRIMARY KEY (member_id, subject)
            );
            SQL);
    }

    public function down(): void
    {
        if (DB::table('guardian_links')->exists() || DB::table('family_rosters')->exists()) {
            throw new LogicException('Preserve relationship and family history before rollback.');
        }
        DB::statement('DROP TABLE family_roster_subjects, family_roster_members, family_rosters, guardian_links');
    }
};
