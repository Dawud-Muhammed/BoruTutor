<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Queries\PublishedContent;
use App\Queries\ReferenceData;
use App\Support\Localization\Languages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class PublicSiteController
{
    public const PAGES = [
        'home' => 'home', 'how-it-works' => 'site.how', 'faq' => 'site.faq',
        'about' => 'site.about', 'contact' => 'site.contact', 'volunteer' => 'site.volunteer',
        'find-work' => 'site.work', 'courses-books' => 'site.courses',
    ];

    public function __construct(private ReferenceData $references) {}

    public function show(Request $request, PublishedContent $published): Response
    {
        $section = array_search($request->route()?->getName(), self::PAGES, true);
        abort_if($section === false, 404);

        return $this->render($section, $published->forLocale(app()->getLocale()));
    }

    /** @param array{locale:string,revision:int,fields:array<string,string>,popular:list<string>} $content */
    public function preview(Request $request, array $content): Response
    {
        $section = $request->query('page', 'home');
        abort_unless(is_string($section) && isset(self::PAGES[$section]), 404);

        return $this->render($section, $content, true)->with([
            'locale' => $content['locale'],
            'messages' => Languages::messages($content['locale'], $request),
        ]);
    }

    /** @param array{locale:string,revision:int,fields:array<string,string>,popular:list<string>} $content */
    private function render(string $section, array $content, bool $preview = false): Response
    {
        $props = ['section' => $section, 'site' => $content, 'preview' => $preview];
        if ($section === 'home') {
            $props['subjects'] = array_column($this->references->search('subject'), 'code');
            $props['areas'] = array_column($this->references->search('area'), 'code');
        }

        return Inertia::render($section === 'home' ? 'welcome' : 'information', $props);
    }
}
