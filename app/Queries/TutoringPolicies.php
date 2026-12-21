<?php

declare(strict_types=1);

namespace App\Queries;

use App\Data\TutoringQuote;
use App\Models\User;
use App\Queries\Access\Pages;
use App\Services\Access\Authority;
use DomainException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final class TutoringPolicies
{
    public function version(): int
    {
        return (int) DB::table('tutoring_commission_policies')->max('version');
    }

    public function latest(): ?stdClass
    {
        $policy = DB::table('tutoring_commission_policies')->orderByDesc('version')->first();

        return $policy && ! array_diff_assoc(TutoringQuote::TERMS, (array) $policy) ? $policy : null;
    }

    /** Omit the version for a new quote. Supply the accepted version for historical checks. */
    public function paid(int $total, string $currency, ?int $version = null): TutoringQuote
    {
        $policy = $version === null ? $this->latest() : DB::table('tutoring_commission_policies')->where('version', $version)->first();
        if (! $policy || array_diff_assoc(TutoringQuote::TERMS, (array) $policy)) {
            throw new DomainException('No applicable tutoring commission policy.');
        }

        return TutoringQuote::calculate($total, $currency, $policy->version, $policy->rate_bps, $policy->rounding);
    }

    /** @return array<string,mixed> */
    public function listing(User $actor): array
    {
        app(Authority::class)->owner($actor);
        $policies = DB::table('tutoring_commission_policies')->orderByDesc('version');
        $present = static fn (stdClass $row): array => [
            'id' => $row->version,
            'rateBps' => $row->rate_bps,
            'rounding' => $row->rounding,
            'reason' => $row->reason,
            'publisher' => $row->published_by,
            'publishedAt' => Date::parse($row->published_at)->toISOString(),
        ];
        $page = $policies->paginate(10);
        $active = $page->currentPage() === 1 ? $page->first() : $policies->reorder('version', 'desc')->offset(0)->first();

        return [
            'activePolicy' => $active ? $present($active) : null,
            'history' => Pages::present($page, $present),
        ];
    }
}
