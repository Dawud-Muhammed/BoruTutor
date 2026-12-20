<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Notifications\ProfilePhotoChanged;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class DeliverNotification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [2, 10, 30];

    public function __construct(private readonly int $recipient, private readonly ProfilePhotoChanged $notice) {}

    public function handle(): void
    {
        DB::transaction(function (): void {
            $user = User::query()->lockForUpdate()->find($this->recipient);
            if (! $user?->isEligible() || ($user->isPrivileged() && ! $user->privilegedReady())) {
                return;
            }
            if (! $user->notifications()->whereKey($this->notice->id)->exists()) {
                $user->notifyNow($this->notice);
            }
        });
    }
}
