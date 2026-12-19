<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateAccountProfile
{
    public function execute(User $actor, string $name, ?string $email): void
    {
        try {
            DB::transaction(function () use ($actor, $name, $email): void {
                $user = $actor->lockForAccountChange();
                $user->fill(['name' => $name, 'email' => $email]);
                if ($user->isDirty('email')) {
                    $user->email_verified_at = null;
                }
                $user->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('auth.email_taken')]);
        }
    }
}
