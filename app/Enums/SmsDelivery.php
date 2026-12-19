<?php

declare(strict_types=1);

namespace App\Enums;

enum SmsDelivery: string
{
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Uncertain = 'uncertain';
}
