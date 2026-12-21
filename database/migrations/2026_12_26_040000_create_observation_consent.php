<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE observation_requests (
                id bigserial PRIMARY KEY,
                revision_id bigint NOT NULL REFERENCES participation_revisions,
                guardian_link_id bigint NOT NULL REFERENCES guardian_links,
                observer_id bigint NOT NULL REFERENCES users,
                purpose text NOT NULL CHECK (purpose = 'learning_support'),
                created_at timestamptz NOT NULL DEFAULT now(),
                cancelled_at timestamptz,
                superseded_at timestamptz,
                CHECK (cancelled_at IS NULL OR superseded_at IS NULL),
                UNIQUE (revision_id, observer_id)
            );
            CREATE INDEX observation_guardian_link ON observation_requests(guardian_link_id);
            CREATE INDEX observer_history ON observation_requests(observer_id, revision_id);

            CREATE TABLE observation_decisions (
                id bigserial PRIMARY KEY,
                request_id bigint NOT NULL REFERENCES observation_requests,
                participant_id bigint NOT NULL REFERENCES users,
                decision text NOT NULL CHECK (decision IN ('accepted','declined','withdrawn')),
                created_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (request_id, participant_id, decision)
            );
            CREATE UNIQUE INDEX one_observation_response ON observation_decisions(request_id, participant_id)
                WHERE decision IN ('accepted','declined');
            CREATE TRIGGER preserve_observation_decisions BEFORE DELETE OR UPDATE ON observation_decisions
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER preserve_observation_request BEFORE DELETE OR UPDATE OF
                id, revision_id, guardian_link_id, observer_id, purpose, created_at ON observation_requests
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();

            CREATE OR REPLACE FUNCTION check_observation_request() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF OLD.cancelled_at IS NOT NULL OR OLD.superseded_at IS NOT NULL THEN
                        RAISE EXCEPTION 'Closed observation request';
                    END IF;
                ELSIF NOT EXISTS (
                    SELECT 1 FROM participation_revisions r JOIN participation_members m ON m.revision_id=r.id
                    JOIN guardian_links l ON l.id=m.guardian_link_id AND l.learner_id=m.user_id
                    WHERE r.id=NEW.revision_id AND l.id=NEW.guardian_link_id
                        AND l.status='accepted' AND l.guardian_id=NEW.observer_id AND r.tutor_id<>NEW.observer_id
                        AND NOT EXISTS (SELECT 1 FROM participation_members p WHERE p.revision_id=r.id AND p.user_id=NEW.observer_id)
                ) THEN RAISE EXCEPTION 'Invalid observer'; END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER validate_observation_request BEFORE INSERT OR UPDATE ON observation_requests
                FOR EACH ROW EXECUTE FUNCTION check_observation_request();

            CREATE OR REPLACE FUNCTION check_observation_decision() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM observation_requests o JOIN participation_revisions r ON r.id=o.revision_id
                    WHERE o.id=NEW.request_id AND o.observer_id<>NEW.participant_id
                        AND o.cancelled_at IS NULL AND o.superseded_at IS NULL
                        AND (r.tutor_id=NEW.participant_id OR EXISTS (
                            SELECT 1 FROM participation_members m WHERE m.revision_id=r.id AND m.user_id=NEW.participant_id
                        ))
                ) THEN RAISE EXCEPTION 'Invalid observation participant'; END IF;
                IF NEW.decision='withdrawn' AND NOT EXISTS (
                    SELECT 1 FROM observation_decisions WHERE request_id=NEW.request_id
                        AND participant_id=NEW.participant_id AND decision='accepted'
                ) THEN RAISE EXCEPTION 'Consent required before withdrawal'; END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER validate_observation_decision BEFORE INSERT ON observation_decisions
                FOR EACH ROW EXECUTE FUNCTION check_observation_decision();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('observation_requests')->exists()) {
            throw new LogicException('Preserve observation consent history before rollback.');
        }
        DB::statement('DROP TABLE observation_decisions');
        DB::statement('DROP TABLE observation_requests');
        DB::statement('DROP FUNCTION check_observation_decision()');
        DB::statement('DROP FUNCTION check_observation_request()');
    }
};
