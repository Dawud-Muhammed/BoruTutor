<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Enums\AccountCategory;
use App\Models\Media;
use App\Models\User;
use App\Policies\VerificationPolicy;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Services\Media\PhotoStorage;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class ReadTutorEvidence
{
    public function __construct(
        private Authority $authority,
        private VerificationPolicy $verification,
        private PhotoStorage $storage,
        private AccessAudit $audit,
    ) {}

    public function execute(User $actor, string $uuid, ?int $submission = null): string
    {
        $load = function () use ($actor, $uuid, $submission): ?string {
            $member = $this->subject($actor, $submission);
            if (! $member || ($submission !== null && ! $this->verification->evidence($actor, $submission, $uuid))) {
                return null;
            }
            $query = Media::where('purpose', 'tutor_evidence')->where('visibility', 'private')
                ->where('status', 'active')->where('public_id', $uuid)->where('owner_id', $member->id);

            if ($submission === null) {
                $query->whereIn('public_id', DB::table('tutor_qualifications')
                    ->select('evidence_uuid')->where('user_id', $actor->id));
            }
            $media = $query->sharedLock()->first();
            if (! $media) {
                return null;
            }
            try {
                $image = Crypt::decryptString($this->storage->read($media));
            } catch (DecryptException) {
                abort(503);
            }
            $this->audit->record($actor, 'evidence.viewed', 'evidence', $media->id, after: ['record_id' => $submission]);

            return $image;
        };

        // Keep staff revocations, including an open tab's previous grants, ordered with delivery.
        $image = $submission === null ? DB::transaction($load) : $this->authority->reviewTransaction($load);
        if ($image === null) {
            $this->audit->record($actor, 'access.denied', 'evidence', outcome: 'denied');
            abort(404);
        }

        return $image;
    }

    /** Lock the subject first, in the same order used by editors and decisions. */
    private function subject(User $actor, ?int $submission): ?User
    {
        $members = User::where('category', AccountCategory::Member->value);
        if ($submission === null) {
            $members->whereKey($actor->id)->where('session_version', $actor->session_version);
        } else {
            // Both lookups use primary keys. Resolve the authorized subject once
            // so PostgreSQL need not repeat the permission checks for each member.
            $record = $this->verification->scoped($actor)->whereKey($submission)->select('record_id');
            $subject = DB::table('review_records')->select('subject_id')->where('id', '=', $record);
            $members->where('id', '=', $subject);
        }
        $member = $members->sharedLock()->first(['id', 'mobile', 'mobile_verified_at', 'suspended_at']);

        return $member?->isEligible() ? $member : null;
    }
}
