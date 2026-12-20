<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Preferences\UpdateLanguagePreference;
use App\Concerns\PasswordPolicy;
use App\Contracts\AiProvider;
use App\Models\User;
use App\Services\Ai\AiAccess;
use App\Services\Ai\OpenAiResponses;
use App\Services\Ai\Simulation;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\LocalizedValidator;
use App\Support\SecurityLog;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AiAccess::class);
        $this->app->bind(AiProvider::class, static fn (): AiProvider => config('ai.fake') ? new Simulation : new OpenAiResponses);
        config(['inertia.devtools.enabled' => false, 'inertia.history.encrypt' => true]);
    }

    public function boot(): void
    {
        Validator::resolver(static fn ($translator, $data, $rules, $messages, $attributes) => new LocalizedValidator($translator, $data, $rules, $messages, $attributes));
        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(function (): Password {
            $rule = Password::min(PasswordPolicy::MINIMUM)->mixedCase()->numbers()->symbols()->rules(
                static function (string $attribute, mixed $value, Closure $fail): void {
                    // Laravel's symbols() also accepts a space. Require punctuation or a symbol.
                    if (is_string($value) && ! preg_match('/[\p{P}\p{S}]/u', $value)) {
                        $fail(FieldMessages::text($attribute, 'validation.password.symbols'));
                    }
                }
            );

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });

        Event::listen(Login::class, static function (Login $event): void {
            if (! $event->user instanceof User) {
                throw new \LogicException('Expected a member.');
            }
            app(UpdateLanguagePreference::class)->onLogin($event->user);
            session()->forget(['mobile_flow', 'flow_key', 'reset_grant', 'reset_until', 'login', 'google', 'privilege.setup', 'auth.password_confirmed_at']);
            session()->put('member_version', $event->user->session_version);
            if ($event->user->isPrivileged() && request()->routeIs('login.store', 'two-factor.login.store')) {
                session()->put('auth.password_confirmed_at', now()->timestamp);
            }
            SecurityLog::record('login.succeeded', $event->user->id);
        });
        Event::listen(TwoFactorAuthenticationChallenged::class, static function (TwoFactorAuthenticationChallenged $event): void {
            session()->put(['login.version' => $event->user->session_version, 'login.expires' => now()->addMinutes(5)->timestamp]);
        });
        Event::listen([
            Failed::class, TwoFactorAuthenticationFailed::class, TwoFactorAuthenticationConfirmed::class,
            TwoFactorAuthenticationEnabled::class, TwoFactorAuthenticationDisabled::class, RecoveryCodeReplaced::class,
            RecoveryCodesGenerated::class, PasskeyRegistered::class, PasskeyDeleted::class,
        ], static function (object $event): void {
            SecurityLog::record(class_basename($event), $event->user->id ?? null);
        });
    }
}
