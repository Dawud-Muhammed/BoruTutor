<?php

declare(strict_types=1);

namespace App\Services\Ai;

final class ProviderTrace
{
    private readonly int $start;

    private ?int $firstEvent = null;

    private ?string $reference = null;

    private int $deltas = 0;

    public function __construct()
    {
        $this->start = hrtime(true);
    }

    public function headers(?string $requestId): void
    {
        if (filled($requestId)) {
            $this->reference = substr(hash('sha256', (string) $requestId), 0, 16);
        }
    }

    public function received(bool $delta = false): void
    {
        $this->firstEvent ??= $this->elapsed();
        if ($delta) {
            $this->deltas++;
        }
    }

    private function elapsed(): int
    {
        return (int) round((hrtime(true) - $this->start) / 1000000);
    }

    /** @return array<string,int|string|null> */
    public function metrics(): array
    {
        return ['request_ref' => $this->reference, 'first_event_ms' => $this->firstEvent, 'duration_ms' => $this->elapsed(), 'deltas' => $this->deltas];
    }
}
