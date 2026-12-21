<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Actions\Profiles\ProfileChanges;
use App\Actions\Profiles\ProfileLock;
use App\Models\Media;
use App\Models\MemberProfile;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Services\Media\EvidenceDocument;
use App\Services\Media\StageUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class ChangeTutorEvidence
{
    public function __construct(
        private ProfileLock $lock,
        private ProfileChanges $changes,
        private EvidenceDocument $documents,
        private StageUpload $uploads,
        private AccessAudit $audit,
    ) {}

    public function execute(User $actor, int $qualification, int $version, ?UploadedFile $file): void
    {
        Gate::forUser($actor)->authorize('attachEvidence', Media::class);
        $owned = DB::table('tutor_qualifications')->where('user_id', $actor->id)->where('id', $qualification);
        abort_unless($owned->exists(), 404);

        $lock = fn (): MemberProfile => $this->lock->forMember($actor, $version);
        if ($file === null) {
            DB::transaction(fn () => $this->attach($actor, $lock(), $qualification, null));

            return;
        }

        $this->uploads->store(
            $actor, 'tutor_evidence', $this->documents->render($file), $lock,
            function (MemberProfile $profile, Media $staged) use ($actor, $qualification): void {
                $this->attach($actor, $profile, $qualification, $staged);
            },
        );
    }

    private function attach(User $actor, MemberProfile $profile, int $qualification, ?Media $staged): void
    {
        $query = DB::table('tutor_qualifications')->where('user_id', $actor->id)->where('id', $qualification);
        $record = (clone $query)->lockForUpdate()->firstOrFail();
        abort_if($record->evidence_uuid === null && $staged === null, 409);

        $eventId = $staged?->id;
        if ($record->evidence_uuid !== null) {
            $previous = Media::where('public_id', $record->evidence_uuid)
                ->where('owner_id', $actor->id)->where('purpose', 'tutor_evidence')
                ->where('status', 'active')->lockForUpdate()->firstOrFail();
            $eventId ??= $previous->id;
            // Keep submission holds intact. The scheduled sweep only takes unattached, unheld revisions.
            $previous->forceFill(['status' => 'retired', 'delete_after' => now()])->saveOrFail();
        }
        $staged?->forceFill(['status' => 'active', 'delete_after' => null])->saveOrFail();
        $query->update(['evidence_uuid' => $staged?->public_id]);
        $this->changes->record($profile, 'tutor', true);
        $this->audit->record(
            $actor, $staged ? 'evidence.saved' : 'evidence.removed', 'evidence',
            $eventId, after: ['version' => $profile->version],
        );
    }
}
