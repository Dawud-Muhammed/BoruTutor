<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;

final class DeleteMemberAccount
{
    public function execute(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $user = $actor->lockForAccountChange();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            SecurityLog::record('account.deleted', $user->id);
            $user->delete();
        });
    }
}
