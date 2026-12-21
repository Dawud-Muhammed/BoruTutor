<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Content\ManagePublicContent;
use App\Actions\Content\PublishContentRelease;
use App\Actions\Content\ReviewContentTranslation;
use App\Http\Requests\Content\ContentRequest;
use App\Queries\ContentEditor;
use App\Queries\DraftSuggestions;
use App\Queries\TranslationWorkspace;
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
            'translationDesk' => fn () => app(TranslationWorkspace::class)->overview(),
            'suggestions' => fn () => app(DraftSuggestions::class)->forOwner($request->user()),
            'feedback' => $request->session()->get('content_notice'),
        ]);
    }

    public function review(ContentRequest $request, ReviewContentTranslation $review): RedirectResponse
    {
        $review->execute($request->user(), $request->validated('locale'), $request->integer('sourceVersion'), $request->integer('version'),
            $request->validated('field'), $request->validated('operation'), $request->validated('text'), $request->validated('suggestion'));

        return to_route('owner.content', ['locale' => $request->validated('returnTo')])->with('content_notice', 'contentDraftSaved');
    }

    public function release(ContentRequest $request, PublishContentRelease $release): RedirectResponse
    {
        $release->execute($request->user(), $request->validated('versions'), $request->integer('sourceVersion'),
            $request->validated('brandingVersion'), $request->validated('reason'), $request->validated('undo'));

        return to_route('owner.content', ['locale' => $request->validated('returnTo')])->with('content_notice', $request->filled('undo') ? 'eventContentRestored' : 'eventContentPublished');
    }

    public function preview(Request $request, int $revision, PublicSiteController $site): HttpResponse
    {
        Inertia::encryptHistory();
        $version = $request->query('version');
        abort_if($request->has('version') && (! is_string($version) || ! ctype_digit($version)), 422);
        $content = $this->editor->preview($request->user(), $revision, $version === null ? null : (int) $version);
        $request->attributes->set('previewFields', $content['fields']);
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
            $request->validated('fields'), $request->validated('popular'), $request->validated('sourceVersion'));

        return to_route('owner.content', ['locale' => $locale])->with('content_notice', 'contentDraftSaved');
    }

    public function publish(ContentRequest $request, string $locale): RedirectResponse
    {
        $this->changes->publish($request->user(), $locale, $request->integer('version'), $request->validated('reason'), $request->boolean('retain'), $request->validated('sourceVersion'));

        return to_route('owner.content', ['locale' => $locale])->with('content_notice', 'eventContentPublished');
    }

    public function restore(ContentRequest $request, string $locale): RedirectResponse
    {
        $this->changes->restore($request->user(), $locale, $request->integer('version'),
            $request->integer('source'), $request->validated('reason'), englishVersion: $request->validated('sourceVersion'), retain: $request->boolean('retain'));

        return to_route('owner.content', ['locale' => $locale])->with('content_notice', 'eventContentRestored');
    }
}
