<?php

declare(strict_types=1);

namespace App\Queries\Family;

use App\Enums\AccountCategory;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class LinkedLearners
{
    public static function for(User $guardian): Builder
    {
        return DB::table('guardian_links as g')
            ->join('users as u', 'u.id', '=', 'g.learner_id')
            ->where('g.guardian_id', $guardian->id)->where('g.status', 'accepted')
            ->where('u.category', AccountCategory::Member->value)
            ->whereNotNull('u.mobile')->whereNotNull('u.mobile_verified_at')->whereNull('u.suspended_at');
    }

    public static function rosters(User $guardian): Builder
    {
        return DB::table('family_rosters as f')->where('f.guardian_id', $guardian->id)
            ->whereNotExists(DB::table('family_roster_members as m')->selectRaw('1')
                ->whereColumn('m.roster_id', 'f.id')
                ->whereNotIn('m.link_id', self::for($guardian)->select('g.id')));
    }
}
