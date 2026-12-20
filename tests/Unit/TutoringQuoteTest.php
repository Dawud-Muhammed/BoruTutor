<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Data\TutoringQuote;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TutoringQuoteTest extends TestCase
{
    public function test_b17_charges_once_on_the_combined_booking_total(): void
    {
        $quote = TutoringQuote::calculate(30_000 + 50_000, 'ETB', 1, 500, 'half_up');
        self::assertSame(80_000, $quote->total);
        self::assertSame(4_000, $quote->commission);
        self::assertSame(76_000, $quote->net);
        self::assertSame('booking_total', TutoringQuote::TERMS['basis']);
    }

    public function test_rounding_is_deterministic_at_exact_and_fractional_santim_boundaries(): void
    {
        foreach ([
            [1, 0, 'ceiling', 0],
            [1, 1, 'ceiling', 1],
            [1, 4999, 'half_up', 0],
            [1, 5000, 'half_up', 1],
            [1, 5000, 'floor', 0],
            [3, 5000, 'floor', 1],
            [3, 5000, 'half_up', 2],
            [200, 50, 'ceiling', 1],
            [20_001, 2500, 'ceiling', 5_001],
            [PHP_INT_MAX, 10_000, 'half_up', PHP_INT_MAX],
            [PHP_INT_MAX, 5000, 'floor', intdiv(PHP_INT_MAX, 2)],
            [PHP_INT_MAX, 5000, 'ceiling', intdiv(PHP_INT_MAX, 2) + 1],
        ] as [$amount, $rate, $rounding, $expected]) {
            $quote = TutoringQuote::calculate($amount, 'ETB', 9, $rate, $rounding);
            self::assertSame($expected, $quote->commission);
            self::assertSame($amount - $expected, $quote->net);
            self::assertGreaterThanOrEqual(0, $quote->net);
        }
    }

    public function test_voluntary_tutoring_never_requires_a_policy_or_produces_a_charge(): void
    {
        $free = TutoringQuote::voluntary(0, 'ETB');
        self::assertSame([0, 0, 0, null], [$free->total, $free->commission, $free->net, $free->version]);
        $this->expectException(DomainException::class);
        TutoringQuote::voluntary(1, 'ETB');
    }

    /** @return iterable<string,array{int,string,int,int,string}> */
    public static function invalid(): iterable
    {
        yield 'negative' => [-1, 'ETB', 1, 1, 'floor'];
        yield 'free on paid route' => [0, 'ETB', 1, 1, 'floor'];
        yield 'currency' => [1, 'USD', 1, 1, 'floor'];
        yield 'missing version' => [1, 'ETB', 0, 1, 'floor'];
        yield 'negative rate' => [1, 'ETB', 1, -1, 'floor'];
        yield 'negative net' => [10_000, 'ETB', 1, 10_001, 'floor'];
        yield 'implicit rounding' => [1, 'ETB', 1, 1, ''];
        yield 'unsupported rounding' => [1, 'ETB', 1, 1, 'bankers'];
    }

    #[DataProvider('invalid')]
    public function test_invalid_terms_are_rejected(int $amount, string $currency, int $version, int $rate, string $rounding): void
    {
        $this->expectException(DomainException::class);
        TutoringQuote::calculate($amount, $currency, $version, $rate, $rounding);
    }
}
