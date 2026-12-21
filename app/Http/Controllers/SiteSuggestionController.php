<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Translation\SuggestSiteTranslation;
use App\Http\Requests\Content\SuggestionRequest;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiScope;
use Illuminate\Http\JsonResponse;

final class SiteSuggestionController
{
    public function __invoke(SuggestionRequest $request, AiAccess $access, SuggestSiteTranslation $suggest): JsonResponse
    {
        abort_unless($access->siteTranslation($request), 404);
        $scope = AiScope::usage($request->user(), AiScope::check($request));
        $result = $suggest->execute($request->user(), $scope, $request->validated('field'),
            $request->validated('locale'), $request->validated('edition'), $request->boolean('retry'));

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
