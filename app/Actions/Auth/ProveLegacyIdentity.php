<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\LegacyCredentials;
use App\Models\User;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

final readonly class ProveLegacyIdentity
{
    public function __construct(private TwoFactorAuthenticationProvider $authenticator) {}

    public function execute(#[\SensitiveParameter] LegacyCredentials $credentials): User
    {
        $user = User::where('email', $credentials->email)->first();
        if (! $user) {
            $matches = User::whereRaw('lower(email) = ?', [mb_strtolower($credentials->email)])->limit(2)->get();
            $user = $matches->count() === 1 ? $matches->first() : null;
        }
        if ($user && ! $user->isPrivileged() && ! $user->mobile && ! $user->suspended_at && Hash::check($credentials->password, $user->password)) {
            $current = User::whereKey($user->id)->whereNull('mobile')->whereNull('suspended_at')->lockForUpdate()->first();
            if ($current && $current->session_version === $user->session_version
                && $current->email === $user->email && hash_equals($current->password, $user->password)
                && $this->hasSecondFactor($current, $credentials)) {
                return $current;
            }
        }
        throw FieldMessages::failure('email', 'auth.legacy');
    }

    private function hasSecondFactor(User $user, #[\SensitiveParameter] LegacyCredentials $credentials): bool
    {
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return true;
        }
        if ($credentials->backup && in_array($credentials->backup, $user->recoveryCodes(), true)) {
            $user->replaceRecoveryCode($credentials->backup);

            return true;
        }

        return $credentials->code && $this->authenticator->verify(
            Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $credentials->code
        );
    }
}
