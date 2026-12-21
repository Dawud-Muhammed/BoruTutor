<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\GroupInvitation;
use App\Models\GuardianLink;
use App\Models\ObservationRequest;
use App\Models\User;
use App\Queries\ParticipantAuthority;
use App\Queries\TutorEligibility;
use App\Services\Participation\Participation;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use Ramsey\Uuid\Uuid;

final class ParticipationChanged extends Notification
{
    private readonly string $occurredAt;

    public function __construct(int $recipient, private readonly string $type, private readonly int $record, int $version)
    {
        $this->occurredAt = now()->toISOString();
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "urn:borututor:$type:$record:$version:$recipient")->toString();
    }

    /** Skip obsolete requests and permissions. Keep terminal safety notices, including host enforcement. */
    public function current(User $user): bool
    {
        if (! Participation::member($user)) {
            return false;
        }

        return match ($this->type) {
            'guardian.requested' => GuardianLink::whereKey($this->record)->where('learner_id', $user->id)->where('target_hash', GuardianLink::target((string) $user->mobile))
                ->where('status', 'pending')->where('expires_at', '>', now())->exists(),
            'guardian.accepted' => GuardianLink::whereKey($this->record)->where('status', 'accepted')->exists(),
            'group.invited' => $this->invitation($user),
            'observation.requested','observation.approved' => $this->observation($user),
            default => true,
        };
    }

    private function invitation(User $user): bool
    {
        $invite = GroupInvitation::where('user_id', $user->id)->where('status', 'pending')
            ->where('expires_at', '>', now())->find($this->record);
        $eligibility = app(TutorEligibility::class);

        return $invite && hash_equals($invite->recipient_digest, GroupInvitation::recipientDigest($invite->study_group_id, (string) $user->mobile))
            && $eligibility->group($user) && $eligibility->groupProfiles()->whereKey($invite->leader_id)->exists();
    }

    private function observation(User $user): bool
    {
        $request = ObservationRequest::with(['revision.members', 'decisions'])->find($this->record);
        if (! $request || ! app(ParticipantAuthority::class)->current($request->revision)) {
            return false;
        }

        return $this->type === 'observation.approved'
            ? $request->outcome() === 'approved'
            : $request->outcome() === 'pending' && in_array($user->id, $request->required(), true)
                && $request->decision($user->id) === null;
    }

    public function afterSending(object $recipient, string $channel, DatabaseNotification $saved): void
    {
        $saved->newQuery()->whereKey($saved->getKey())->toBase()->update(['created_at' => $this->occurredAt]);
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['database'];
    }

    public function databaseType(): string
    {
        return $this->type;
    }

    /** @return array{} */
    public function toDatabase(): array
    {
        return [];
    }
}
