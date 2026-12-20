<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\Localization\FieldMessages;
use App\Support\SecurityLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class ConnectGoogleAccount
{
    public function execute(User $actor, string $identity): void
    {
        try {
            DB::transaction(static function () use ($actor, $identity): void {
                $user = $actor->lockForAccountChange();
                if ($user->isPrivileged()) {
                    throw new AuthorizationException;
                }
                if ($user->google_id_hash !== null) {
                    if (hash_equals($user->google_id_hash, $identity)) {
                        return;
                    }
                    throw FieldMessages::failure('google', 'google.conflict');
                }

                $user->google_id_hash = $identity;
                $user->save();
                SecurityLog::record('google.connected', $user->id);
            });
        } catch (UniqueConstraintViolationException) {
            throw FieldMessages::failure('google', 'google.conflict');
        }
    }
}
