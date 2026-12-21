<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE profile_decisions (
                id bigserial PRIMARY KEY,
                submission_id bigint NOT NULL REFERENCES profile_submissions,
                actor_id bigint NOT NULL,
                decision varchar(12) NOT NULL CHECK(decision IN ('approved','rejected','revoked','invalidated')),
                feedback text, notes text,
                CHECK (decision='invalidated' OR feedback IS NOT NULL),
                decided_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE(submission_id,decision)
            );
            CREATE UNIQUE INDEX one_profile_verdict ON profile_decisions(submission_id) WHERE decision IN ('approved','rejected');
            CREATE UNIQUE INDEX one_profile_withdrawal ON profile_decisions(submission_id) WHERE decision IN ('revoked','invalidated');
            CREATE TRIGGER preserve_verification BEFORE DELETE OR UPDATE ON profile_decisions
             FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER preserve_submission BEFORE DELETE OR UPDATE OF id,record_id,kind,revision,snapshot,display_name,submitted_at ON profile_submissions
             FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE OR REPLACE FUNCTION validate_profile_submission() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'pending' OR NOT EXISTS (
                        SELECT 1 FROM review_records r JOIN review_queues q ON q.id=r.queue_id
                        JOIN member_profiles p ON p.user_id=r.subject_id
                        WHERE r.id=NEW.record_id AND r.profile_kind=NEW.kind AND p.version=NEW.revision
                         AND q.name=CASE NEW.kind WHEN 'basic' THEN 'queueProfileApproval' ELSE 'queueTutorCredentials' END
                    ) THEN RAISE EXCEPTION 'Invalid profile submission'; END IF;
                ELSIF pg_trigger_depth() < 2 OR NOT EXISTS (
                    SELECT 1 FROM profile_decisions WHERE submission_id=NEW.id AND decision=NEW.status
                ) THEN RAISE EXCEPTION 'Only a recorded decision may change review status';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER require_profile_decision BEFORE INSERT OR UPDATE OF status ON profile_submissions
             FOR EACH ROW EXECUTE FUNCTION validate_profile_submission();
            CREATE OR REPLACE FUNCTION apply_profile_decision() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM profile_submissions s JOIN review_records r ON r.id=s.record_id
                    JOIN users u ON u.id=NEW.actor_id WHERE s.id=NEW.submission_id AND (
                        (NEW.decision='invalidated' AND r.subject_id=u.id) OR
                        (NEW.decision<>'invalidated' AND u.category='staff' AND r.subject_id<>u.id)
                    )
                ) THEN RAISE EXCEPTION 'Invalid decision actor'; END IF;
                UPDATE profile_submissions SET status=NEW.decision
                WHERE id=NEW.submission_id AND (
                    (status='pending' AND NEW.decision IN ('approved','rejected','invalidated')) OR
                    (status='approved' AND NEW.decision IN ('revoked','invalidated'))
                );
                IF NOT FOUND THEN RAISE EXCEPTION 'Incompatible review decision'; END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER apply_verdict AFTER INSERT ON profile_decisions FOR EACH ROW EXECUTE FUNCTION apply_profile_decision();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('profile_decisions')->exists()) {
            throw new LogicException('Preserve profile_decisions before rollback.');
        }
        DB::statement('DROP TRIGGER preserve_submission ON profile_submissions');
        DB::statement('DROP TRIGGER require_profile_decision ON profile_submissions');
        DB::statement('DROP FUNCTION validate_profile_submission()');
        DB::statement('DROP TABLE profile_decisions');
        DB::statement('DROP FUNCTION apply_profile_decision()');
    }
};
