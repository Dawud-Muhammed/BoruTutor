<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\BookingChanged;
use App\Services\Access\AccessAudit;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

final readonly class BookingEvents
{
    public function __construct(private AccessAudit $audit) {}

    public function record(stdClass $booking, ?User $actor, string $operation, ?string $before = null, ?int $change = null): void
    {
        if (! DB::transactionLevel() || config('queue.connections.database.driver') !== 'database'
            || (config('queue.connections.database.connection') ?? config('database.default')) !== config('database.default')) {
            throw new LogicException('Schedule and queue must share a transaction.');
        }
        $private = in_array($operation, ['proposed', 'declined', 'withdrawn', 'conflict'], true);
        $parties = DB::table('tutor_hires as h')->join('tutoring_requests as r', 'h.request_id', 'r.id')
            ->where('r.id', $booking->request_id)->select('h.customer_id', 'h.tutor_id', 'r.payer_id')
            ->when(! $private, fn ($q) => $q->selectSub(DB::table('participant_claims')
                ->where('booking_id', $booking->id)->selectRaw('json_agg(DISTINCT participant_id)'), 'participants'))
            ->firstOrFail();
        $side = $actor ? ($actor->id === $parties->customer_id ? 'customer' : 'tutor') : 'system';
        $event = $this->audit->record($actor, 'booking.'.$operation, 'booking', $booking->id,
            before: ['status' => $before], after: ['version' => $booking->version, 'status' => $booking->status,
                'request_revision' => $booking->revision, 'record_id' => $change, 'side' => $side],
            outcome: $operation === 'conflict' ? 'failed' : 'success');
        $recipients = [$parties->customer_id, $parties->tutor_id];
        if (! $private) {
            $recipients[] = $parties->payer_id;
            $recipients = [...$recipients, ...json_decode($parties->participants ?? '[]', true, flags: JSON_THROW_ON_ERROR)];
        }
        // Database queue writes commit with the state transition. Workers see them only after commit.
        foreach (array_unique($recipients) as $recipient) {
            DeliverNotification::dispatch($recipient, new BookingChanged($recipient, $booking->id, $operation, $booking->version, $event))
                ->onConnection('database')->beforeCommit();
        }
    }
}
