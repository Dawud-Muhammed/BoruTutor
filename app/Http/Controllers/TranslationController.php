<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Translation\ResolveTranslation;
use App\Models\TranslationSource;
use App\Policies\TranslationSourcePolicy;
use App\Services\Ai\AiScope;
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
        $items = TranslationSource::query()->where('kind', 'demo')->where('public', true)
            ->where('published', true)->whereIn('reference', ['A', 'B', 'C', 'D'])->orderBy('reference')
            ->get()->filter(fn (TranslationSource $item) => $policy->view($request->user(), $item))
            ->map(fn (TranslationSource $item) => $item->content())->values();

        return Inertia::render('translation-demo', ['items' => $items]);
    }

    public function resolve(Request $request, string $source, ResolveTranslation $resolve): JsonResponse
    {
        $this->requireDemo($request);
        $scope = AiScope::usage($request->user(), AiScope::check($request));
        $post = $request->isMethod('POST');
        $input = $request->all();
        $target = Languages::valid($input['locale'] ?? null);
        abort_if(! $target || array_diff_key($input, ['locale' => true, 'retry' => true])
            || (array_key_exists('retry', $input) && (! $post || $input['retry'] !== true)), 422);
        abort_if($target !== app()->getLocale(), 409);

        return response()->json($resolve->execute($source, $target, $request->user(), $scope, $post, $input['retry'] ?? false));
    }

    private function requireDemo(Request $request): void
    {
        abort_unless(app()->environment('local', 'testing') && config('ai.demo') === true
            && in_array($request->ip(), ['127.0.0.1', '::1'], true), 404);
    }
}
