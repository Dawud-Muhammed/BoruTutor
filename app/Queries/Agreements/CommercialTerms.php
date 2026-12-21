<?php

declare(strict_types=1);

namespace App\Queries\Agreements;

use App\Data\AgreementPrice;
use App\Data\TutoringQuote;
use App\Queries\TutoringPolicies;
use App\Support\MobileNumber;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class CommercialTerms
{
    public function __construct(private TutoringPolicies $policies) {}

    /** @return array{version:int,masked:string}|null */
    public static function destination(?stdClass $row): ?array
    {
        if (! $row?->encrypted_phone) {
            return null;
        }

        try {
            $phone = Crypt::decryptString($row->encrypted_phone);
        } catch (DecryptException) {
            return null;
        }

        return preg_match('/^\+2517[0-9]{8}$/D', $phone)
            ? ['version' => $row->version, 'masked' => MobileNumber::mask($phone)]
            : null;
    }

    /**
     * AgreementBook already holds the shared access and tutor locks
     * against Owner publication and tutor registration, including first inserts.
     *
     * @return array<string,mixed>
     */
    public function current(int $tutorId, bool $voluntary = false): array
    {
        $conditions = DB::table('agreement_conditions')->orderByDesc('version')->first(['version', 'terms']);
        $policy = $voluntary ? null : $this->policies->latest();
        $destination = $voluntary ? null : self::destination(DB::table('tutor_payout_destinations')
            ->where('tutor_id', $tutorId)->orderByDesc('version')->first(['version', 'encrypted_phone']));

        return [
            'conditions' => $conditions ? (array) $conditions : null,
            'policy' => $policy ? TutoringQuote::TERMS + [
                'version' => $policy->version, 'rateBps' => $policy->rate_bps, 'rounding' => $policy->rounding,
            ] : null,
            'destination' => $destination,
            'missing' => array_values(array_filter([
                ! $voluntary && ! $policy ? 'comNoPolicy' : null,
                ! $voluntary && ! $destination ? 'comNoDestination' : null,
                ! $conditions ? 'comNoConditions' : null,
            ])),
        ];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function quote(array $input, int $learners, int $tutorId, bool $voluntary = false): array
    {
        $price = AgreementPrice::calculate($input, $learners, $voluntary);
        $terms = $this->current($tutorId, $voluntary);
        $policy = $terms['policy'];
        $units = [];
        $commission = $policy || $voluntary ? 0 : null;
        if (! $voluntary) {
            // The policy applies exactly once per future booking. Separate
            // bookings can round differently from one combined booking.
            $indexes = array_keys($price->allocations);
            $groups = $input['grouping'] === 'together' ? [$indexes] : array_chunk($indexes, 1);
            foreach ($groups as $lessons) {
                $total = count($lessons) === 1 ? $price->allocations[$lessons[0]] : $price->total;
                $fee = $policy ? TutoringQuote::calculate($total, 'ETB', $policy['version'], $policy['rateBps'], $policy['rounding']) : null;
                $units[] = ['lessons' => $lessons, 'total' => $total, 'commission' => $fee?->commission, 'net' => $fee?->net];
                if ($fee) {
                    $commission += $fee->commission;
                }
            }
        }

        return $terms + (array) $price + [
            'hourlyRounding' => ! $voluntary && $input['unit'] === 'hour' ? 'half_up' : null,
            'currency' => 'ETB', 'units' => $units, 'commission' => $commission,
            'net' => $commission === null ? null : $price->total - $commission,
        ];
    }
}
