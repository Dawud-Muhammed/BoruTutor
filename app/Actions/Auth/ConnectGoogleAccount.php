<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConnectGoogleAccount
{
    public function execute(User $actor, string $identity): void
    {
        try {
            DB::transaction(static function () use ($actor, $identity): void {
                $user = $actor->lockForAccountChange();
                if ($user->google_id_hash !== null) {
                    if (hash_equals($user->google_id_hash, $identity)) {
                        return;
                    }
                    throw ValidationException::withMessages(['google' => __('google.conflict')]);
                }

                $user->google_id_hash = $identity;
                $user->save();
                SecurityLog::record('google.connected', $user->id);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['google' => __('google.conflict')]);
        }
    }
}
