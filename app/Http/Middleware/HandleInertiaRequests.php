<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Resources\MemberResource;
use App\Support\ErrorTranslations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'errorTranslations' => Inertia::always(ErrorTranslations::for($request->session()->get('errors'))),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user() ? (new MemberResource($request->user()))->resolve($request) : null,
            ],
            'locale' => app()->getLocale(),
        ];
    }
}
