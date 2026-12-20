<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Contracts\SmsSender;
use App\Enums\SmsDelivery;

final class BootstrapInbox implements SmsSender
{
    public string $code = '';

    public int $sent = 0;

    public function send(string $deliveryId, string $destination, string $body): SmsDelivery
    {
        if (! preg_match('/\b(\d{8})\b/', $body, $matches)) {
            return SmsDelivery::Failed;
        }
        $this->code = $matches[1];
        $this->sent++;

        return SmsDelivery::Delivered;
    }
}
