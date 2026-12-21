<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Content\ManagePublicContent;
use App\Http\Requests\Content\ContentRequest;
use App\Queries\ContentEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final readonly class ContentController
{
    public function __construct(private ContentEditor $editor, private ManagePublicContent $changes) {}

    public function index(ContentRequest $request): Response
    {
        Inertia::encryptHistory();
        $locale = $request->validated('locale', app()->getLocale());

        return Inertia::render('owner/content', $this->editor->show($request->user(), $locale) + [
            'feedback' => $request->session()->get('content_notice'),
        ]);
    }

    public function preview(Request $request, int $revision, PublicSiteController $site): HttpResponse
    {
        Inertia::encryptHistory();
        $version = $request->query('version');
        abort_if($request->has('version') && (! is_string($version) || ! ctype_digit($version)), 422);
        $content = $this->editor->preview($request->user(), $revision, $version === null ? null : (int) $version);
        // ResolveLanguage restores the request locale after the response. A
        // preview must not change the owner's saved language preference.
        app()->setLocale($content['locale']);
        $response = $site->preview($request, $content)->toResponse($request);
        $response->headers->set('Content-Language', $content['locale']);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function draft(ContentRequest $request, string $locale): RedirectResponse
    {
        $this->changes->draft($request->user(), $locale, $request->integer('version'),
            $request->validated('fields'), $request->validated('popular'));

        return to_route('owner.content', ['locale' => $locale])->with('content_notice', 'contentDraftSaved');
    }

    public function publish(ContentRequest $request, string $locale): RedirectResponse
    {
        $this->changes->publish($request->user(), $locale, $request->integer('version'), $request->validated('reason'));

        return to_route('owner.content', ['locale' => $locale])->with('content_notice', 'eventContentPublished');
    }

    public function restore(ContentRequest $request, string $locale): RedirectResponse
    {
        $this->changes->restore($request->user(), $locale, $request->integer('version'),
            $request->integer('source'), $request->validated('reason'));

        return to_route('owner.content', ['locale' => $locale])->with('content_notice', 'eventContentRestored');
    }
}
