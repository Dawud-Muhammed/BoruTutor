<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Preferences\UpdateLanguagePreference;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\Languages;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class ResolveLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $previous = app()->getLocale();
        $member = $request->user();
        $locale = Languages::valid($member?->locale)
            ?? Languages::valid($request->session()->get('language_choice'))
            ?? Languages::guest($request);
        $request->attributes->set('locale', $locale);
        app()->setLocale($locale);

        try {
            $response = $next($request);
            if ($member?->getAuthIdentifier() !== $request->user()?->getAuthIdentifier()) {
                Inertia::clearHistory();
            }
            if ($response instanceof JsonResponse && $response->getStatusCode() === 423) {
                $response->setData(['message' => __('access.confirmHint')]);
            }
            if ($request->routeIs('logout') && ($response->isSuccessful() || $response->isRedirect())) {
                UpdateLanguagePreference::remember($locale);
            }
            if ($response->isRedirect()) {
                FieldMessages::flash($request);
            }
            if (! $response->headers->has('Content-Language')) {
                $response->headers->set('Content-Language', $request->routeIs('language.update') && $response->isSuccessful() ? $request->input('locale') : $locale);
            }
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        } finally {
            app()->setLocale($previous);
        }
    }
}
