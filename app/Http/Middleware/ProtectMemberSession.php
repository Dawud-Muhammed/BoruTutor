<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\AccountCategory;
use App\Models\User;
use App\Support\Localization\FieldMessages;
use App\Support\VerificationFlow;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ProtectMemberSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('request_id', Str::uuid()->toString());
        if ($request->routeIs('google.callback') || ($request->routeIs('discovery.index') && $request->hasAny(['lat', 'lng', 'latitude', 'longitude', 'support']))) {
            // Laravel remembers the previous GET URL even for an early session rejection.
            $request->server->set('QUERY_STRING', '');
        }
        $session = $request->session();
        $user = $request->user();
        if ($user && (! $user->isEligible() || ($user->isPrivileged() && Auth::viaRemember()) || $session->get('member_version', 0) !== $user->session_version)) {
            Auth::guard('web')->logoutCurrentDevice();
            $session->invalidate();
            $session->regenerateToken();

            return $request->expectsJson() ? response()->json(['message' => __('auth.failed')], 403) : to_route('login');
        }

        if ($request->routeIs('discovery.search', 'discovery.compare', 'bookmarks.store', 'bookmarks.destroy', 'work.store', 'work.destroy', 'offers.read', 'offers.preview', 'offers.store')
            || (! $request->isMethodSafe() && $request->routeIs('requests.*', 'agreements.*', 'bookings.*', 'messages.*'))) {
            // A different account may have signed in through another tab.
            $scope = $request->header('X-Profile-Scope', 'guest');
            abort_unless($scope === (string) ($user->id ?? 'guest'), 403);
        }

        if ($session->has('url.intended')) {
            $target = $session->pull('url.intended');
            // Login can return to one public listing. No external URL, query string or implicit save.
            if (is_string($target) && preg_match('~^/(tutors|find-work)/([a-f0-9-]{36})$~iD', $target, $match) && Str::isUuid($match[2])) {
                $session->put('url.intended', route($match[1] === 'tutors' ? 'tutors.show' : 'work.show', $match[2], false));
            }
            // An expired acceptance must return to a fresh read, never replay the POST.
            if ($user && is_string($target) && preg_match('~/agreements/([a-f0-9-]{36})/review$~iD', $target, $match)
                && Str::isUuid($match[1]) && in_array($target, [route('agreements.review', $match[1]), route('agreements.review', $match[1], false)], true)) {
                $session->put('url.intended', route('agreements.review', $match[1], false));
            }
            $destinations = ['dashboard', 'profile.edit', 'security.edit', 'appearance.edit', 'support.edit', 'notifications.index'];
            if ($user?->category === AccountCategory::Owner && $user->privilegedReady()) {
                $destinations[] = 'owner.commission';
                $destinations[] = 'owner.conditions';
            }
            foreach ($destinations as $route) {
                if ($target === route($route) || $target === route($route, absolute: false)) {
                    $session->put('url.intended', route($route, absolute: false));
                    break;
                }
            }
        }

        // Persist the browser binding before the first submission can lose its response.
        if ($request->routeIs('register', 'legacy.create', 'password.request', 'profile.edit')) {
            app(VerificationFlow::class)->secret();
        }

        if (! $request->isMethodSafe()) {
            $limit = $request->routeIs('photo.store', 'evidence.store', 'messages.upload', 'owner.branding.draft') ? config('media.max_bytes') + 65536 : 65536;
            abort_if((int) $request->header('Content-Length') > $limit, 413);
            if ($request->hasAny(['id', 'user_id', 'photo_uuid', 'photo_revision', 'google_id', 'google_id_hash', 'role', 'roles', 'staff', 'is_admin', 'category', 'account_type', 'account_category', 'access_version', 'permissions', 'mobile_verified_at', 'verified', 'suspended_at', 'session_version', 'email_verified_at', 'two_factor_secret'])) {
                throw FieldMessages::failure('mobile', 'auth.invalid_request');
            }
        }

        $response = $request->routeIs('two-factor.login.store')
            ? $this->completeSecondFactor($request, $next)
            : $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        if ($request->routeIs('google.callback')) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }
        $response->headers->set('X-Request-ID', $request->attributes->get('request_id'));

        return $response;
    }

    private function completeSecondFactor(Request $request, Closure $next): Response
    {
        // Hold the lock through Fortify's recovery-code replacement.
        return DB::transaction(static function () use ($request, $next): Response {
            $session = $request->session();
            $user = User::whereKey($session->get('login.id'))->lockForUpdate()->first();
            if (! $user || ! $user->isEligible() || ! $user->hasEnabledTwoFactorAuthentication()
                || $user->session_version !== $session->get('login.version') || $session->get('login.expires', 0) <= now()->timestamp) {
                $session->forget('login');

                return to_route('login')->withErrors(['mobile' => FieldMessages::text('mobile', 'auth.failed')]);
            }

            return $next($request);
        });
    }
}
