<?php

declare(strict_types=1);

namespace App\Actions\Groups;

use App\Models\GroupMembership;
use App\Models\StudyGroup;
use App\Models\User;
use App\Queries\ReferenceData;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\Gate;

final readonly class CreateStudyGroup
{
    public const REFERENCES = [
        'subject' => 'subject', 'grade' => 'grade', 'language' => 'teaching_language',
        'format' => 'format', 'area' => 'area', 'accommodation' => 'accommodation',
    ];

    public function __construct(private ReferenceData $references) {}

    /** @param array<string,mixed> $values */
    public function execute(User $leader, array $values): StudyGroup
    {
        return Participation::write($leader, function (User $actor) use ($values): StudyGroup {
            Gate::forUser($actor)->authorize('create', StudyGroup::class);
            $group = new StudyGroup;
            $group->leader_id = $actor->id;
            $group->status = 'active';
            $group->version = 1;
            $group->name = trim($values['name']);
            $group->objective = trim($values['objective']);
            foreach (self::REFERENCES as $field => $reference) {
                $value = $values[$field] ?? null;
                if ($field === 'area' && $values['format'] !== 'formatInPerson') {
                    if ($value !== null) {
                        throw FieldMessages::failure('area', 'groups.sgInvalid');
                    }

                    continue;
                }
                if ($field === 'accommodation' && $value === null) {
                    continue;
                }
                if (($field === 'area' && $value === 'areaNationwide') || ! in_array($value, array_column($this->references->search($reference, lock: true), 'code'), true)) {
                    throw FieldMessages::failure($field, 'groups.sgInvalid');
                }
                $group->setAttribute($field, $value);
            }
            if (StudyGroup::where('leader_id', $actor->id)->where('status', 'active')
                ->whereRaw('lower(name) = lower(?)', [$group->name])->exists()) {
                throw FieldMessages::failure('name', 'groups.sgDuplicate');
            }
            $group->save();
            GroupMembership::join($group, $actor);
            Participation::record($actor, 'group.created', $group->id);

            return $group;
        });
    }
}
