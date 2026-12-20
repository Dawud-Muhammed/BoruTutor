<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use Ramsey\Uuid\Uuid;

final class ProfilePhotoChanged extends Notification
{
    private readonly string $occurredAt;

    public function __construct(int $recipient, int $revision, private readonly bool $removed)
    {
        $this->occurredAt = now()->toISOString();
        // A photo revision belongs to one account. A retry reuses the same notification primary key.
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "urn:borututor:profile-photo:$recipient:$revision")->toString();
    }

    public function afterSending(object $recipient, string $channel, DatabaseNotification $saved): void
    {
        // Laravel stamps delivery in whole seconds. Preserve the event instant inside the same transaction.
        $saved->newQuery()->whereKey($saved->getKey())->toBase()->update(['created_at' => $this->occurredAt]);
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['database'];
    }

    public function databaseType(): string
    {
        return $this->removed ? 'photo.removed' : 'photo.updated';
    }

    /** @return array{} */
    public function toDatabase(): array
    {
        return [];
    }
}
