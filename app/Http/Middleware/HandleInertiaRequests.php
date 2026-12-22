<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\LessonPlan;
use App\Http\Resources\MemberResource;
use App\Queries\Branding;
use App\Queries\NotificationInbox;
use App\Services\Access\Workspace;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiScope;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\Languages;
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
        $access = app(AiAccess::class);
        if ($request->user()?->isPrivileged() || ! $request->user()) {
            Inertia::clearHistory();
        }

        $suggest = $request->routeIs('owner.content') && $access->siteTranslation($request);
        $publicTranslation = $request->routeIs('tutors.show', 'work.show') && $access->siteTranslation($request);

        return [
            ...parent::share($request),
            'branding' => Inertia::always(fn () => app(Branding::class)->shared($request)),
            'unreadCount' => Inertia::always(fn () => NotificationInbox::unread($request->user())),
            'workspace' => Inertia::always(fn () => app(Workspace::class)->share($request)),
            'errorTranslations' => Inertia::always(FieldMessages::render($request->session()->get('field_messages', []))),
            'name' => config('app.name'),
            'lessonLimits' => ['maxLessons' => LessonPlan::MAX_LESSONS, 'maxMinutes' => LessonPlan::MAX_MINUTES],
            'auth' => [
                'user' => $request->user() ? (new MemberResource($request->user()))->resolve($request) : null,
            ],
            'locale' => app()->getLocale(),
            'ai' => Inertia::always([
                'scope' => config('ai.assistant') || $suggest || $publicTranslation || $request->routeIs('translations.demo') ? AiScope::owner($request) : '',
                'assistant' => $access->available('assistant') && (! $request->user()?->isPrivileged() || $request->user()->privilegedReady()),
                'siteTranslation' => $suggest,
                'profileTranslation' => $publicTranslation,
                'translation' => config('ai.demo') === true && $access->available('translation'),
                'mode' => $access->mode(),
                'canActivate' => $access->canActivate($request),
                'active' => $access->consented($request),
                'fake' => config('ai.fake') === true,
            ]),
            'preferences' => Inertia::always($request->attributes->get('preferences')),
            'messages' => fn () => Languages::messages(app()->getLocale(), $request),
        ];
    }
}
