<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Data\AgreementPrice;
use App\Data\LessonPattern;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LessonPatternTest extends TestCase
{
    private const BASE = [
        'currency' => 'ETB', 'unit' => 'month', 'amount' => '800.00', 'per_person' => false, 'grouping' => 'together',
        'start' => '2027-02-01', 'end' => '2027-02-28',
    ];

    private const PLAN = [
        'kind' => 'repeat', 'days' => [1, 3], 'from' => '16:00', 'to' => '18:00', 'times' => [], 'exclude' => [], 'split' => true,
    ];

    public function test_february_2027_exclusion_and_restoration_keep_exact_period_total(): void
    {
        $dates = ['2027-02-01', '2027-02-03', '2027-02-08', '2027-02-10', '2027-02-15', '2027-02-17', '2027-02-22', '2027-02-24'];
        foreach ([[], ['2027-02-10'], []] as $exclude) {
            $terms = LessonPattern::expand(['pattern' => compact('exclude') + self::PLAN] + self::BASE, 1, false);
            $price = AgreementPrice::calculate($terms, 1, false);
            self::assertSame(array_values(array_diff($dates, $exclude)), array_column($terms['lessons'], 'date'));
            self::assertSame([120], array_values(array_unique(array_column($terms['lessons'], 'minutes'))));
            self::assertSame(2, $terms['frequency']);
            self::assertSame(80000, $price->total);
            self::assertSame($exclude ? [11429, 11429, 11429, 11429, 11428, 11428, 11428] : array_fill(0, 8, 10000), $price->allocations);
        }
    }

    public function test_overrides_change_the_actual_hourly_cost_and_weekly_and_voluntary_totals_follow_their_own_rules(): void
    {
        $pattern = ['times' => [['day' => 3, 'from' => '14:30', 'to' => '15:15']]] + self::PLAN;
        $base = compact('pattern') + ['end' => '2027-02-07', 'per_person' => true] + self::BASE;
        $terms = LessonPattern::expand(['unit' => 'hour'] + $base, 3, false);
        self::assertSame(['16:00', '14:30'], array_column($terms['lessons'], 'time'));
        self::assertSame([120, 45], array_column($terms['lessons'], 'minutes'));
        self::assertSame([480000, 180000], AgreementPrice::calculate($terms, 3, false)->allocations);

        $terms = LessonPattern::expand(['unit' => 'week'] + $base, 3, false);
        self::assertSame([120000, 120000], AgreementPrice::calculate($terms, 3, false)->allocations);
        $terms = LessonPattern::expand(['per_person' => false, 'amount' => '0.00'] + $base, 3, true);
        self::assertSame([0, 0], AgreementPrice::calculate($terms, 3, true)->allocations);
    }

    public function test_single_day_and_whole_february_or_pagumen_are_expanded_from_local_dates(): void
    {
        $pattern = ['kind' => 'single', 'days' => [], 'split' => false] + self::PLAN;
        $terms = LessonPattern::expand(compact('pattern') + ['unit' => 'session', 'end' => '2027-02-01'] + self::BASE, 1, false);
        self::assertSame([['date' => '2027-02-01', 'time' => '16:00', 'minutes' => 120]], $terms['lessons']);
        $pattern = ['days' => range(1, 7)] + self::PLAN;
        foreach ([['2023-09-06', '2023-09-11', 6], ['2024-09-06', '2024-09-10', 5], ['2028-02-01', '2028-02-29', 29],
            ['2027-02-08', '2027-03-09', 30]] as [$start,$end,$count]) {
            $terms = LessonPattern::expand(compact('start', 'end', 'pattern') + self::BASE, 1, false);
            self::assertCount($count, $terms['lessons']);
            self::assertSame($end, $terms['lessons'][$count - 1]['date']);
            self::assertSame(80000, array_sum(AgreementPrice::calculate($terms, 1, false)->allocations));
        }
    }

    /** @param array<string,mixed> $choices
     * @param array<string,mixed> $basis */
    #[DataProvider('incompleteOrAmbiguous')]
    public function test_invalid_schedules_do_not_generate_an_agreement(array $choices, array $basis = []): void
    {
        $this->expectException(DomainException::class);
        LessonPattern::expand(['pattern' => $choices + self::PLAN] + $basis + self::BASE, 1, false);
    }

    /** @return iterable<string,array<int,array<string,mixed>>> */
    public static function incompleteOrAmbiguous(): iterable
    {
        yield 'missing weekday' => [['days' => []]];
        yield 'duplicate weekday' => [['days' => [1, 1]]];
        yield 'nonexistent day' => [['days' => [1, 8]]];
        yield 'missing time' => [['to' => '']];
        yield 'zero duration' => [['to' => '16:00']];
        yield 'reversed times' => [['to' => '15:59']];
        yield 'reversed dates' => [[], ['end' => '2027-01-31']];
        yield 'unselected override' => [['times' => [['day' => 4, 'from' => '16:00', 'to' => '17:00']]]];
        yield 'malformed override' => [['times' => [['day' => 3, 'from' => '16:00', 'to' => '16:00']]]];
        yield 'duplicate exception' => [['exclude' => ['2027-02-10', '2027-02-10']]];
        yield 'not a scheduled day' => [['exclude' => ['2027-02-11']]];
        yield 'all skipped' => [['exclude' => ['2027-02-01', '2027-02-03']], ['end' => '2027-02-07']];
        yield 'split not agreed' => [['split' => false]];
        yield 'longer than a week' => [[], ['unit' => 'week']];
        yield 'multiple dates on fixed price' => [[], ['unit' => 'session']];
        yield 'over capacity' => [[], ['unit' => 'hour', 'end' => '9999-12-31']];
    }
}
