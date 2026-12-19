<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Contracts\SmsSender;
use App\Enums\SmsDelivery;
use App\Notifications\AuthenticationSms;
use Illuminate\Support\Facades\Notification;
use SensitiveParameter;
use SmsCatcher\SmsCatcherServiceProvider;
use SmsCatcher\Storage\MessageRepository;

final class SmsCatcherSender implements SmsSender
{
    public static function enabled(): bool
    {
        return app()->isLocal() && config('sms-catcher.enabled') === true
            && class_exists(SmsCatcherServiceProvider::class);
    }

    public function send(string $deliveryId, #[SensitiveParameter] string $destination, #[SensitiveParameter] string $body): SmsDelivery
    {
        if (! self::enabled() || ! app()->providerIsLoaded(SmsCatcherServiceProvider::class)) {
            return SmsDelivery::Failed;
        }

        Notification::route('sms', $destination)->notifyNow(new AuthenticationSms($deliveryId, $body));

        // SMS Catcher stops NotificationSending, so Laravel's NotificationSent never fires.
        return app(MessageRepository::class)->find($deliveryId)
            ? SmsDelivery::Delivered
            : SmsDelivery::Uncertain;
    }
}
