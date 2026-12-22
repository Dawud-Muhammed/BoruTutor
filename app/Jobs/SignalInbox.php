<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\Messaging\LiveInbox;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

final class SignalInbox implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [3, 15];

    public function __construct(private readonly int $recipient, private readonly ?int $conversationId) {}

    public static function schedule(int $recipient, ?int $conversationId = null): void
    {
        if (LiveInbox::enabled() && LiveInbox::sessions($recipient)->exists()) {
            self::dispatch($recipient, $conversationId)->onConnection('database')->beforeCommit();
        }
    }

    public function handle(): void
    {
        $user = User::find($this->recipient);
        if (! $user?->isEligible() || ($user->isPrivileged() && ! $user->privilegedReady())) {
            return;
        }
        try {
            LiveInbox::signal($user, $this->conversationId);
        } catch (Throwable) {
            // Transport exception strings can contain signed query parameters.
            throw new RuntimeException('Live inbox unavailable. Stored records are available over HTTP.');
        }
    }
}
