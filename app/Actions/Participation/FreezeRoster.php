<?php

declare(strict_types=1);

namespace App\Actions\Participation;

use App\Models\FamilyRoster;
use App\Models\GroupMembership;
use App\Models\GuardianLink;
use App\Models\ParticipationRevision;
use App\Models\StudyGroup;
use App\Models\User;
use App\Queries\ParticipantAuthority;
use App\Queries\ReferenceData;
use App\Services\Participation\Participation;
use Illuminate\Support\Facades\DB;

/**
 * Internal boundary for a future trusted agreement action. Each call represents
 * an independent arrangement. There is deliberately no HTTP endpoint.
 */
final readonly class FreezeRoster
{
    public function __construct(private ParticipantAuthority $authority, private ReferenceData $references) {}

    /** @param array<int,int> $observerLinks Approved group observer nominations keyed by learner. */
    public function execute(User $actor, string $kind, int $id, int $version, User $tutor, array $observerLinks = []): ParticipationRevision
    {
        return Participation::write($actor, function (User $owner) use ($kind, $id, $version, $tutor, $observerLinks) {
            abort_unless(in_array($kind, ['group', 'family'], true), 403);
            $group = $kind === 'group';
            $source = $group
                ? StudyGroup::where('leader_id', $owner->id)->where('status', 'active')->lockForUpdate()->findOrFail($id)
                : FamilyRoster::where('guardian_id', $owner->id)->lockForUpdate()->findOrFail($id);
            abort_unless($source->version === $version, 409);

            $people = $source instanceof StudyGroup ? $this->group($source, $observerLinks) : $this->family($source);
            abort_if(! $people || isset($people[$tutor->id]) || $tutor->id === $owner->id, 403);
            // A choice can be retired between preparing a draft and accepting its terms.
            $choices = [
                'format' => [$source->format],
                'teaching_language' => [$source->language],
                'grade' => array_column($people, 'grade'),
                'subject' => array_merge(...array_column($people, 'subjects')),
            ];
            foreach ($choices as $type => $codes) {
                $active = $this->references->search($type, lock: true);
                abort_if(array_diff($codes, array_column($active, 'code')) !== [], 409);
            }
            $payer = $source instanceof FamilyRoster ? $source->payer_id : $owner->id;
            $customer = $source instanceof FamilyRoster ? $source->customer_id : $owner->id;
            abort_unless(($customer === $owner->id || isset($people[$customer])) && ($payer === $owner->id || isset($people[$payer])), 403);
            if (! $group && count($people) === 1) {
                abort_unless(isset($people[$customer]), 403);
                $kind = 'individual';
            }

            $accounts = User::whereIn('id', [$tutor->id, ...array_keys($people)])->orderBy('id')->lockForUpdate()->get();
            abort_unless(count($accounts) === count($people) + 1 && $accounts->every(Participation::member(...)), 403);
            $revision = (int) DB::scalar("SELECT nextval(pg_get_serial_sequence('participation_revisions','id'))");
            $this->store($revision, $people);
            DB::table('participation_revisions')->insert([
                'id' => $revision, 'version' => $version, 'kind' => $kind, 'study_group_id' => $group ? $id : null,
                'family_roster_id' => $group ? null : $id, 'tutor_id' => $tutor->id, 'payer_id' => $payer, 'customer_id' => $customer,
                'language' => $source->language, 'format' => $source->format,
            ]);
            $result = ParticipationRevision::findOrFail($revision);
            abort_unless($this->authority->current($result), 403);
            Participation::record($owner, 'roster.frozen', $revision, $version);

            return $result;
        });
    }

    /** @return array<int,array{link:?int,grade:string,subjects:list<string>}> */
    private function family(FamilyRoster $roster): array
    {
        $rows = DB::table('family_roster_members as m')->where('m.roster_id', $roster->id)
            ->join('guardian_links as l', 'l.id', 'm.link_id')
            ->join('family_roster_subjects as s', 's.member_id', 'm.id')
            ->orderBy('m.id')->lockForUpdate()->get(['l.learner_id', 'l.status', 'm.link_id', 'm.grade', 's.subject']);
        $people = [];
        foreach ($rows as $row) {
            abort_unless($row->status === 'accepted', 403);
            $people[$row->learner_id] ??= ['link' => $row->link_id, 'grade' => $row->grade, 'subjects' => []];
            $people[$row->learner_id]['subjects'][] = $row->subject;
        }

        return $people;
    }

    /**
     * @param  array<int,int>  $links
     * @return array<int,array{link:?int,grade:string,subjects:list<string>}>
     */
    private function group(StudyGroup $group, array $links): array
    {
        $ids = GroupMembership::where('study_group_id', $group->id)->where('status', 'active')->orderBy('id')->lockForUpdate()->pluck('user_id')->all();
        abort_unless(in_array($group->leader_id, $ids, true) && ! array_diff(array_keys($links), $ids), 403);
        if ($links) {
            $actual = GuardianLink::whereIn('id', $links)->where('status', 'accepted')->lockForUpdate()->pluck('id', 'learner_id')->all();
            abort_if(array_diff_assoc($links, $actual) !== [], 403);
        }
        $people = [];
        foreach ($ids as $learner) {
            $people[$learner] = ['grade' => $group->grade, 'subjects' => [$group->subject], 'link' => $links[$learner] ?? null];
        }

        return $people;
    }

    /** @param array<int,array{link:?int,grade:string,subjects:list<string>}> $people */
    private function store(int $id, array $people): void
    {
        $rows = [];
        foreach ($people as $user => $details) {
            $rows[] = ['revision_id' => $id, 'user_id' => $user, 'guardian_link_id' => $details['link'], 'grade' => $details['grade']];
        }
        DB::table('participation_members')->insert($rows);
        $subjects = [];
        foreach (DB::table('participation_members')->where('revision_id', $id)->pluck('id', 'user_id') as $user => $member) {
            foreach ($people[$user]['subjects'] as $subject) {
                $subjects[] = ['member_id' => $member, 'subject' => $subject];
            }
        }
        DB::table('participation_subjects')->insert($subjects);
    }
}
