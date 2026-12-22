<?php

declare(strict_types=1);

namespace App\Queries\Bookings;

use App\Actions\Bookings\ExpireReservation;
use App\Data\BookingPlan;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Queries\Agreements\AgreementList;
use App\Queries\Scheduling\Availability;
use App\Support\Localization\Languages;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class BookingCalendar
{
    public function __construct(private BookingPolicy $policy, private AgreementList $agreements, private BookingDetails $detail,
        private ExpireReservation $expiry) {}

    private function visible(User $actor): Builder
    {
        return $this->policy->visible($actor)
            ->leftJoinSub(Availability::overdue()->select('due.booking_id'), 'elapsed', 'elapsed.booking_id', 'b.id');
    }

    private function sessions(User $actor): Builder
    {
        return $this->visible($actor)->join('booking_sessions as s', 's.booking_id', 'b.id')
            ->leftJoin('schedule_changes as c', fn ($join) => $join->on('c.session_id', 's.id')
                ->where('c.status', 'pending')->whereNull('elapsed.booking_id'));
    }

    private function upcoming(User $actor): Builder
    {
        return $this->sessions($actor)->whereNull('s.cancelled_at')->whereNull('elapsed.booking_id')
            ->where('s.starts_at', '>', now()->toISOString())->whereIn('b.status', ['reserved', 'voluntary', 'confirmed', 'review']);
    }

    /** Learners can match only their own requested subjects, including in the assistant. */
    private static function subjects(User $actor): Builder
    {
        return DB::table('request_requirements as needs')->whereColumn('needs.revision_id', 'v.id')
            ->whereRaw('? IN (a.tutor_id, a.customer_id, r.payer_id, needs.user_id)', [$actor->id]);
    }

    /** @return array<string,mixed> */
    public function page(User $actor, string $from, string $to, int $page = 1, ?string $status = null, ?string $format = null): array
    {
        try {
            $start = BookingPlan::local($from, '00:00');
            $end = BookingPlan::local($to, '00:00')->addDay();
        } catch (DomainException) {
            abort(422);
        }
        abort_unless($start < $end && $start->addDays(93) >= $end, 422);
        $query = $this->sessions($actor)
            ->where('s.starts_at', '<', $end->toISOString())->where('s.ends_at', '>', $start->toISOString())
            ->when($format, fn ($q) => $q->where('v.format', $format));
        if ($status === 'pending') {
            $query->whereNotNull('c.id');
        } elseif ($status === 'cancelled') {
            $query->whereNotNull('s.cancelled_at');
        } elseif ($status === 'expired') {
            $query->whereNull('s.cancelled_at')->where(fn (Builder $q) => $q->where('b.status', 'expired')->orWhereNotNull('elapsed.booking_id'));
        } elseif ($status) {
            $query->whereNull('elapsed.booking_id')->where('b.status', $status)->whereNull('s.cancelled_at');
        }
        $records = $query->orderBy('s.starts_at')->orderBy('s.id')->select([
            'b.public_id', 's.occurrence', 'v.id as roster', 'v.title', 'v.kind', 'v.format', 's.timezone', 's.starts_at', 's.ends_at',
            's.cancelled_at', 'b.status', 'elapsed.booking_id as overdue', 'c.id as pending', 'a.tutor_id', 'a.customer_id', 'r.payer_id', 'a.names',
        ])->selectSub(self::subjects($actor)->selectRaw('jsonb_agg(distinct needs.subject)'), 'subjects')
            ->paginate(50, page: $page);
        $items = [];
        foreach ($records as $row) {
            $role = self::role($actor, $row);
            $items[] = ['publicId' => $row->public_id, 'session' => $row->occurrence, 'title' => $row->title, 'kind' => $row->kind,
                'tutor' => json_decode(Crypt::decryptString($row->names), true, flags: JSON_THROW_ON_ERROR)['tutor'],
                'role' => $role, 'format' => $row->format, 'status' => $row->overdue ? 'expired' : $row->status, 'pending' => (bool) $row->pending,
                'startsAt' => Date::parse($row->starts_at)->toISOString(), 'endsAt' => Date::parse($row->ends_at)->toISOString(),
                'timezone' => $row->timezone, 'cancelled' => (bool) $row->cancelled_at, 'subjects' => json_decode($row->subjects, true, flags: JSON_THROW_ON_ERROR)];
        }

        return ['items' => $items, 'page' => $records->currentPage(), 'last' => $records->lastPage(), 'ready' => $this->ready($actor)];
    }

    /** @return array<int,array<string,mixed>> */
    private function ready(User $actor): array
    {
        $allocated = DB::table('bookings as chosen')->whereColumn('chosen.request_id', 'r.id')->whereColumn('chosen.revision', 'a.revision')
            ->where('chosen.status', '<>', 'expired')->whereNotExists(Availability::overdue()->whereColumn('due.booking_id', 'chosen.id'))
            ->selectRaw('count(*)');

        return $this->agreements->rows($actor)->where('r.customer_id', $actor->id)
            ->join('agreement_finalizations as f', fn ($join) => $join->on('f.request_id', 'a.request_id')->on('f.revision', 'a.revision'))
            ->where(DB::raw("greatest(1,jsonb_array_length(a.quote->'units'))"), '>', $allocated)
            ->orderByDesc('f.finalized_at')->limit(20)->get()->map(static fn ($row) => ['publicId' => $row->public_id, 'title' => $row->title, 'revision' => $row->revision])->values()->all();
    }

    /** Filter before the result limit. No profile names, contact data, titles or prices.
     * @return array<int,array<string,mixed>> */
    public function matches(User $actor, ?string $subject, bool $group, bool $reserved): array
    {
        $end = now(Languages::ZONE)->startOfDay()->addDays(93);

        return $this->upcoming($actor)->where('s.starts_at', '<', $end->toISOString())
            ->when($group, fn (Builder $q) => $q->where('v.kind', 'group'))
            ->when($reserved, fn (Builder $q) => $q->where('b.status', 'reserved'))
            ->when($subject, fn (Builder $q) => $q->whereExists(self::subjects($actor)->where('needs.subject', $subject)))
            ->orderBy('s.starts_at')->orderBy('s.id')->limit(5)
            ->select(['b.public_id', 's.starts_at', 'b.status', 'c.id as pending'])
            ->selectSub(self::subjects($actor)->selectRaw('jsonb_agg(distinct needs.subject)'), 'subjects')
            ->get()->map(fn ($row) => ['publicId' => $row->public_id, 'startsAt' => $row->starts_at, 'status' => $row->status,
                'pending' => (bool) $row->pending, 'subjects' => json_decode($row->subjects, true, flags: JSON_THROW_ON_ERROR)])->all();
    }

    /** @return array<string,int> */
    public function summary(User $actor): array
    {
        $row = $this->upcoming($actor)
            ->selectRaw("count(*) AS upcoming,count(c.id) AS pending,count(distinct b.id) FILTER (WHERE b.status='reserved') AS reserved")->firstOrFail();

        return (array) $row;
    }

    /** @return array<string,mixed> */
    public function details(User $actor, string $publicId): array
    {
        $row = $this->policy->visible($actor)->where('b.public_id', $publicId)
            ->firstOrFail(['b.id', 'b.status']);
        if (in_array($row->status, ['reserved', 'review'], true)) {
            $this->expiry->due(booking: $row->id);
        }

        return $this->inspect($actor, $publicId);
    }

    /** @return array<string,mixed> */
    public function inspect(User $actor, string $publicId): array
    {
        return DB::transaction(function () use ($actor, $publicId) {
            $row = $this->visible($actor)->where('b.public_id', $publicId)->lock('for share of b')
                ->firstOrFail(['a.*', 'r.public_id as agreement', 'r.payer_id', 'v.id as roster', 'v.title', 'v.kind', 'v.format', 'v.area', 'v.timezone',
                    'b.id', 'b.version', 'b.unit', DB::raw("CASE WHEN elapsed.booking_id IS NOT NULL THEN 'expired' ELSE b.status END AS status")]);

            return $this->detail->project($actor, $row, self::role($actor, $row));
        });
    }

    private static function role(User $actor, stdClass $row): string
    {
        return match ($actor->id) {
            $row->customer_id => 'customer',$row->tutor_id => 'tutor',$row->payer_id => 'payer',default => 'learner',
        };
    }
}
