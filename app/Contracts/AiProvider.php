<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Ai\ProviderTrace;
use Closure;

interface AiProvider
{
    /**
     * @param  array<string,mixed>  $payload
     * @param  (Closure(string):void)|null  $onDelta
     * @return array<string,mixed>
     */
    public function respond(array $payload, ?Closure $onDelta = null, ?ProviderTrace $trace = null): array;
}
