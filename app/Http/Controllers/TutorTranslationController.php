<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Translation\TranslateTutorProfile;
use App\Http\Requests\Profiles\TutorTranslationRequest;
use App\Services\Ai\AiScope;
use Illuminate\Http\JsonResponse;

final class TutorTranslationController
{
    public function __invoke(TutorTranslationRequest $request, string $publicId, TranslateTutorProfile $translate): JsonResponse
    {
        $scope = AiScope::usage($request->user(), AiScope::check($request));
        $result = $translate->execute($request->user(), $scope, $publicId, $request->integer('version'),
            $request->validated('field'), $request->validated('locale'), $request->isMethod('POST'), $request->boolean('retry'));

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
