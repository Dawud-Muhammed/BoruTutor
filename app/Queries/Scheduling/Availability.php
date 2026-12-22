<?php

declare(strict_types=1);

namespace App\Queries\Scheduling;

use App\Data\LessonPlan;
use App\Queries\Discovery\TutorOffers;
use App\Support\Localization\Languages;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Dated reads are advisory. PostgreSQL decides competing writes on participant_claims. */
final class Availability
{
    /** Active attempts have a unique booking ID. Reads can recognise a deadline
     * before the scheduler releases the physical claims under lock. */
    public static function overdue(): Builder
    {
        return DB::table('reservation_attempts as due')->where('due.status', 'reserved')
            ->where('due.expires_at', '<=', now()->toISOString());
    }

    private static function occupied(): Builder
    {
        return DB::table('participant_claims as c')->whereNull('c.released_at')
            ->whereNotExists(self::overdue()->whereColumn('due.id', 'c.attempt_id'));
    }

    /** @param array<string,mixed> $filters */
    public static function search(array $filters): Builder
    {
        if (! isset($filters['date'])) {
            return TutorOffers::slots($filters);
        }
        $start = LessonPlan::date($filters['date'], $filters['start']);
        $end = LessonPlan::date($filters['date'], $filters['end']);
        $slots = TutorOffers::slots(['format' => $filters['format'] ?? null]);

        return self::fitting($slots, [self::interval($start, $end)], true);
    }

    public static function advertised(int $tutor, string $format, DateTimeInterface $start, DateTimeInterface $end): bool
    {
        return $start < $end && self::fitting(self::slots($tutor, $format), [self::interval($start, $end)], false)->exists();
    }

    /** @param list<int> $learners */
    public static function open(int $tutor, string $format, DateTimeInterface $start, DateTimeInterface $end, ?int $exceptSession = null, array $learners = []): bool
    {
        return $start < $end && self::fitting(self::slots($tutor, $format), [self::interval($start, $end) + ['excluded' => $exceptSession]], true, learners: $learners)->exists();
    }

    /** Each proposed move may overlap its own session, but no other active claim.
     * @param list<int> $learners
     * @param iterable<\stdClass> $changes
     * @return array<int,true> */
    public static function openChanges(int $tutor, string $format, array $learners, iterable $changes): array
    {
        $ranges = [];
        foreach ($changes as $change) {
            if ($change->status === 'pending' && now()->lt($change->proposed_start) && now()->lt($change->starts_at)) {
                $ranges[] = ['starts' => $change->proposed_start, 'ends' => $change->proposed_end,
                    'excluded' => $change->session_id, 'occurrence' => $change->occurrence];
            }
        }

        return $ranges ? array_fill_keys(self::fitting(self::slots($tutor, $format), $ranges, true, learners: $learners)
            ->pluck('candidate.occurrence')->all(), true) : [];
    }

    /** @param array<int,array<string,mixed>> $lessons */
    public static function advertisedPlan(int $tutor, string $format, array $lessons): bool
    {
        return $lessons && count(self::matching($tutor, $format, $lessons, false)) === count($lessons);
    }

    /** @param array<int,array<string,mixed>> $lessons */
    public static function openPlan(int $tutor, string $format, array $lessons, ?int $exceptRequest = null): bool
    {
        return $lessons && count(self::openIndexes($tutor, $format, $lessons, $exceptRequest)) === count($lessons);
    }

    /** @param array<int,array<string,mixed>> $lessons
     * @param list<int> $learners
     * @return list<int> */
    public static function openIndexes(int $tutor, string $format, array $lessons, ?int $exceptRequest = null, array $learners = []): array
    {
        return self::matching($tutor, $format, $lessons, true, $exceptRequest, $learners);
    }

    /** @param array<int,array<string,mixed>> $lessons
     * @param list<int> $learners
     * @return list<int> */
    private static function matching(int $tutor, string $format, array $lessons, bool $checkClaims, ?int $exceptRequest = null, array $learners = []): array
    {
        if (! $lessons || count($lessons) > LessonPlan::MAX_LESSONS) {
            return [];
        }
        $ranges = [];
        foreach ($lessons as $i => $lesson) {
            $start = LessonPlan::date($lesson['date'], $lesson['time']);
            $minutes = $lesson['minutes'];
            if (! is_int($minutes) || $minutes < 1 || $minutes > LessonPlan::MAX_MINUTES) {
                return [];
            }
            $ranges[] = self::interval($start, $start->modify("+$minutes minutes")) + ['occurrence' => $i];
        }

        // Tutor windows for a weekday cannot overlap, so each lesson has at most one match.
        $matches = self::fitting(self::slots($tutor, $format), $ranges, $checkClaims, exceptRequest: $exceptRequest, learners: $learners)->orderBy('candidate.occurrence')->pluck('candidate.occurrence');

        return array_values($matches->map(static fn ($index) => (int) $index)->all());
    }

    /** @return array{starts:string,ends:string} */
    private static function interval(DateTimeInterface $start, DateTimeInterface $end): array
    {
        return ['starts' => $start->format('Y-m-d H:i:s.uP'), 'ends' => $end->format('Y-m-d H:i:s.uP')];
    }

    private static function slots(int $tutor, ?string $format): Builder
    {
        return TutorOffers::slots(['format' => $format])
            ->join('member_profiles', 'member_profiles.user_id', 'slot.user_id')
            ->where('slot.user_id', $tutor);
    }

    /** @param list<array{starts:string,ends:string}> $intervals
     * @param list<int> $learners */
    private static function fitting(Builder $slots, array $intervals, bool $checkClaims, ?int $exceptRequest = null, array $learners = []): Builder
    {
        $candidates = DB::query()->fromRaw('jsonb_to_recordset(?::jsonb) AS input(starts timestamptz, ends timestamptz, occurrence integer, excluded bigint)',
            [json_encode($intervals, JSON_THROW_ON_ERROR)]);
        $slots->crossJoinSub($candidates, 'candidate');
        self::onLocalDay($slots, '(candidate.starts AT TIME ZONE member_profiles.timezone)::date')
            ->whereColumn('window_start', '<=', 'candidate.starts')
            ->whereColumn('window_end', '>=', 'candidate.ends');
        if ($checkClaims) {
            $claims = self::occupied()
                ->where(fn (Builder $participants) => $participants->whereColumn('c.participant_id', 'slot.user_id')
                    ->when($learners, fn (Builder $query) => $query->orWhereIn('c.participant_id', $learners)))
                ->whereRaw("c.occupied_range && tstzrange(candidate.starts, candidate.ends, '[)')");
            $claims->whereRaw('c.session_id IS DISTINCT FROM candidate.excluded');
            if ($exceptRequest !== null) {
                $claims->join('bookings as b', 'b.id', 'c.booking_id')->where('b.request_id', '<>', $exceptRequest);
            }
            $slots->whereNotExists($claims);
        }

        return $slots;
    }

    /** Keep a recurring tutor window intact in its named local zone. Skip transition windows
     * if UTC elapsed minutes differ or a nonexistent local endpoint was normalized.
     *
     * @param literal-string $day */
    private static function onLocalDay(Builder $slots, string $day): Builder
    {
        return $slots->whereRaw("slot.day = EXTRACT(isodow FROM $day)")
            ->joinLateral(DB::query()->selectRaw("$day + slot.starts * interval '1 minute' AS first_local,
                $day + slot.ends * interval '1 minute' AS last_local"), 'wall')
            ->joinLateral(DB::query()->selectRaw('first_local AT TIME ZONE member_profiles.timezone AS window_start,
                last_local AT TIME ZONE member_profiles.timezone AS window_end'), 'instants')
            ->whereRaw('window_end - window_start = last_local - first_local')
            ->whereRaw('window_start AT TIME ZONE member_profiles.timezone = first_local');
    }

    /** @param list<int> $learners
     * @return list<array{date:string,time:string}> */
    public static function openings(int $tutor, string $format, int $minutes, string $fromDate, string $toDate, ?int $exceptSession = null, array $learners = [], ?string $earliest = null): array
    {
        if ($minutes < 1 || $minutes > LessonPlan::MAX_MINUTES) {
            return [];
        }

        return array_map(static fn ($row) => ['date' => $row->date, 'time' => $row->start],
            self::freeWindows($tutor, $format, $minutes, $fromDate, $toDate, $exceptSession, $learners, $earliest));
    }

    /** @return list<array{date:string,start:string,end:string,finish:string,format:string}> */
    public static function publicOpenings(int $tutor): array
    {
        $now = now(Languages::ZONE);

        return array_map(static fn ($row) => ['date' => $row->date, 'start' => $row->start, 'end' => $row->end, 'finish' => $row->finish, 'format' => $row->format],
            self::freeWindows($tutor, null, 1, $now->toDateString(), $now->addWeek()->toDateString(), null, []));
    }

    /** @param list<int> $learners
     * @return list<\stdClass> */
    private static function freeWindows(int $tutor, ?string $format, int $minutes, string $fromDate, string $toDate, ?int $exceptSession, array $learners, ?string $earliest = null): array
    {
        $start = max(LessonPlan::date($fromDate), now(Languages::ZONE)->startOfMinute()->addMinute()->toDateTimeImmutable());
        if ($earliest !== null) {
            $start = max($start, Date::parse($earliest)->setTimezone(Languages::ZONE)->ceilMinute()->toDateTimeImmutable());
        }
        // Public profiles show a week. A reschedule may use the whole signed
        // month, bounded by the same 93-day horizon as the agenda.
        $days = $format === null ? 7 : 93;
        $end = min(LessonPlan::date($toDate)->modify('+1 day'), $start->modify("+$days days"));
        if ($end <= $start) {
            return [];
        }
        $query = self::slots($tutor, $format);
        $last = $start->diff($end)->days + 1;
        $query->crossJoinSub(DB::query()->fromRaw('generate_series(-1, ?::integer) AS i(day_offset)', [$last]), 'days');
        $query->crossJoinSub(DB::query()->selectRaw('?::date AS anchor', [$start->format('Y-m-d')]), 'dates');
        self::onLocalDay($query, '(anchor + day_offset)');
        // Subtract all busy ranges from each window separately. Adjacent windows
        // (even in one format) never manufacture a new, longer availability.
        $busy = self::occupied()->whereIn('participant_id', [$tutor, ...$learners])
            ->whereRaw("occupied_range && tstzrange(?::timestamptz,?::timestamptz,'[)')", [$start->format('c'), $end->format('c')])
            ->when($exceptSession !== null, fn (Builder $c) => $c->where('session_id', '<>', $exceptSession))
            ->selectRaw("coalesce(range_agg(occupied_range), '{}'::tstzmultirange) AS occupied");
        $query->crossJoinSub($busy, 'busy')
            ->selectRaw("slot.format, unnest(tstzmultirange(tstzrange(window_start,window_end,'[)') *
                tstzrange(?::timestamptz,?::timestamptz,'[)')) - occupied) AS opening",
                [$start->format('c'), $end->format('c')]);

        if ($exceptSession !== null) {
            // If the earliest fit is unchanged, suggest the latest fit instead.
            $original = DB::table('booking_sessions')->where('id', $exceptSession)
                ->selectRaw("starts_at, ? * interval '1 minute' AS duration", [$minutes]);
            $query = DB::query()->fromSub($query, 'windows')->crossJoinSub($original, 'original')
                ->whereRaw('(lower(opening) <> starts_at OR upper(opening)-lower(opening) > duration)')
                ->selectRaw("format, CASE WHEN lower(opening)=starts_at
                    THEN tstzrange(upper(opening)-duration,upper(opening),'[)') ELSE opening END AS opening");
        }

        $gaps = DB::query()->fromSub($query, 'gaps')->whereRaw("upper(opening)-lower(opening) >= ? * interval '1 minute'", [$minutes])
            ->selectRaw("format, to_char(lower(opening) AT TIME ZONE ?, 'YYYY-MM-DD') AS date,
                to_char(lower(opening) AT TIME ZONE ?, 'HH24:MI') AS start,
                to_char(upper(opening) AT TIME ZONE ?, 'HH24:MI') AS end,
                to_char(upper(opening) AT TIME ZONE ?, 'YYYY-MM-DD') AS finish", array_fill(0, 4, Languages::ZONE))
            ->orderByRaw('lower(opening)')->limit(5)->get();

        return array_values($gaps->all());
    }
}
