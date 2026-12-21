<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Discovery\SearchTutors;
use App\Data\ServiceAreas;
use App\Queries\Branding;
use App\Queries\ProfileData;
use App\Queries\Work\FindWork;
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

    public function __construct(private ProfileData $profiles, private SearchTutors $search, private FindWork $work) {}

    public function show(Request $request, Branding $branding): Response
    {
        $section = array_search($request->route()?->getName(), self::PAGES, true);
        abort_if($section === false, 404);

        $release = $branding->publicRelease(app()->getLocale());
        $request->attributes->set('publishedBranding', $release['branding']);

        return $this->render($request, $section, $release['content']);
    }

    /** @param array{locale:string,revision:int,fields:array<string,string>,popular:list<string>} $content */
    public function preview(Request $request, array $content): Response
    {
        $request->attributes->set('previewFields', $content['fields']);
        $section = $request->query('page', 'home');
        abort_unless(is_string($section) && isset(self::PAGES[$section]), 404);

        return $this->render($request, $section, $content, true)->with([
            'locale' => $content['locale'],
            'messages' => Languages::messages($content['locale'], $request),
        ]);
    }

    /** @param array{locale:string,revision:int,fields:array<string,string>,popular:list<string>} $content */
    private function render(Request $request, string $section, array $content, bool $preview = false): Response
    {
        $props = ['section' => $section, 'site' => $content, 'preview' => $preview];
        if ($section === 'home') {
            $choices = $this->profiles->options();
            $props['subjects'] = $choices['subject'];
            $props['areas'] = [];
            if (in_array('areaNationwide', $choices['area'], true) && in_array('formatOnline', $choices['format'], true)) {
                $props['areas'][] = 'areaNationwide';
            }
            if (in_array('areaBahirDar', $choices['area'], true) && in_array('formatInPerson', $choices['format'], true)) {
                array_push($props['areas'], ...array_keys(ServiceAreas::POINTS));
            }
            // Featured tutors are the first three eligible public offers in
            // directory order (display name, then public ID) on each request.
            $props['work'] = $this->work->latest($request->user());
            $props['featured'] = $this->search->execute([], $request->user(), perPage: 3)['tutors'];
        }

        return Inertia::render($section === 'home' ? 'welcome' : 'information', $props);
    }
}
