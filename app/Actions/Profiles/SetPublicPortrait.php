<?php

declare(strict_types=1);

namespace App\Actions\Profiles;

use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;

final readonly class SetPublicPortrait
{
    public function __construct(private ProfileLock $lock, private AccessAudit $audit) {}

    public function execute(User $actor, int $version, ?int $revision): void
    {
        DB::transaction(function () use ($actor, $version, $revision) {
            $profile = $this->lock->forMember($actor, $version);
            if ($revision !== null && (! $profile->member->photo_uuid || $profile->member->photo_revision !== $revision)) {
                throw FieldMessages::failure('revision', 'verification.vStale');
            }
            $profile->portrait_revision = $revision;
            $profile->version++;
            $profile->save();
            $this->audit->record($actor, 'profile.portrait', 'profile', $actor->id, after: ['version' => $profile->version]);
        });
    }
}
