<?php

declare(strict_types=1);

namespace App\Actions\Profiles;

use App\Models\User;
use App\Queries\ProfileData;
use App\Queries\TutorEligibility;
use App\Services\Access\AccessAudit;
use App\Services\Profiles\TutorSelections;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;

final readonly class PublishProfile
{
    public function __construct(private ProfileLock $lock, private TutorEligibility $eligibility,
        private ProfileData $data, private TutorSelections $selections, private AccessAudit $audit) {}

    public function execute(User $actor, int $version, bool $published): void
    {
        DB::transaction(function () use ($actor, $version, $published) {
            $profile = $this->lock->forMember($actor, $version);
            if ($published) {
                $details = $this->data->editor($profile->member, $profile);
                if (! $this->eligibility->professional($actor) || $this->data->missing($details, 'tutor')) {
                    throw FieldMessages::failure('form', 'verification.vIncomplete');
                }
                $this->selections->validate($details);
            }
            $profile->published = $published;
            $profile->version++;
            $profile->save();
            $this->audit->record($actor, $published ? 'profile.published' : 'profile.withdrawn', 'profile', $actor->id, after: ['version' => $profile->version]);
        });
    }
}
