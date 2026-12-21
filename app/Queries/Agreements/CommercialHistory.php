<?php

declare(strict_types=1);

namespace App\Queries\Agreements;

use App\Models\User;
use App\Policies\PayoutDestinationPolicy;
use App\Queries\Access\Pages;
use App\Services\Access\Authority;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final class CommercialHistory
{
    /** @return array<string,mixed> */
    public function conditions(User $actor): array
    {
        app(Authority::class)->owner($actor);
        $query = DB::table('agreement_conditions')->orderByDesc('version');

        return [
            'version' => (int) $query->max('version'),
            'history' => Pages::present($query->paginate(10), static fn (stdClass $row): array => [
                'id' => $row->version, 'terms' => $row->terms,
                'time' => Date::parse($row->published_at)->toISOString(),
            ]),
        ];
    }

    /** @return array<string,mixed> */
    public function destinations(User $actor): array
    {
        abort_unless(app(PayoutDestinationPolicy::class)->manage($actor), 403);
        $query = DB::table('tutor_payout_destinations')->where('tutor_id', $actor->id)->orderByDesc('version');
        $latest = $query->first();

        return [
            'version' => $latest->version ?? 0,
            'destination' => CommercialTerms::destination($latest),
            'history' => Pages::present($query->paginate(10), static fn (stdClass $row): array => [
                'id' => $row->version, 'masked' => CommercialTerms::destination($row)['masked'] ?? null,
                'time' => Date::parse($row->registered_at)->toISOString(),
            ]),
        ];
    }
}
