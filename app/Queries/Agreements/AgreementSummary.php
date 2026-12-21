<?php

declare(strict_types=1);

namespace App\Queries\Agreements;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class AgreementSummary
{
    public function __construct(private AgreementList $agreements) {}

    /** @return array<string,int> */
    public function for(User $member): array
    {
        return DB::query()->fromSub($this->agreements->rows($member), 'list')
            ->selectRaw('status, count(*) AS amount')->groupBy('status')->pluck('amount', 'status')->all();
    }
}
