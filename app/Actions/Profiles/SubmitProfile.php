<?php

declare(strict_types=1);

namespace App\Actions\Profiles;

use App\Models\Media;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Policies\VerificationPolicy;
use App\Queries\ProfileData;
use App\Services\Profiles\TutorSelections;
use App\Services\Profiles\VerificationHistory;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class SubmitProfile
{
    public function __construct(private ProfileLock $lock, private ProfileData $data,
        private TutorSelections $selections, private VerificationHistory $history) {}

    public function execute(User $actor, int $version, string $kind): ProfileSubmission
    {
        abort_unless(isset(VerificationPolicy::QUEUES[$kind]), 404);

        return DB::transaction(function () use ($actor, $version, $kind) {
            $profile = $this->lock->forMember($actor, $version);
            $draft = $this->data->editor($profile->member, $profile);
            if ($this->data->missing($draft, $kind)) {
                throw FieldMessages::failure('form', 'verification.vIncomplete');
            }
            if ($kind === 'tutor') {
                $this->selections->validate($draft);
                $evidence = array_column($draft['qualifications'], 'evidence_uuid');
                $rows = Media::whereIn('public_id', $evidence)->where('owner_id', $actor->id)
                    ->where('purpose', 'tutor_evidence')->where('status', 'active')->lockForUpdate()->get();
                if ($rows->count() !== count($evidence)) {
                    throw FieldMessages::failure('form', 'verification.vIncomplete');
                }
                // Never let a replacement prune bytes already attached to review history.
                DB::table('media')->whereIn('id', $rows->modelKeys())->update(['retain_until' => 'infinity']);
            }
            $record = $this->record($profile->member, $kind);
            $previous = ProfileSubmission::where('record_id', $record)->latest('id')->first();
            if ($previous && in_array($previous->status, ['pending', 'approved'], true)) {
                throw FieldMessages::failure('version', 'verification.vStale');
            }
            $profile->version++;
            $profile->save();
            $submission = new ProfileSubmission;
            $submission->forceFill(['record_id' => $record, 'kind' => $kind, 'revision' => $profile->version,
                'display_name' => $profile->display_name, 'snapshot' => $kind === 'basic'
                    ? Arr::only($draft, ['display_name', 'introduction'])
                    : Arr::except($draft, ['publicId', 'version', 'portrait_revision', 'published', 'introduction']),
            ])->save();
            $this->history->record($profile->member, $submission, $previous ? 'resubmitted' : 'submitted');

            return $submission->refresh();
        });
    }

    private function record(User $member, string $kind): int
    {
        $queue = DB::table('review_queues')->where('name', VerificationPolicy::QUEUES[$kind])->firstOrFail();
        $records = DB::table('review_records')->where('subject_id', $member->id)->where('profile_kind', $kind);
        $record = $records->lockForUpdate()->first();
        if ($record) {
            abort_unless($record->open && $record->queue_id === $queue->id && $record->consent, 409);

            return $record->id;
        }

        return DB::table('review_records')->insertGetId(['queue_id' => $queue->id, 'profile_kind' => $kind,
            'subject_id' => $member->id, 'title' => '#'.$member->id, 'consent' => true]);
    }
}
