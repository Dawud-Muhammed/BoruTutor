<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Auth\AuthenticateMember;
use App\Http\Requests\Auth\MobileLoginRequest;
use App\Models\User;
use App\Services\Auth\GoogleOAuth;
use App\Support\MobileLoginLimiter;
use App\Support\MobileNumber;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest;
use Laravel\Fortify\LoginRateLimiter;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkeys;

final class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LoginRequest::class, MobileLoginRequest::class);
        $this->app->bind(LoginRateLimiter::class, MobileLoginLimiter::class);
    }

    public function boot(AuthenticateMember $authenticate): void
    {
        Fortify::authenticateUsing(static function (Request $request) use ($authenticate): ?User {
            // Both Fortify's two-factor check and password sign-in validate the same request.
            if (! $request->attributes->has('login_candidate')) {
                $request->attributes->set('login_candidate', $authenticate->execute(
                    $request->input('mobile'), $request->input('password')
                ));
            }

            $candidate = $request->attributes->get('login_candidate');
            if ($candidate?->isPrivileged()) {
                $request->merge(['remember' => false]);
            }

            return $candidate;
        });
        Passkeys::authorizeLoginUsing(static fn (Request $request, PasskeyUser $user): bool => $user instanceof User && ! $user->isPrivileged() && $user->isEligible());
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'googleEnabled' => GoogleOAuth::enabled(),
            'canResetPassword' => true, 'status' => $request->session()->get('status'),
        ]));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by('factor:'.$request->session()->get('login.id')));
        RateLimiter::for('legacy', fn (Request $request) => Limit::perMinute(5)->by(hash('sha256', mb_strtolower(is_string($request->input('email')) ? $request->input('email') : ''))));
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(config('mobile.request_limit'))->by(MobileLoginLimiter::key($request)),
        ]);
        RateLimiter::for('mobile', function (Request $request): array {
            $input = $request->input('mobile');
            $mobile = is_string($input) ? MobileNumber::normalize($input) : null;

            return [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinute(config('mobile.request_limit'))->by(hash_hmac('sha256', (string) $mobile, config('app.key'))),
            ];
        });
        RateLimiter::for('verification', fn (Request $request) => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('passkeys', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }
}
