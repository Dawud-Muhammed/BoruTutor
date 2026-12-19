<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Auth\SendChallengeSms;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverChallengeSms implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public int $backoff = 60;

    public function __construct(public readonly string $outboxId)
    {
        $this->onConnection('database');
    }

    public function handle(SendChallengeSms $send): void
    {
        $send->execute($this->outboxId);
    }
}
