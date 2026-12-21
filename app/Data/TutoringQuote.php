<?php

declare(strict_types=1);

namespace App\Data;

use DomainException;

/** A reproducible quote, in santim. An agreement can retain the exact version and amounts. */
final readonly class TutoringQuote
{
    public const TERMS = [
        'currency' => 'ETB',
        'basis' => 'booking_total',
        'method' => 'percentage',
        'recipient' => 'tutor',
        'payment_route' => 'mpesa_c2b_b2c',
    ];

    public const ROUNDING = ['half_up', 'floor', 'ceiling'];

    private const SCALE = 10_000;

    private function __construct(
        public int $total,
        public int $commission,
        public int $net,
        public ?int $version,
        public ?int $rateBps,
        public ?string $rounding,
    ) {
        if ($commission < 0 || $net < 0 || $total !== $commission + $net) {
            throw new DomainException('Inconsistent tutoring amounts.');
        }
    }

    /** Phase 8 offers and final agreements use one half-up rounding for the entire roster. */
    public static function gross(int $rate, int $count, int $minutes = 60): int
    {
        if ($rate <= 0 || $count <= 0 || $minutes <= 0 || $rate > intdiv(intdiv(PHP_INT_MAX - 30, $count), $minutes)) {
            throw new DomainException('comAmount');
        }

        $total = intdiv(($rate * $count * $minutes) + 30, 60);
        if ($total < 1 || $total > 9_007_199_254_740_991) {
            throw new DomainException('comAmount');
        }

        return $total;
    }

    public static function calculate(int $total, string $currency, int $version, int $rateBps, string $rounding): self
    {
        if ($currency !== self::TERMS['currency'] || $total <= 0 || $version < 1 || $rateBps < 0 || $rateBps > self::SCALE) {
            throw new DomainException('Invalid paid tutoring terms.');
        }
        // Split before multiplication to avoid overflow even at PHP_INT_MAX.
        // Apply one rounding decision to the full booking, never to each lesson.
        $adjustment = match ($rounding) {
            'half_up' => intdiv(self::SCALE, 2),
            'floor' => 0,
            'ceiling' => self::SCALE - 1,
            default => throw new DomainException('Unsupported rounding rule.'),
        };
        $commission = intdiv($total, self::SCALE) * $rateBps
            + intdiv(($total % self::SCALE) * $rateBps + $adjustment, self::SCALE);

        return new self($total, $commission, $total - $commission, $version, $rateBps, $rounding);
    }

    public static function voluntary(int $total, string $currency): self
    {
        if ($total !== 0 || $currency !== 'ETB') {
            throw new DomainException('Voluntary tutoring must remain free.');
        }

        return new self(0, 0, 0, null, null, null);
    }
}
