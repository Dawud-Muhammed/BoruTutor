<?php

declare(strict_types=1);

namespace App\Data;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/** One entry per dated lesson. Every entry is a fixed amount for the complete roster. */
final readonly class AgreementPrice
{
    /** @param list<int> $allocations */
    private function __construct(public int $rate, public int $total, public array $allocations) {}

    /** @return array<string,string> */
    public static function rules(): array
    {
        return [
            'currency' => 'required|string|in:ETB',
            'unit' => 'required|string|in:session,hour,week,month',
            'amount' => 'required|string|max:16',
            'per_person' => 'required|boolean:strict',
            'grouping' => 'required|string|in:together,separate',
            'start' => 'required|date_format:Y-m-d',
            'end' => 'required|date_format:Y-m-d',
            'frequency' => 'required|integer:strict|between:1,7',
            'lessons' => 'required|array|list|min:1|max:128',
            'lessons.*' => 'required|array:date,time,minutes,allocation',
            'lessons.*.date' => 'required|date_format:Y-m-d',
            'lessons.*.time' => 'required|date_format:H:i',
            'lessons.*.minutes' => 'required|integer:strict|between:15,240',
            'lessons.*.allocation' => 'nullable|string|max:16',
        ];
    }

    /** @param array<string,mixed> $terms */
    public static function calculate(array $terms, int $learners, bool $voluntary): self
    {
        if ($terms['currency'] !== 'ETB' || ! in_array($terms['grouping'], ['together', 'separate'], true)
            || $learners < 1 || ($terms['per_person'] && ($learners === 1 || $voluntary))) {
            throw new DomainException('comAmount');
        }
        self::coverage($terms);
        $lessons = $terms['lessons'];
        $rate = self::money($terms['amount']);
        if ($voluntary && $rate !== 0) {
            throw new DomainException('comAmount');
        }
        $count = $terms['per_person'] ? $learners : 1;
        $hourly = $terms['unit'] === 'hour';
        $total = $voluntary ? TutoringQuote::voluntary($rate, 'ETB')->total
            : TutoringQuote::gross($rate, $count, $hourly ? array_sum(array_column($lessons, 'minutes')) : 60);
        $manual = ! $voluntary && ! $hourly && count($lessons) > 1;
        $allocated = 0;
        $minutes = 0;
        $allocations = [];

        foreach ($lessons as $lesson) {
            $minutes += $lesson['minutes'];
            if ($manual !== isset($lesson['allocation'])) {
                throw new DomainException('comAllocation');
            }
            // Differences of cumulative hourly quotes carry fractional santim forward.
            // The last cumulative quote is exactly the accepted Phase 8 gross.
            $amount = match (true) {
                $voluntary => 0,
                $manual => self::money($lesson['allocation'], 'comAllocation'),
                $hourly => TutoringQuote::gross($rate, $count, $minutes) - $allocated,
                default => $total,
            };
            if ((! $voluntary && $amount <= 0) || $amount > $total - $allocated) {
                throw new DomainException('comAllocation');
            }
            $allocations[] = $amount;
            $allocated += $amount;
        }
        if ($allocated !== $total) {
            throw new DomainException('comAllocation');
        }

        return new self($rate, $total, $allocations);
    }

    private static function money(string $input, string $error = 'comAmount'): int
    {
        try {
            return Hundredths::parse($input);
        } catch (DomainException) {
            throw new DomainException($error);
        }
    }

    /** @param array<string,mixed> $terms */
    private static function coverage(array $terms): void
    {
        $start = self::date($terms['start']);
        $end = self::date($terms['end']);
        $days = (int) $start->diff($end)->format('%a') + 1;
        $lessons = $terms['lessons'];
        $count = count($lessons);
        $frequency = $terms['frequency'];
        $valid = match ($terms['unit']) {
            'session' => $count === 1,
            'week' => $days <= 7 && $frequency === $count,
            'month' => $days <= 31,
            'hour' => true,
            default => false,
        };
        if (! $valid || $start > $end || ! array_is_list($lessons) || $count > 128 || $frequency < 1 || $frequency > min(7, $count)) {
            throw new DomainException('comCoverage');
        }

        $limit = $end->modify('+1 day');
        $previous = $start;
        foreach ($lessons as $lesson) {
            $instant = self::date($lesson['date'], $lesson['time']);
            $duration = $lesson['minutes'];
            if (! is_int($duration) || $duration < 15 || $duration > 240 || $instant < $previous) {
                throw new DomainException('comCoverage');
            }
            $previous = $instant->modify("+$duration minutes");
            if ($previous > $limit) {
                throw new DomainException('comCoverage');
            }
        }
    }

    private static function date(string $date, string $time = '00:00'): DateTimeImmutable
    {
        $local = $date.' '.$time;
        $value = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $local, new DateTimeZone('Africa/Addis_Ababa'));
        if (! $value || $value->format('Y-m-d H:i') !== $local) {
            throw new DomainException('comCoverage');
        }

        return $value;
    }
}
