<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Auth\RevokeOtherSessions;
use App\Enums\AccountCategory;
use App\Models\User;
use App\Services\Access\AccessAudit;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final readonly class ProtectPrivilegedAccess
{
    private const SETUP = ['two-factor.enable', 'two-factor.confirm', 'two-factor.qr-code', 'two-factor.secret-key'];

    public function __construct(private AccessAudit $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $category = match (true) {
            $request->is('owner', 'owner/*') => AccountCategory::Owner,
            $request->is('staff', 'staff/*') => AccountCategory::Staff,
            default => null,
        };
        if ($category && $user->category !== $category) {
            $this->deny($user);
        }
        if (! $user->isPrivileged()) {
            return $next($request);
        }

        if ($request->routeIs('google.*', 'passkey.*', 'two-factor.disable', 'profile.destroy', 'mobile.store')) {
            $this->deny($user);
        }

        $setup = $request->routeIs(...self::SETUP);
        if (! $user->privilegedReady() && ! $setup && ! $request->routeIs(
            'security.edit', 'logout', 'password.confirm', 'password.confirm.store', 'password.confirmation',
            'language.update', 'preferences.update', 'workspace.version'
        )) {
            if ($request->isMethodSafe() && ! $request->expectsJson() && ! $category) {
                return to_route('security.edit');
            }
            $this->deny($user);
        }

        if ($setup) {
            $next = fn (Request $request) => $this->setup($request, $user, $next);
        }
        if ($category || $request->routeIs('security.edit', 'two-factor.*')) {
            return app(RequirePassword::class)->handle($request, $next, null, 900);
        }

        return $next($request);
    }

    private function setup(Request $request, User $actor, Closure $next): Response
    {
        if ($actor->privilegedReady()) {
            $this->deny($actor);
        }

        if ($request->routeIs('two-factor.confirm') && RateLimiter::hit('privilege-confirm:'.$actor->id) > 6) {
            abort(429);
        }

        // A password-only session must never inherit access after another session enrolls a factor.
        return DB::transaction(function () use ($request, $actor, $next): Response {
            $user = $actor->lockForAccountChange();
            abort_if($user->privilegedReady(), 403);
            Auth::setUser($user);
            $session = $request->session();
            if ($request->routeIs('two-factor.enable')) {
                $request->merge(['force' => true]);
            } else {
                abort_unless($session->get('privilege.setup') === [$user->id, $user->session_version], 403);
            }

            $response = $next($request);
            if (! $request->isMethod('POST') || (! $response->isSuccessful() && ! $response->isRedirect())) {
                return $response;
            }

            // Fortify saves the factor inside the downstream controller.
            $current = User::findOrFail($user->id);
            if ($request->routeIs('two-factor.confirm') && ! $current->privilegedReady()) {
                return $response;
            }
            app(RevokeOtherSessions::class)->execute($current, $session->getId());
            Auth::setUser($current);
            $session->put('member_version', $current->session_version);
            $session->regenerate(true);
            if ($current->privilegedReady()) {
                $session->forget('privilege.setup');
                $current->increment('access_version');
                $this->audit->record($current, $current->category->value.'.enrolled', $current->category->value, $current->id, ['status' => 'enrolling'], ['status' => 'active']);
            } else {
                $session->put('privilege.setup', [$current->id, $current->session_version]);
            }

            return $response;
        });
    }

    private function deny(User $user): never
    {
        $this->audit->record($user, 'access.denied', 'access', outcome: 'denied');
        abort(403);
    }
}
