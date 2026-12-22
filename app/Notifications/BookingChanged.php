<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Policies\BookingPolicy;
use App\Services\Participation\Participation;
use Illuminate\Notifications\Notification;
use Ramsey\Uuid\Uuid;

final class BookingChanged extends Notification
{
    public function __construct(int $recipient, private readonly int $bookingId, private readonly string $operation,
        private readonly int $version, int $event)
    {
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "urn:borututor:booking:$event:$recipient")->toString();
    }

    public function current(User $user): bool
    {
        return Participation::member($user) && app(BookingPolicy::class)->visible($user)
            ->where('b.id', $this->bookingId)->where('b.version', $this->version)->exists();
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['database'];
    }

    public function databaseType(): string
    {
        return 'booking.'.$this->operation;
    }

    /** @return array{} */
    public function toDatabase(): array
    {
        return [];
    }
}
