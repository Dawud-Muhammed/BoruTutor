<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticateMember;
use App\Actions\Auth\ConnectGoogleAccount;
use App\Actions\Auth\DisconnectGoogleAccount;
use App\Services\Auth\GoogleOAuth;
use App\Support\GoogleRegistration;
use App\Support\Localization\FieldMessages;
use App\Support\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Symfony\Component\HttpFoundation\Response;

final readonly class GoogleController
{
    public function __construct(private GoogleOAuth $google) {}

    public function start(Request $request): Response
    {
        return Inertia::location($this->google->start($request->user()));
    }

    public function callback(
        Request $request,
        ConnectGoogleAccount $connect,
        GoogleRegistration $registration,
        AuthenticateMember $authenticate,
    ): RedirectResponse {
        $actor = $request->user();
        $query = $request->query();
        $request->query->replace([]);

        try {
            $identity = $this->google->complete($actor, $query);
            if ($actor) {
                $connect->execute($actor, $identity['hash']);
                $request->session()->regenerate(true);
                Inertia::flash('toast', ['type' => 'success', 'message' => FieldMessages::variants('google.connected')]);

                return to_route('security.edit');
            }

            $user = $authenticate->byGoogleIdentity($identity['hash']);
            if (! $user) {
                $request->session()->regenerate(true);
                $registration->begin($identity['hash'], $identity['name']);

                return to_route('register');
            }
        } catch (ValidationException $error) {
            SecurityLog::record('google.refused', $actor?->id);

            return to_route($actor ? 'security.edit' : 'login')->withErrors($error->errors());
        }

        SecurityLog::record('google.identity_verified', $user->id);
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->regenerate(true);
            $request->session()->put('login', ['id' => $user->id, 'remember' => false]);
            TwoFactorAuthenticationChallenged::dispatch($user);

            return to_route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(['google', 'mobile_flow.google_ticket']);

        return to_route('register');
    }

    public function disconnect(Request $request, DisconnectGoogleAccount $disconnect): RedirectResponse
    {
        $session = $request->session();
        $user = $disconnect->execute($request->user(), $session->getId());
        $session->forget('google');
        $session->put('member_version', $user->session_version);
        $session->regenerate(true);
        Inertia::flash('toast', ['type' => 'success', 'message' => FieldMessages::variants('google.disconnected')]);

        return to_route('security.edit');
    }
}
