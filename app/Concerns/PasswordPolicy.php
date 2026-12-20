<?php

declare(strict_types=1);

namespace App\Concerns;

final class PasswordPolicy
{
    public const MINIMUM = 8;

    public const BYTE_LIMIT = 72;
}
