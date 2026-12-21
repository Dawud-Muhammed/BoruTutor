<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\WorkSearchRequest;
use App\Models\TutoringRequest;
use App\Queries\Branding;
use App\Queries\Work\FindWork;
use App\Services\Offers\TutorMatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class WorkController
{
    public function __construct(private Branding $branding, private FindWork $work) {}

    public function index(WorkSearchRequest $request): Response
    {
        $filters = $request->validated();
        $results = $this->work->search($filters, $request->user());

        return Inertia::render('work/index', $this->site($request) + [
            'results' => $results, 'filters' => (object) $filters,
            'choices' => $request->choices, 'places' => $request->places,
            'issue' => $request->session()->pull('workIssue'),
        ]);
    }

    public function show(Request $request, string $publicId, TutorMatch $match): Response
    {
        $viewer = $request->user();
        $item = $this->work->detail($publicId, $viewer);
        abort_if($item === null, 404);
        $canApply = $viewer && ! $viewer->isPrivileged() && ! $item['creator'] && ! $item['customer']
            && $match->can(TutoringRequest::where('public_id', $publicId)->firstOrFail(), $viewer);

        return Inertia::render('work/show', $this->site($request) + ['item' => $item, 'canApply' => $canApply]);
    }

    public function signIn(Request $request, string $publicId): RedirectResponse
    {
        $target = route('work.show', $publicId, false);
        if ($request->user()) {
            return redirect($target);
        }
        $request->session()->put('url.intended', $target);

        return to_route('login');
    }

    /** @return array<string,mixed> */
    private function site(Request $request): array
    {
        $release = $this->branding->publicRelease(app()->getLocale());
        $request->attributes->set('publishedBranding', $release['branding']);

        return ['site' => $release['content'], 'section' => 'find-work', 'preview' => false];
    }
}
