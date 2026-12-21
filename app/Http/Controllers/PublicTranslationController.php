<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Translation\TranslatePublicPassage;
use App\Http\Requests\PublicTranslationRequest;
use App\Services\Ai\AiScope;
use Illuminate\Http\JsonResponse;

final class PublicTranslationController
{
    public function __invoke(PublicTranslationRequest $request, string $publicId, TranslatePublicPassage $translate): JsonResponse
    {
        $scope = AiScope::usage($request->user(), AiScope::check($request));
        $result = $translate->execute($request->user(), $scope, $request->routeIs('work.translation') ? 'work' : 'tutor', $publicId, $request->integer('version'),
            $request->validated('field'), $request->validated('locale'), $request->isMethod('POST'), $request->boolean('retry'));

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
