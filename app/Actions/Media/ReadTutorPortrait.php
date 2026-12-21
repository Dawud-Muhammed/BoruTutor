<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Models\Media;
use App\Models\MemberProfile;
use App\Models\User;
use App\Queries\TutorEligibility;
use App\Services\Media\PhotoStorage;
use Illuminate\Support\Facades\DB;

final readonly class ReadTutorPortrait
{
    public function __construct(private TutorEligibility $eligibility, private PhotoStorage $storage) {}

    public function execute(?User $visitor, string $publicId, int $revision): string
    {
        return DB::transaction(function () use ($visitor, $publicId, $revision): string {
            // Lock the account first. Consent never carries over to a new account photo.
            $member = User::whereIn('id', MemberProfile::select('user_id')->where('public_id', $publicId))
                ->where('photo_revision', $revision)
                ->whereNotNull('photo_uuid')->sharedLock()->firstOrFail();
            abort_unless(MemberProfile::whereKey($member->id)->where('public_id', $publicId)
                ->where('portrait_revision', $revision)->exists(), 404);
            $preview = $visitor && $member->id === $visitor->id && $this->eligibility->professional($member);
            abort_unless($preview || $this->eligibility->published($publicId), 404);

            $media = Media::where('public_id', $member->photo_uuid)->sharedLock()->firstOrFail();
            abort_unless($member->can('view', $media), 404);

            return $this->storage->read($media);
        });
    }
}
