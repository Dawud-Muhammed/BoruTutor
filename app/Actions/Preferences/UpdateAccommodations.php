<?php

declare(strict_types=1);

namespace App\Actions\Preferences;

use App\Models\User;
use App\Queries\ReferenceData;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;

final readonly class UpdateAccommodations
{
    public function __construct(private ReferenceData $references) {}

    /** @param list<string> $choices */
    public function execute(User $actor, array $choices): void
    {
        DB::transaction(function () use ($actor, $choices): void {
            $user = $actor->lockForAccountChange();
            abort_if($user->isPrivileged() && ! $user->privilegedReady(), 403);

            $saved = $user->accommodations ?? [];
            $options = $this->references->search('accommodation', retained: $saved, lock: true);
            $next = array_values(array_intersect(array_column($options, 'code'), $choices));
            if (count($next) !== count($choices)) {
                throw FieldMessages::failure('accommodations', 'support.supportInvalid');
            }

            if ($next !== $saved) {
                $user->accommodations = $next ?: null;
                $user->save();
            }
        });
    }
}
