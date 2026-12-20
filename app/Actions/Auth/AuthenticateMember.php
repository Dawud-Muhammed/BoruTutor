<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Fortify;

final class AuthenticateMember
{
    /** An unlinked identity may register. An ineligible member must stop here. */
    public function byGoogleIdentity(string $identity): ?User
    {
        $user = User::where('google_id_hash', $identity)->first();
        if ($user && ($user->isPrivileged() || ! $user->isEligible())) {
            throw FieldMessages::failure('google', 'google.failed');
        }

        return $user;
    }

    public function execute(string $mobile, #[\SensitiveParameter] string $password): ?User
    {
        $user = User::where('mobile', $mobile)->first();
        if (! $user || ! Hash::check($password, $user->password) || ! $user->isEligible()
            || ($user->isPrivileged() && ! Fortify::confirmsTwoFactorAuthentication())) {
            return null;
        }
        if (Hash::needsRehash($user->password)) {
            $hash = Hash::make($password);
            $updated = User::whereKey($user->id)->where('password', $user->password)
                ->where('session_version', $user->session_version)->whereNull('suspended_at')
                ->update(['password' => $hash]);
            if (! $updated) {
                return null;
            }
            $user->password = $hash;
            $user->syncOriginalAttribute('password');
        }

        return $user;
    }
}
