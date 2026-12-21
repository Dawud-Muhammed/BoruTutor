<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Discovery\CompareTutors;
use App\Actions\Discovery\SearchTutors;
use App\Data\ServiceAreas;
use App\Http\Requests\CompareTutorsRequest;
use App\Http\Requests\TutorSearchRequest;
use App\Queries\Branding;
use App\Queries\ProfileData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DiscoveryController
{
    public function index(TutorSearchRequest $request, SearchTutors $search, ProfileData $data, Branding $branding): Response|RedirectResponse
    {
        // Never reflect a manually constructed private URL in an Inertia snapshot.
        if ($request->hasAny(['lat', 'lng', 'support', 'latitude', 'longitude'])) {
            return to_route('discovery.index');
        }
        $release = $branding->publicRelease(app()->getLocale());
        $request->attributes->set('publishedBranding', $release['branding']);
        $filters = $request->filters();
        $result = $search->execute($filters, $request->user(), $request->error() === null ? null : []);
        if (isset($filters['page'])) {
            $filters['page'] = $result['page'];
        }

        return Inertia::render('discovery/index', [
            'site' => $release['content'], 'section' => 'tutors',
            'choices' => $data->options(), 'places' => array_keys(ServiceAreas::POINTS),
            'results' => $result, 'filters' => $filters, 'error' => $request->error(),
        ]);
    }

    public function search(TutorSearchRequest $request, SearchTutors $search): JsonResponse
    {
        return response()->json($search->execute($request->filters(), $request->user()));
    }

    public function compare(CompareTutorsRequest $request, CompareTutors $compare): JsonResponse
    {
        return response()->json(['tutors' => $compare->execute($request->validated('ids'), $request->user(), $request->safe()->except('ids'))]);
    }

    public function signIn(Request $request, string $publicId): RedirectResponse
    {
        $target = route('tutors.show', $publicId, false);
        if ($request->user()) {
            return redirect($target);
        }
        $request->session()->put('url.intended', $target);

        return to_route('login');
    }
}
