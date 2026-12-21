<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

final class AiFailure extends RuntimeException implements ShouldntReport
{
    public readonly string $reason;

    public function __construct(string $reason)
    {
        $this->reason = in_array($reason, [
            'busy', 'duplicate', 'expired', 'invalid', 'limit', 'stopped', 'unavailable', 'unsafe',
            'private', 'restricted', 'profile', 'credentials', 'permission', 'model', 'credits', 'rate', 'parameters', 'network', 'timeout', 'interrupted',
        ], true) ? $reason : 'unavailable';
        parent::__construct($this->reason);
    }
}
