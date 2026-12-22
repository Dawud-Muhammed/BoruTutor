<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Localization\Languages;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/** Input capacity for one sealed JSON plan, independent of the customer's pricing unit. */
final class LessonPlan
{
    public const MAX_LESSONS = 128;

    // Profile availability uses whole minutes in a single 00:00–23:59 window.
    public const MAX_MINUTES = 23 * 60 + 59;

    public const MINUTES_RULE = 'required|integer:strict|between:1,'.self::MAX_MINUTES;

    /** @param array<string,mixed> $terms */
    public static function validate(array $terms): void
    {
        $start = self::date($terms['start']);
        $end = self::date($terms['end']);
        $lessons = $terms['lessons'];
        $count = count($lessons);
        $frequency = $terms['frequency'];
        $valid = match ($terms['unit']) {
            'session' => $count === 1,
            'week' => $end < $start->modify('+1 week') && $frequency === $count,
            // No calendar tag in a signed plan. The explicit dates may describe a
            // rolling period in either calendar, including a 30-day month in February.
            'month' => $end < max($start->modify('+1 month'), $start->modify('+30 days')),
            'hour' => true,
            default => false,
        };
        if (! $valid || $start > $end || ! array_is_list($lessons) || $count > self::MAX_LESSONS
            || ! is_int($frequency) || $frequency < 1 || $frequency > $count) {
            throw new DomainException('comCoverage');
        }

        $limit = $end->modify('+1 day');
        $previous = $start;
        foreach ($lessons as $lesson) {
            $instant = self::date($lesson['date'], $lesson['time']);
            $duration = $lesson['minutes'];
            if (! is_int($duration) || $duration < 1 || $duration > self::MAX_MINUTES || $instant < $previous) {
                throw new DomainException('comCoverage');
            }
            $previous = $instant->modify("+$duration minutes");
            if ($previous > $limit) {
                throw new DomainException('comCoverage');
            }
        }
    }

    public static function date(string $date, string $time = '00:00'): DateTimeImmutable
    {
        $local = $date.' '.$time;
        $value = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $local, new DateTimeZone(Languages::ZONE));
        if (! $value || $value->format('Y-m-d H:i') !== $local || $value->format('Y') === '0000') {
            throw new DomainException('comCoverage');
        }

        return $value;
    }
}
