<?php

declare(strict_types=1);

namespace Database\Factories;

use Carbon\CarbonImmutable;

/** Generate dated fictional terms. The regular agreement actions calculate and seal the quote. */
final class BookingPlanFactory
{
    /**
     * @param  non-empty-list<array{int,string}>  $meetings  ISO weekday and local time
     * @return array<string,mixed>
     */
    public static function make(CarbonImmutable $monday, array $meetings, int $minutes = 60, string $grouping = 'together', bool $free = false): array
    {
        $weekly = count($meetings) === 2;
        $lessons = [];
        foreach ($meetings as $i => [$day,$time]) {
            $lessons[] = ['date' => $monday->addDays($day - 1)->toDateString(), 'time' => $time, 'minutes' => $minutes,
                'allocation' => $weekly ? ['300.00', '500.00'][$i] : null];
        }

        return [
            'operation' => 'submit', 'revision' => 0, 'active' => 0, 'consent' => 0,
            'conditions' => 1, 'destination' => $free ? 0 : 1, 'policy' => $free ? 0 : 1,
            'currency' => 'ETB', 'amount' => $free ? '0.00' : ($weekly ? '800.00' : '400.00'),
            'unit' => $weekly ? 'week' : ($free ? 'session' : 'hour'), 'per_person' => false,
            'grouping' => $grouping, 'frequency' => count($meetings), 'lessons' => $lessons,
            'start' => $monday->toDateString(), 'end' => $monday->addDays(6)->toDateString(),
        ];
    }
}
