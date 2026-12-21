<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Translation\ResolveTranslation;
use App\Models\TranslationSource;
use App\Policies\TranslationSourcePolicy;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiScope;
use App\Services\Translation\FixtureTranslations;
use App\Support\Localization\Languages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TranslationController
{
    public function demo(Request $request, TranslationSourcePolicy $policy): Response
    {
        $this->requireDemo($request);
        $fake = config('ai.fake') === true;
        $items = TranslationSource::query()->where('kind', $fake ? 'demo' : 'live_sample')->where('public', true)
            ->where('published', true)->whereIn('reference', $fake ? ['A', 'B', 'C', 'D'] : [FixtureTranslations::LIVE_REFERENCE])->orderBy('reference')
            ->get()->filter(fn (TranslationSource $item) => $policy->view($request->user(), $item))
            ->map(fn (TranslationSource $item) => $item->content())->values();

        return Inertia::render('translation-demo', ['items' => $items]);
    }

    public function resolve(Request $request, string $source, ResolveTranslation $resolve): JsonResponse
    {
        $this->requireDemo($request);
        abort_if(TranslationSource::query()->whereKey($source)->whereIn('kind', ['site', 'tutor', 'draft', 'work'])->exists(), 404);
        $scope = AiScope::usage($request->user(), AiScope::check($request));
        $post = $request->isMethod('POST');
        $input = $request->all();
        $target = Languages::valid($input['locale'] ?? null);
        $revision = $input['revision'] ?? null;
        $needsRevision = $post && config('ai.fake') !== true;
        abort_if(! $target || array_diff_key($input, ['locale' => true, 'retry' => true, 'revision' => true])
            || (($needsRevision || array_key_exists('revision', $input)) && ! is_string($revision))
            || (array_key_exists('retry', $input) && (! $post || $input['retry'] !== true)), 422);
        abort_if($target !== app()->getLocale(), 409);

        return response()->json($resolve->execute($source, $target, $request->user(), $scope, $post, $input['retry'] ?? false, revision: $revision))
            ->header('Cache-Control', 'private, no-store');
    }

    private function requireDemo(Request $request): void
    {
        abort_unless(app()->environment('local', 'testing') && config('ai.demo') === true && AiAccess::loopback($request), 404);
    }
}
