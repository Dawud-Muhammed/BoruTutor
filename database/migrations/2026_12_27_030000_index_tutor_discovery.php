<?php

declare(strict_types=1);

use App\Queries\TutorEligibility;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Profile snapshots stay encrypted. Record only which human approval
        // still describes the current qualifications, never their contents.
        DB::unprepared(<<<'SQL'
            CREATE TABLE discovery_approvals (
                member_id bigint PRIMARY KEY REFERENCES member_profiles(user_id) ON DELETE CASCADE,
                submission_id bigint NOT NULL UNIQUE REFERENCES profile_submissions(id)
            );

            CREATE OR REPLACE FUNCTION sync_discovery_approval() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.status='approved' THEN
                    INSERT INTO discovery_approvals(member_id,submission_id)
                    SELECT subject_id,NEW.id FROM review_records WHERE id=NEW.record_id;
                ELSE
                    DELETE FROM discovery_approvals WHERE submission_id=NEW.id;
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER discovery_verdict AFTER UPDATE OF status ON profile_submissions
                FOR EACH ROW WHEN (NEW.kind='tutor') EXECUTE FUNCTION sync_discovery_approval();

            CREATE OR REPLACE FUNCTION forget_changed_qualification() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP='UPDATE' AND OLD IS NOT DISTINCT FROM NEW THEN RETURN NULL; END IF;
                DELETE FROM discovery_approvals WHERE member_id IN (OLD.user_id, NEW.user_id);
                RETURN NULL;
            END;
            $$;
            CREATE TRIGGER discovery_evidence AFTER INSERT OR UPDATE OR DELETE ON tutor_qualifications
                FOR EACH ROW EXECUTE FUNCTION forget_changed_qualification();

            CREATE INDEX discovery_subject_grade ON tutor_subjects(subject,grade,user_id);
            CREATE INDEX discovery_reference ON tutor_references(code,user_id);
            CREATE INDEX discovery_slot ON tutor_availability(day,format,starts,ends,user_id);
            CREATE INDEX discovery_price ON member_profiles(unit,rate_santim,user_id) WHERE published;
            SQL);

        // Check pre-existing approvals against original encrypted snapshots.
        // A temporarily suspended account may later become active again.
        if (! DB::connection()->pretending()) {
            DB::table('profile_submissions as s')->join('review_records as r', 'r.id', 's.record_id')
                ->where('s.kind', 'tutor')->where('s.status', 'approved')
                ->select('r.subject_id as member_id', 's.id as submission_id')
                ->chunkById(100, function ($rows): void {
                    $eligible = app(TutorEligibility::class)->currentEvidence(array_column($rows->all(), 'member_id'));
                    $verified = $rows->whereIn('member_id', $eligible)->map(fn ($row) => (array) $row)->values()->all();
                    DB::table('discovery_approvals')->insert($verified);
                }, 's.id', 'submission_id');
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX discovery_subject_grade, discovery_reference, discovery_slot, discovery_price;
            DROP TRIGGER discovery_evidence ON tutor_qualifications;
            DROP TRIGGER discovery_verdict ON profile_submissions;
            DROP FUNCTION forget_changed_qualification(), sync_discovery_approval();
            DROP TABLE discovery_approvals;
            SQL);
    }
};
