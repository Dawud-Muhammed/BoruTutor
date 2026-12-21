<?php

declare(strict_types=1);

namespace App\Actions\Verification;

use App\Enums\AccountCategory;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Policies\VerificationPolicy;
use App\Queries\TutorEligibility;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Services\Profiles\TutorSelections;
use App\Services\Profiles\VerificationHistory;
use App\Support\Localization\FieldMessages;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class ReviewSubmission
{
    public function __construct(private Authority $authority, private VerificationPolicy $policy,
        private VerificationHistory $history, private TutorSelections $selections, private TutorEligibility $eligibility, private AccessAudit $audit) {}

    public function execute(User $actor, int $id, int $revision, string $decision, string $feedback, ?string $notes = null): ProfileSubmission
    {
        try {
            return $this->authority->reviewTransaction(function () use ($actor, $id, $revision, $decision, $feedback, $notes) {
                $item = $this->policy->scoped($actor)->find($id);
                if (! $item) {
                    throw new AuthorizationException;
                }
                $member = User::whereKey($item->record->subject_id)->lockForUpdate()->first();
                if (! $member || $member->id === $actor->id || ! $member->isEligible() || $member->category !== AccountCategory::Member) {
                    throw new AuthorizationException;
                }
                $profile = MemberProfile::whereKey($member->id)->lockForUpdate()->firstOrFail();
                $item = ProfileSubmission::whereKey($id)->lockForUpdate()->firstOrFail();
                $revoke = $decision === 'revoked';
                if (! $this->policy->decide($actor, $item, $revoke)) {
                    throw new AuthorizationException;
                }
                if (! in_array($decision, ['approved', 'rejected', 'revoked'], true) || mb_strlen(trim($feedback)) < 5) {
                    throw FieldMessages::failure('feedback', 'verification.vFeedback');
                }
                if ($item->revision !== $revision || $item->status !== ($revoke ? 'approved' : 'pending')) {
                    throw FieldMessages::failure('revision', 'verification.vStale');
                }
                if ($item->kind === 'tutor' && ! $revoke) {
                    if (! $this->eligibility->matches($profile, $item)) {
                        throw FieldMessages::failure('revision', 'verification.vStale');
                    }
                    if ($decision === 'approved') {
                        $this->selections->validate($item->snapshot);
                        $this->requireInspection($actor, $item);
                    }
                }
                $this->history->record($actor, $item, $decision, trim($feedback), $notes);
                if ($revoke && $item->kind === 'tutor') {
                    $profile->published = false;
                }
                $profile->version++;
                $profile->save();

                return $item->refresh();
            });
        } catch (Throwable $error) {
            $denied = $error instanceof AuthorizationException || $error instanceof ValidationException;
            $this->audit->record($actor, $denied ? 'verification.denied' : 'access.failed', 'record', $id,
                after: ['version' => $revision], outcome: $denied ? 'denied' : 'failed');
            throw $error;
        }
    }

    private function requireInspection(User $reviewer, ProfileSubmission $item): void
    {
        $evidence = array_column($item->snapshot['qualifications'], 'evidence_uuid');
        $count = DB::table('access_events as events')->join('media as m', fn ($join) => $join->whereRaw('events.reference=m.id::text'))
            ->where('events.actor_id', $reviewer->id)->where('events.action', 'evidence.viewed')->where('events.outcome', 'success')
            ->where('events.after->record_id', (string) $item->id)->whereIn('m.public_id', $evidence)
            ->distinct()->count('m.id');
        if ($count !== count($evidence)) {
            throw FieldMessages::failure('form', 'verification.vInspect');
        }
    }
}
