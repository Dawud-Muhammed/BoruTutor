<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Preferences\UpdateDisplayPreferences;
use App\Http\Requests\Preferences\DisplayPreferenceRequest;
use Illuminate\Http\JsonResponse;

final class DisplayPreferenceController
{
    public function __invoke(DisplayPreferenceRequest $request, UpdateDisplayPreferences $update): JsonResponse
    {
        return response()->json([
            'preferences' => $update->execute($request->user(), $request->validated('preferences')),
        ]);
    }
}
