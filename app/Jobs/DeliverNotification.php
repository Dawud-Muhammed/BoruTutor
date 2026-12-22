<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Data\NoticeCategories;
use App\Models\User;
use App\Notifications\AgreementChanged;
use App\Notifications\BookingChanged;
use App\Notifications\MessageNew;
use App\Notifications\ParticipationChanged;
use App\Notifications\ProfilePhotoChanged;
use App\Notifications\ProfileReviewed;
use App\Notifications\RequestChanged;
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

    public function __construct(private readonly int $recipient, private readonly ProfilePhotoChanged|ProfileReviewed|ParticipationChanged|RequestChanged|AgreementChanged|BookingChanged|MessageNew $notice) {}

    public function handle(): void
    {
        DB::transaction(function (): void {
            $message = $this->notice instanceof MessageNew;
            $user = User::query()->when(! $message, fn ($q) => $q->lockForUpdate())->find($this->recipient);
            if (! $user?->isEligible() || ($user->isPrivileged() && ! $user->privilegedReady())) {
                return;
            }
            if (($this->notice instanceof MessageNew || $this->notice instanceof ParticipationChanged || $this->notice instanceof RequestChanged || $this->notice instanceof AgreementChanged || $this->notice instanceof BookingChanged) && ! $this->notice->current($user)) {
                return;
            }
            if ($this->notice instanceof ProfileReviewed && ! $this->notice->current($user->id)) {
                return;
            }
            // Message workers already hold shared account locks and the conversation lock.
            // Serialise the recipient's delivery cursor without upgrading shared locks.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?,0))', ['inbox.'.$user->id]);
            if ($user->notifications()->whereKey($this->notice->id)->exists()) {
                return;
            }
            if (NoticeCategories::enabled($user, $this->notice->databaseType())) {
                $user->notifyNow($this->notice);
            } elseif (! $message) {
                return;
            }
            SignalInbox::schedule($user->id, $this->notice instanceof MessageNew ? $this->notice->conversationId : null);
        }, 3);
    }
}
