<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\Localization\FieldMessages;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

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
            throw FieldMessages::failure('email', 'auth.email_taken');
        }
    }
}
