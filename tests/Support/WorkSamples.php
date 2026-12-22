<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Queries\Work\FindWork;
use Illuminate\Support\Facades\DB;

/** Grow an isolated test's existing fictional cohort without changing its original order. */
final class WorkSamples
{
    public static function populate(int $total): void
    {
        $visible = app(FindWork::class)->visible();
        $more = $total - (clone $visible)->count();
        if ($more <= 0) {
            return;
        }
        $templates = $visible->orderBy('r.id')->limit(24)->pluck('r.id')->all();
        if (! $templates || ! app()->environment('testing')) {
            throw new \LogicException('The benchmark needs fictional test fixtures.');
        }
        // Preserve anonymised profile capabilities, roster snapshots and one initial
        // encrypted offer per active tutor. Never copy private support or invitations.
        DB::statement(<<<'SQL'
            WITH sample AS MATERIALIZED (
                SELECT nextval('tutoring_requests_id_seq') AS copy,
                    nextval('request_revisions_id_seq') AS revision_id, n,
                    donors[1+(n-1)%cardinality(donors)] AS original
                FROM generate_series(1,?::integer) n, (VALUES (?::bigint[])) AS source(donors)
            ), parents AS (
                INSERT INTO tutoring_requests (id,public_id,creator_id,customer_id,payer_id,status,revision,version,published_at,created_at,updated_at)
                SELECT copy,gen_random_uuid(),creator_id,customer_id,payer_id,'open',1,2,
                    published_at - n*interval '1 minute',created_at - n*interval '1 minute',updated_at - n*interval '1 minute'
                FROM sample JOIN tutoring_requests ON id=original
            ), versions AS (
                INSERT INTO request_revisions(id,request_id,revision,author_id,operation_id,fingerprint,kind,source_version,
                    family_roster_id,study_group_id,learner_count,title,brief,objective,language,method,format,area,days,
                    starts,ends,start_date,duration,frequency,sessions,calendar,unit,amount_santim,per_person,support,availability)
                SELECT revision_id,copy,1,v.author_id,gen_random_uuid(),v.fingerprint,v.kind,v.source_version,
                    v.family_roster_id,v.study_group_id,v.learner_count,v.title,v.brief,v.objective,v.language,v.method,v.format,v.area,v.days,
                    v.starts,v.ends,v.start_date,v.duration,v.frequency,v.sessions,v.calendar,v.unit,v.amount_santim,v.per_person,v.support,v.availability
                FROM sample JOIN tutoring_requests r ON r.id=original JOIN request_revisions v ON v.request_id=r.id AND v.revision=r.revision
            ), subjects AS (
                INSERT INTO request_requirements(revision_id,user_id,guardian_link_id,subject,grade)
                SELECT sample.revision_id,user_id,guardian_link_id,subject,grade
                FROM sample JOIN tutoring_requests r ON r.id=original JOIN request_revisions v ON v.request_id=r.id AND v.revision=r.revision
                JOIN request_requirements q ON q.revision_id=v.id
            ), proposals AS (
                INSERT INTO tutor_proposals(request_id,tutor_id,version)
                SELECT copy,tutor_id,1 FROM sample JOIN tutor_proposals p ON p.request_id=original AND p.status='active'
                RETURNING id,request_id,tutor_id
            )
            INSERT INTO proposal_offers(request_id,request_version,proposal_id,tutor_id,author_id,side,version,
                amount_santim,unit,minutes,sessions,frequency,per_person,format,details)
            SELECT copy,1,p.id,p.tutor_id,p.tutor_id,'tutor',1,
                o.amount_santim,o.unit,o.minutes,o.sessions,o.frequency,o.per_person,o.format,o.details
            FROM proposals p JOIN sample ON sample.copy=p.request_id
            JOIN proposal_offers o ON o.request_id=original AND o.tutor_id=p.tutor_id AND o.version=1
            SQL, [$more, '{'.implode(',', $templates).'}']);
        foreach (['tutoring_requests', 'request_revisions', 'request_requirements', 'tutor_proposals', 'proposal_offers'] as $table) {
            DB::statement('ANALYZE '.$table);
        }
    }
}
