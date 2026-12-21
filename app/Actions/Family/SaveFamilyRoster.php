<?php

declare(strict_types=1);

namespace App\Actions\Family;

use App\Actions\Observation\InvalidateObservation;
use App\Models\FamilyRoster;
use App\Models\User;
use App\Queries\Family\LinkedLearners;
use App\Queries\ReferenceData;
use App\Services\Agreements\AgreementAccessChanges;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class SaveFamilyRoster
{
    public function __construct(private ReferenceData $references) {}

    /** @param array<string,mixed> $data */
    public function execute(User $guardian, array $data): FamilyRoster
    {
        return Participation::write($guardian, function (User $actor) use ($data): FamilyRoster {
            $draft = $data['roster'] ?? null;
            if ($draft !== null) {
                $roster = FamilyRoster::where('guardian_id', $actor->id)->lockForUpdate()->whereKey($draft)->firstOrFail();
            } else {
                $roster = new FamilyRoster;
                $roster->guardian_id = $actor->id;
            }
            Gate::forUser($actor)->authorize('prepare', $roster);

            $members = $this->members($data);
            $roles = $this->participants($actor, $draft, array_keys($members));
            if (! isset($roles[$data['payer']], $roles[$data['customer']]) || (count($members) === 1 && $data['customer'] !== array_key_first($members))) {
                throw FieldMessages::failure('form', 'family.familyAuthority');
            }

            // Canonical ordering makes a retried save a no-op, including after a lost response.
            $hash = hash('sha256', json_encode([$data['format'], $data['language'], $data['payer'], $data['customer'], $members], JSON_THROW_ON_ERROR));
            $same = FamilyRoster::where('guardian_id', $actor->id)->where('fingerprint', $hash)->first();
            $retry = $draft === null
                ? $data['version'] === 0
                : $data['version'] > 0 && $same?->id === $draft && in_array($data['version'], [$roster->version, $roster->version - 1], true);
            if ($same && $retry) {
                return $same;
            }
            if ($same || ($roster->version ?? 0) !== $data['version']) {
                throw FieldMessages::failure('form', 'family.familyStale');
            }

            $roster->version = $data['version'] + 1;
            $roster->format = $data['format'];
            $roster->language = $data['language'];
            $roster->payer_id = $roles[$data['payer']];
            $roster->customer_id = $roles[$data['customer']];
            $roster->fingerprint = $hash;
            $roster->save();
            if ($draft !== null) {
                app(InvalidateObservation::class)->forFamily($actor, $roster->id);
                DB::table('family_roster_members')->where('roster_id', $roster->id)->delete();
            }
            $this->storeMembers($roster, $members);
            Participation::record($actor, $draft === null ? 'family.created' : 'family.updated', $roster->id, $roster->version);
            if ($draft !== null) {
                app(AgreementAccessChanges::class)->notify($actor, 'family', $roster->id);
            }

            return $roster;
        });
    }

    /** @param array<string,mixed> $data
     * @return array<int,array{grade:string,subjects:list<string>}>
     */
    private function members(array $data): array
    {
        $this->assertChoice($data['format'], $this->active('format'), 'format');
        $this->assertChoice($data['language'], $this->active('teaching_language'), 'language');
        $grades = $this->active('grade');
        $subjects = $this->active('subject');
        $members = [];
        foreach ($data['learners'] as $i => $learner) {
            if (isset($members[$learner['link']])) {
                throw FieldMessages::failure('learners', 'family.familyInvalid');
            }
            $this->assertChoice($learner['grade'], $grades, "learners.$i.grade");
            $choices = $learner['subjects'];
            if (! $choices || count(array_unique($choices)) !== count($choices) || array_diff($choices, $subjects)) {
                throw FieldMessages::failure("learners.$i.subjects", 'family.familyInvalid');
            }
            sort($choices);
            $members[$learner['link']] = ['grade' => $learner['grade'], 'subjects' => $choices];
        }
        if (! $members) {
            throw FieldMessages::failure('learners', 'family.familyInvalid');
        }
        ksort($members);

        return $members;
    }

    /**
     * @param  list<int>  $selected
     * @return array<int,int>
     */
    private function participants(User $guardian, ?int $draft, array $selected): array
    {
        // Lock old participants too. Removing a revoked learner cannot rehabilitate a stale draft.
        $prior = $draft ? DB::table('family_roster_members')->where('roster_id', $draft)->pluck('link_id')->all() : [];
        $required = array_unique([...$selected, ...$prior]);
        $links = LinkedLearners::for($guardian)->whereIn('g.id', $required)->orderBy('g.id')
            ->lockForUpdate()->pluck('g.learner_id', 'g.id')->all();
        if (count($links) !== count($required)) {
            throw FieldMessages::failure('learners', 'family.familyUnavailable');
        }

        return [0 => $guardian->id] + array_intersect_key($links, array_flip($selected));
    }

    /** @return list<string> */
    private function active(string $group): array
    {
        return array_column($this->references->search($group, lock: true), 'code');
    }

    /** @param list<string> $active */
    private function assertChoice(string $choice, array $active, string $field): void
    {
        if (! in_array($choice, $active, true)) {
            throw FieldMessages::failure($field, 'family.familyInvalid');
        }
    }

    /** @param array<int,array{grade:string,subjects:list<string>}> $members */
    private function storeMembers(FamilyRoster $roster, array $members): void
    {
        $rows = [];
        foreach ($members as $link => $member) {
            $rows[] = ['roster_id' => $roster->id, 'guardian_id' => $roster->guardian_id, 'link_id' => $link, 'grade' => $member['grade']];
        }
        DB::table('family_roster_members')->insert($rows);
        $ids = DB::table('family_roster_members')->where('roster_id', $roster->id)->pluck('id', 'link_id');
        $subjects = [];
        foreach ($members as $link => $member) {
            foreach ($member['subjects'] as $subject) {
                $subjects[] = ['member_id' => $ids[$link], 'subject' => $subject];
            }
        }
        DB::table('family_roster_subjects')->insert($subjects);
    }
}
