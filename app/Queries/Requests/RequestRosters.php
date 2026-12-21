<?php

declare(strict_types=1);

namespace App\Queries\Requests;

use App\Models\User;
use App\Queries\Family\LinkedLearners;
use App\Queries\TutorEligibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class RequestRosters
{
    public function __construct(private TutorEligibility $eligibility) {}

    /**
     * Reuse an existing plan's subject pairs, payer and customer. Submitted learner IDs are never authoritative.
     *
     * @param  array<string,mixed>  $data
     * @return array{customer:int,payer:int,people:list<array<string,mixed>>}
     */
    public function resolve(User $creator, array $data): array
    {
        $id = $data['source'];
        if ($data['kind'] === 'self' || $data['kind'] === 'linked') {
            $customer = $id ? LinkedLearners::for($creator)->where('g.id', $id)->value('g.learner_id') : $creator->id;
            abort_unless($customer, 403);

            return ['customer' => $customer, 'payer' => $creator->id, 'people' => [['user_id' => $customer, 'guardian_link_id' => $id, 'grade' => $data['grade'], 'subject' => $data['subject']]]];
        }
        $group = $data['kind'] === 'group';
        $source = $group
            ? DB::table('study_groups')->where('leader_id', $creator->id)->where('status', 'active')->where('id', $id)->sharedLock()->first()
            : LinkedLearners::rosters($creator)->where('f.id', $id)->sharedLock()->first();
        abort_unless($source !== null, 403);
        abort_if($source->version !== $data['source_version'], 409);
        $people = $group ? $this->groupPeople([$id]) : $this->familyPeople([$id]);
        $rows = [];
        foreach ($people as $row) {
            $rows[] = ['user_id' => $row->user_id, 'guardian_link_id' => $row->link_id ?? null, 'grade' => $row->grade, 'subject' => $row->subject];
        }
        $ids = array_unique(array_column($rows, 'user_id'));
        $customer = $group ? $creator->id : $source->customer_id;
        $payer = $group ? $creator->id : $source->payer_id;
        if (count($ids) < 2 || ($group && ! in_array($creator->id, $ids, true)) || array_diff([$payer, $customer], [$creator->id, ...$ids])) {
            throw ValidationException::withMessages(['source' => 'rqRosterChanged']);
        }

        return ['customer' => $customer, 'payer' => $payer, 'people' => $rows];
    }

    /** @return list<array<string,mixed>> */
    public function options(User $member): array
    {
        $options = [];
        foreach (LinkedLearners::for($member)->orderBy('g.id')->get(['g.id', 'u.name']) as $link) {
            $options[] = ['kind' => 'linked', 'id' => $link->id, 'version' => null, 'name' => $link->name, 'count' => 1, 'customer' => $link->name, 'payer' => $member->name, 'pairs' => []];
        }
        $plans = LinkedLearners::rosters($member)->orderByDesc('f.id')->get();
        $families = $this->familyPeople(array_values($plans->pluck('id')->all()))->groupBy('source');
        foreach ($plans as $plan) {
            $people = $families->get($plan->id, collect());
            $names = $people->pluck('name', 'user_id')->all();
            if (count($names) < 2) {
                continue;
            }
            $options[] = ['kind' => 'family', 'id' => $plan->id, 'version' => $plan->version, 'name' => implode(', ', $names), 'count' => count($names),
                'customer' => $names[$plan->customer_id] ?? $member->name, 'payer' => $names[$plan->payer_id] ?? $member->name, 'format' => $plan->format,
                'language' => $plan->language, 'pairs' => $this->pairs($people)];
        }
        $groups = DB::table('study_groups')->where('leader_id', $member->id)->where('status', 'active')->orderByDesc('id')->get();
        $members = $this->groupPeople(array_values($groups->pluck('id')->all()))->groupBy('source');
        $eligible = $this->eligibility->groupProfiles()->whereKey($members->flatten()->pluck('user_id')->all())->pluck('user_id')->all();
        foreach ($groups as $group) {
            $people = $members->get($group->id, collect());
            if (count($people) < 2 || array_diff($people->pluck('user_id')->all(), $eligible)) {
                continue;
            }
            $options[] = ['kind' => 'group', 'id' => $group->id, 'version' => $group->version, 'name' => $group->name, 'count' => count($people),
                'customer' => $member->name, 'payer' => $member->name, 'format' => $group->format, 'language' => $group->language, 'pairs' => $this->pairs($people)];
        }

        return $options;
    }

    /** @param Collection<int,\stdClass> $people
     * @return list<array<string,string>>
     */
    private function pairs($people): array
    {
        return array_map(static fn ($row) => ['name' => $row->name, 'subject' => $row->subject, 'grade' => $row->grade], array_values($people->all()));
    }

    /** @param list<int> $ids
     * @return Collection<int,\stdClass>
     */
    private function familyPeople(array $ids): Collection
    {
        return DB::table('family_roster_members as m')->join('guardian_links as l', 'm.link_id', 'l.id')->join('users as u', 'l.learner_id', 'u.id')
            ->join('family_roster_subjects as s', 'm.id', 's.member_id')->whereIn('m.roster_id', $ids)->orderBy('m.id')->orderBy('s.subject')
            ->get(['m.roster_id as source', 'l.learner_id as user_id', 'm.link_id', 'm.grade', 's.subject', 'u.name']);
    }

    /** @param list<int> $ids
     * @return Collection<int,\stdClass>
     */
    private function groupPeople(array $ids): Collection
    {
        return DB::table('group_memberships as m')->join('study_groups as g', 'm.study_group_id', 'g.id')
            ->leftJoin('member_profiles as p', 'p.user_id', 'm.user_id')->where('m.status', 'active')->whereIn('g.id', $ids)->orderBy('m.id')
            ->get(['g.id as source', 'm.user_id', 'g.grade', 'g.subject', 'p.display_name as name']);
    }
}
