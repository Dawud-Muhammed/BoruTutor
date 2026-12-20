<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\ChangePassword;
use App\Actions\Auth\RevokeOtherSessions;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Services\Auth\GoogleOAuth;
use App\Support\Localization\FieldMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

final class SecurityController
{
    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $privileged = $request->user()->isPrivileged();
        $canManagePasskeys = ! $privileged && Features::canManagePasskeys();
        $props = [
            'googleEnabled' => ! $privileged && GoogleOAuth::enabled(),
            'googleLinked' => $request->user()->google_id_hash !== null,
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'canManagePasskeys' => $canManagePasskeys,
            'passkeys' => $canManagePasskeys
                ? $request->user()
                    ->passkeys()
                    ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
                    ->latest()
                    ->get()
                    ->map(fn ($passkey) => [
                        'id' => $passkey->id,
                        'name' => $passkey->name,
                        'authenticator' => $passkey->authenticator,
                        'created_at' => $passkey->created_at->toISOString(),
                        'last_used_at' => $passkey->last_used_at?->toISOString(),
                    ])
                    ->values()
                    ->all()
                : [],
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];

        if (Features::canManageTwoFactorAuthentication()) {
            if (! $privileged) {
                $request->ensureStateIsValid();
            }

            $props['twoFactorEnabled'] = $request->user()->hasEnabledTwoFactorAuthentication();
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        return Inertia::render('settings/security', $props);
    }

    public function update(PasswordUpdateRequest $request, ChangePassword $change): RedirectResponse
    {
        $user = $change->execute($request->user(), $request->validated('password'), $request->session()->getId());
        $request->session()->put('member_version', $user->session_version);
        $request->session()->regenerate(true);
        Inertia::flash('toast', ['type' => 'success', 'message' => FieldMessages::variants('auth.password_updated')]);

        return to_route('security.edit');
    }

    public function revoke(Request $request, RevokeOtherSessions $revoke): RedirectResponse
    {
        $user = $request->user();
        $revoke->execute($user, $request->session()->getId());
        $request->session()->put('member_version', $user->session_version);
        $request->session()->regenerate(true);
        Inertia::flash('toast', ['type' => 'success', 'message' => FieldMessages::variants('auth.revoked')]);

        return to_route('security.edit');
    }
}
