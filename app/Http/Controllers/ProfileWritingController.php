<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Assistant\SuggestProfileWriting;
use App\Exceptions\AiFailure;
use App\Http\Requests\Profiles\ProfileWritingRequest;
use App\Services\Ai\AiScope;
use Illuminate\Http\JsonResponse;

final class ProfileWritingController
{
    public function __invoke(ProfileWritingRequest $request, SuggestProfileWriting $suggest): JsonResponse
    {
        $scope = AiScope::check($request);
        try {
            $text = $suggest->execute($request->user(), $scope, $request->validated('requestId'),
                $request->validated('locale'), $request->validated('field'), $request->validated('selection'));

            return response()->json(['text' => $text])->header('Cache-Control', 'private, no-store');
        } catch (AiFailure $failure) {
            return response()->json(['reason' => $failure->reason], match ($failure->reason) {
                'expired', 'duplicate' => 409,
                'busy', 'limit', 'rate' => 429,
                'profile', 'private', 'restricted', 'invalid', 'unsafe' => 422,
                default => 503,
            })->header('Cache-Control', 'private, no-store');
        }
    }
}
