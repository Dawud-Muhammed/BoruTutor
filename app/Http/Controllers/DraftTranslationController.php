<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Translation\PrepareDraftTranslations;
use App\Http\Requests\Content\DraftTranslationRequest;
use App\Queries\DraftSuggestions;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiScope;
use Illuminate\Http\JsonResponse;

final class DraftTranslationController
{
    public function __invoke(DraftTranslationRequest $request, AiAccess $access, PrepareDraftTranslations $prepare, DraftSuggestions $suggestions): JsonResponse
    {
        abort_unless($access->siteTranslation($request), 404);
        $prepare->execute($request->user(), AiScope::check($request), $request->validated('sourceVersion'),
            $request->validated('targets'), $request->validated('fields'), $request->validated('terms', []),
            $request->boolean('retry'), $request->session()->get('auth.password_confirmed_at', 0) + 900);

        return response()->json(['suggestions' => $suggestions->forOwner($request->user())])->header('Cache-Control', 'private, no-store');
    }
}
