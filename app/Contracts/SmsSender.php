<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\SmsDelivery;
use SensitiveParameter;

interface SmsSender
{
    /** A retry with the same delivery ID must not create a second message. */
    public function send(string $deliveryId, #[SensitiveParameter] string $destination, #[SensitiveParameter] string $body): SmsDelivery;
}
