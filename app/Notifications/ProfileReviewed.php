<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ProfileSubmission;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use Ramsey\Uuid\Uuid;

final class ProfileReviewed extends Notification
{
    private readonly string $at;

    public function __construct(int $recipient, private readonly int $submission, private readonly string $kind, private readonly string $event)
    {
        $this->at = now()->toISOString();
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "urn:borututor:verification:$recipient:$submission:$event")->toString();
    }

    public function current(int $recipient): bool
    {
        $status = in_array($this->event, ['submitted', 'resubmitted'], true) ? 'pending' : $this->event;

        return ProfileSubmission::where('kind', $this->kind)->where('status', $status)
            ->whereHas('record', fn ($query) => $query->where('subject_id', $recipient))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('profile_submissions as newer')
                ->whereColumn('newer.record_id', 'profile_submissions.record_id')->where('newer.id', '>', $this->submission))
            ->whereKey($this->submission)->exists();
    }

    public function afterSending(object $recipient, string $channel, DatabaseNotification $saved): void
    {
        $saved->newQuery()->whereKey($saved->getKey())->toBase()->update(['created_at' => $this->at]);
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['database'];
    }

    public function databaseType(): string
    {
        return $this->kind.'.'.$this->event;
    }

    /** @return array{} */
    public function toDatabase(): array
    {
        return [];
    }
}
