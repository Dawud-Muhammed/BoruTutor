<?php

declare(strict_types=1);

namespace App\Services\Offers;

use App\Data\Hundredths;
use Illuminate\Support\Facades\Crypt;
use stdClass;

final class OfferTerms
{
    /** A flat quote covers one stated period. Hourly quotes cover all listed
     * sessions, rounded once to the nearest santim after the roster multiplier.
     *
     * @param array<string,mixed> $terms */
    public static function total(array $terms, int $learners): int
    {
        $rate = Hundredths::parse($terms['amount']);
        $count = $terms['per_person'] ? $learners : 1;
        $minutes = $terms['unit'] === 'hour' ? $terms['minutes'] * $terms['sessions'] : 60;
        abort_unless($rate > 0 && $count > 0 && $minutes > 0 && $rate <= intdiv(intdiv(PHP_INT_MAX - 30, $count), $minutes), 422);
        $amount = intdiv(($rate * $count * $minutes) + 30, 60);
        abort_if($amount < 1 || $amount > 9007199254740991, 422);

        return $amount;
    }

    /** @param array<string,mixed> $terms
     * @return array<string,mixed> */
    public static function encode(array $terms): array
    {
        $values = array_intersect_key($terms, array_flip(['unit', 'minutes', 'sessions', 'frequency', 'format', 'per_person']));
        $values['amount_santim'] = Hundredths::parse($terms['amount']);
        $values['details'] = Crypt::encryptString(json_encode(array_intersect_key($terms,
            array_flip(['message', 'approach', 'schedule', 'clarification', 'support'])), JSON_THROW_ON_ERROR));

        return $values;
    }

    /** @return array<string,mixed> */
    public static function decode(stdClass $offer): array
    {
        $terms = json_decode(Crypt::decryptString($offer->details), true, flags: JSON_THROW_ON_ERROR);
        $terms['amount'] = Hundredths::format($offer->amount_santim);
        foreach (['unit', 'minutes', 'sessions', 'frequency', 'format', 'per_person'] as $key) {
            $terms[$key] = $offer->$key;
        }

        return $terms;
    }
}
