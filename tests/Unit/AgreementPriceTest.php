<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Data\AgreementPrice;
use App\Services\Offers\OfferTerms;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AgreementPriceTest extends TestCase
{
    private const FIRST = ['date' => '2028-02-29', 'time' => '13:00', 'minutes' => 90];

    private const SECOND = ['date' => '2028-03-02', 'time' => '13:00', 'minutes' => 60];

    private const TERMS = [
        'currency' => 'ETB', 'grouping' => 'together', 'unit' => 'session', 'amount' => '500', 'per_person' => false,
        'start' => '2028-02-29', 'end' => '2028-03-02', 'frequency' => 1, 'lessons' => [self::FIRST],
    ];

    public function test_one_lesson_is_fixed_and_roster_multiplier_is_explicit(): void
    {
        foreach ([15, 90, 180] as $duration) {
            $lesson = ['minutes' => $duration] + self::FIRST;
            $single = AgreementPrice::calculate(['lessons' => [$lesson]] + self::TERMS, 1, false);
            self::assertSame(50_000, $single->total);
            self::assertSame([50_000], $single->allocations);
        }

        foreach ([3, 6] as $count) {
            $flat = AgreementPrice::calculate(['amount' => '800'] + self::TERMS, $count, false);
            $each = AgreementPrice::calculate(['per_person' => true, 'amount' => '300'] + self::TERMS, $count, false);
            self::assertSame(80_000, $flat->total);
            self::assertSame([30_000 * $count], $each->allocations);
        }
    }

    public function test_hourly_rates_match_the_hire_and_keep_fractional_santim_across_lessons(): void
    {
        foreach ([30 => 20_000, 45 => 30_000, 60 => 40_000, 90 => 60_000] as $duration => $expected) {
            $hourly = ['unit' => 'hour', 'amount' => '400', 'lessons' => [['minutes' => $duration] + self::FIRST]] + self::TERMS;
            $price = AgreementPrice::calculate($hourly, 1, false);
            self::assertSame($expected, $price->total);
            self::assertSame(OfferTerms::total($hourly + ['minutes' => $duration, 'sessions' => 1], 1), $price->total);
        }
        $lessons = [['minutes' => 30] + self::FIRST, ['minutes' => 30] + self::SECOND];
        $terms = ['unit' => 'hour', 'amount' => '10.01', 'lessons' => $lessons] + self::TERMS;
        $half = AgreementPrice::calculate($terms, 1, false);
        self::assertSame([501, 500], $half->allocations);
        self::assertSame(1001, $half->total);
        self::assertSame(OfferTerms::total($terms + ['minutes' => 30, 'sessions' => 2], 1), $half->total);
        $roster = AgreementPrice::calculate(['per_person' => true] + $terms, 3, false);
        self::assertSame([1502, 1501], $roster->allocations);
    }

    public function test_explicit_monthly_coverage_including_pagumen_and_new_year(): void
    {
        foreach ([['2023-09-06', '2023-09-11'], ['2024-09-06', '2024-09-10'],
            ['2023-09-11', '2023-09-12'], ['2024-09-10', '2024-09-11'], ['2028-02-01', '2028-02-29'],
            ['2029-02-01', '2029-02-28'], ['2029-04-01', '2029-04-30'], ['2029-05-01', '2029-05-31']] as [$start,$end]) {
            $lessons = [['date' => $start, 'allocation' => '217.45'] + self::FIRST, ['date' => $end, 'allocation' => '282.55'] + self::SECOND];
            $price = AgreementPrice::calculate(compact('start', 'end', 'lessons') + ['unit' => 'month'] + self::TERMS, 1, false);
            self::assertSame([21_745, 28_255], $price->allocations);
            self::assertSame(50_000, $price->total);
        }
    }

    public function test_periods_may_cross_years_and_allow_multiple_short_or_long_lessons_per_day(): void
    {
        foreach (['week' => '2028-01-03', 'month' => '2028-01-27'] as $unit => $end) {
            $start = '2027-12-28';
            $lessons = [];
            foreach (range(0, 6) as $hour) {
                $lessons[] = ['date' => $start, 'time' => sprintf('%02d:00', $hour), 'minutes' => 1, 'allocation' => '50.00'];
            }
            $lessons[] = ['date' => $end, 'time' => '00:00', 'minutes' => 1439, 'allocation' => '150.00'];
            $price = AgreementPrice::calculate(compact('unit', 'start', 'end', 'lessons') + ['frequency' => 8] + self::TERMS, 1, false);
            self::assertSame(50_000, $price->total);
            self::assertCount(8, $price->allocations);
        }
        // Yekatit in the Ethiopian calendar spans a Gregorian February.
        $terms = ['start' => '2028-02-09', 'end' => '2028-03-09', 'unit' => 'month'] + self::TERMS;
        self::assertSame(50_000, AgreementPrice::calculate($terms, 1, false)->total);
    }

    public function test_one_sealed_plan_is_bounded_before_funding_unit_expansion(): void
    {
        $lessons = [];
        for ($i = 0; $i < 128; $i++) {
            $lessons[] = ['time' => sprintf('%02d:%02d', intdiv($i, 60), $i % 60), 'minutes' => 1] + self::FIRST;
        }
        $base = ['unit' => 'hour', 'amount' => '60'] + self::TERMS;
        self::assertCount(128, AgreementPrice::calculate(compact('lessons') + $base, 1, false)->allocations);
        $lessons[] = ['time' => '02:08', 'minutes' => 1] + self::FIRST;
        self::expectException(DomainException::class);
        AgreementPrice::calculate(compact('lessons') + $base, 1, false);
    }

    /** @return iterable<string,array{array<string,mixed>,int?,bool?}> */
    public static function invalid(): iterable
    {
        foreach (['-1', '0', '0.00', '3.141', '1e3', '99999999999999', '1,000', ' 1'] as $amount) {
            yield 'unsupported '.$amount => [compact('amount')];
        }
        yield 'unsafe javascript integer' => [['per_person' => true, 'amount' => '9999999999999.99'], 10];
        yield 'multiplication overflow' => [['per_person' => true, 'amount' => '9999999999999.99'], PHP_INT_MAX];
        yield 'wrong currency' => [['currency' => 'USD']];
        yield 'unsupported unit' => [['unit' => 'quarter']];
        yield 'unknown grouping' => [['grouping' => 'automatic']];
        yield 'absent roster' => [[], 0];
        yield 'missing lesson' => [['lessons' => []]];
        yield 'frequency exceeds lessons' => [['frequency' => 2]];
        yield 'wrong leap year' => [['start' => '2029-02-29']];
        yield 'out of period' => [['end' => '2028-02-28']];
        yield 'start after lesson' => [['start' => '2028-03-01']];
        yield 'end after period' => [['end' => '2028-02-29', 'lessons' => [['time' => '23:30'] + self::FIRST]]];
        yield 'invalid time' => [['lessons' => [['time' => '25:00'] + self::FIRST]]];
        yield 'longer than every advertised window' => [['lessons' => [['minutes' => 1440] + self::FIRST]]];
        yield 'exceeds both rolling calendars in February' => [['unit' => 'month', 'start' => '2028-02-01', 'end' => '2028-03-02']];
        yield 'invalid duration' => [['lessons' => [['minutes' => 0] + self::FIRST]]];
        yield 'fixed has two lessons' => [['lessons' => [self::FIRST, self::SECOND]]];
        yield 'duplicate occurrence' => [['unit' => 'hour', 'lessons' => [self::FIRST, self::FIRST]]];
        yield 'uncovered leap day' => [['unit' => 'month', 'start' => '2028-02-01', 'end' => '2028-02-28']];
        yield 'invalid monthly occurrence' => [['unit' => 'month', 'start' => '2029-02-01', 'end' => '2029-03-01',
            'lessons' => [['date' => '2029-02-29'] + self::FIRST]]];
        yield 'overlap' => [['unit' => 'hour', 'lessons' => [self::FIRST, ['time' => '14:29'] + self::FIRST]]];
        yield 'duplicate slot reference' => [['lessons' => [1 => self::FIRST]]];
        yield 'voluntary cannot be positive' => [[], 1, true];
        $week = ['unit' => 'week', 'amount' => '800', 'frequency' => 2];
        $first = self::FIRST + ['allocation' => '300'];
        $second = self::SECOND + ['allocation' => '500'];
        $complete = $week + ['lessons' => [$first, $second]];
        yield 'excessive week' => [['end' => '2028-03-07'] + $complete];
        yield 'excessive month' => [['unit' => 'month', 'end' => '2028-03-31'] + $complete];
        yield 'missing allocation' => [$week + ['lessons' => [$first, self::SECOND]]];
        yield 'hourly total not supplied by client' => [['unit' => 'hour'] + $complete];
        foreach (['499.99', '500.01', '0', '-500', '500.001'] as $allocation) {
            yield 'allocation '.$allocation => [$week + ['lessons' => [$first, ['allocation' => $allocation] + $second]]];
        }
    }

    #[DataProvider('invalid')]
    public function test_refuses_inconsistent_terms(array $terms, int $learners = 1, bool $voluntary = false): void
    {
        self::expectException(DomainException::class);
        AgreementPrice::calculate($terms + self::TERMS, $learners, $voluntary);
    }
}
