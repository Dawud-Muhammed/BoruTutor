<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use SensitiveParameter;

final class AuthenticationSms extends Notification
{
    public function __construct(string $deliveryId, #[SensitiveParameter] private readonly string $body)
    {
        $this->id = $deliveryId;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['sms'];
    }

    /** @return array{from:string, body:string} */
    public function toSms(object $notifiable): array
    {
        return ['from' => 'BoruTutor', 'body' => $this->body];
    }
}
