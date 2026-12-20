<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\DisplayPreferences;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $preferences = $actor ? DisplayPreferences::member($actor) : DisplayPreferences::guest($request);
        $request->attributes->set('preferences', $preferences);
        View::share(['appearance' => $preferences['appearance'], 'preferences' => $preferences]);

        try {
            return $next($request);
        } finally {
            View::share(['appearance' => null, 'preferences' => null]);
        }
    }
}
