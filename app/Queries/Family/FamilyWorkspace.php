<?php

declare(strict_types=1);

namespace App\Queries\Family;

use App\Http\Resources\Family\GuardianLinkResource;
use App\Models\GuardianLink;
use App\Models\User;
use App\Queries\Access\Pages;
use App\Queries\ReferenceData;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class FamilyWorkspace
{
    public function __construct(private ReferenceData $references) {}

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function for(User $actor, array $input): array
    {
        $selected = isset($input['learner']) ? (int) $input['learner'] : null;
        $roster = isset($input['roster']) ? $this->draft($actor, (int) $input['roster']) : null;
        $members = array_column($roster['learners'] ?? [], 'link');
        abort_if($selected && $roster && ! in_array($selected, $members, true), 404);

        $options = LinkedLearners::for($actor)->orderBy('g.id')->paginate(20, ['g.id', 'u.name'], 'options');
        $visible = Pages::present($options, static fn (stdClass $row): array => ['id' => $row->id, 'name' => $row->name]);
        // Keep only checked learners across option pages, reauthorizing each one.
        $keep = [...$members, ...array_map('intval', $input['picked'] ?? [])];
        if ($selected) {
            $keep[] = $selected;
        }
        $missing = array_unique(array_diff($keep, array_column($visible['data'], 'id')));
        if ($missing) {
            $additional = LinkedLearners::for($actor)->whereIn('g.id', $missing)->get(['g.id', 'u.name']);
            abort_if($additional->count() !== count($missing), 404);
            foreach ($additional as $link) {
                $visible['data'][] = ['id' => $link->id, 'name' => $link->name];
            }
        }

        return [
            'links' => $this->links($actor),
            'learners' => $visible,
            'selected' => $selected,
            'drafts' => $this->summaries($actor, $selected),
            'roster' => $roster,
            'choices' => array_combine(['grade', 'subject', 'format', 'language'], array_map(
                fn (string $group): array => array_column($this->references->search($group), 'code'),
                ['grade', 'subject', 'format', 'teaching_language']
            )),
        ];
    }

    /** @return array<string,mixed> */
    private function links(User $actor): array
    {
        $links = GuardianLink::where('guardian_id', $actor->id)->orWhere('learner_id', $actor->id)
            ->orderByRaw("CASE WHEN status = 'pending' AND expires_at > CURRENT_TIMESTAMP THEN 0 WHEN status = 'accepted' THEN 1 ELSE 2 END")
            ->orderByDesc('id')->paginate(12);
        $ids = $links->getCollection()->map(static fn (GuardianLink $link): ?int => $link->guardian_id === $actor->id ? $link->learner_id : $link->guardian_id);
        $people = User::whereKey($ids->filter()->values()->all())->get(['id', 'name', 'category', 'mobile', 'mobile_verified_at', 'suspended_at'])->keyBy('id');

        return Pages::present($links, static function (GuardianLink $link) use ($actor, $people): array {
            $other = $link->guardian_id === $actor->id ? $link->learner_id : $link->guardian_id;

            return GuardianLinkResource::present($link, $actor, $other === null ? null : $people->get($other));
        });
    }

    /** @return array<string,mixed> */
    private function summaries(User $actor, ?int $selected): array
    {
        $query = LinkedLearners::rosters($actor);
        if ($selected) {
            $query->whereIn('f.id', DB::table('family_roster_members')->where('link_id', $selected)->select('roster_id'));
        }
        $rows = $query->orderByDesc('f.updated_at')->orderByDesc('f.id')->paginate(6, ['f.id', 'f.format', 'f.language', 'f.version'], 'drafts');

        return Pages::present($rows, static fn (stdClass $row): array => ['id' => $row->id, 'format' => $row->format, 'language' => $row->language, 'version' => $row->version]);
    }

    /** @return array<string,mixed> */
    private function draft(User $actor, int $id): array
    {
        $row = LinkedLearners::rosters($actor)->where('f.id', $id)->first();
        abort_if(! $row, 404);
        $subjects = DB::table('family_roster_members as m')->join('guardian_links as g', 'g.id', '=', 'm.link_id')
            ->join('family_roster_subjects as s', 'm.id', '=', 's.member_id')
            ->where('m.roster_id', $id)->where('m.guardian_id', $actor->id)
            ->orderBy('m.id')->orderBy('s.subject')
            ->get(['m.link_id', 'g.learner_id', 'm.grade', 's.subject']);
        $users = [$actor->id => 0];
        $members = [];
        foreach ($subjects as $subject) {
            $users[$subject->learner_id] = $subject->link_id;
            $members[$subject->link_id] ??= ['link' => $subject->link_id, 'grade' => $subject->grade, 'subjects' => []];
            $members[$subject->link_id]['subjects'][] = $subject->subject;
        }
        abort_unless($members && isset($users[$row->payer_id],$users[$row->customer_id]), 404);

        return [
            'roster' => $id,
            'version' => $row->version,
            'payer' => $users[$row->payer_id],
            'customer' => $users[$row->customer_id],
            'language' => $row->language,
            'format' => $row->format,
            'learners' => array_values($members),
        ];
    }
}
