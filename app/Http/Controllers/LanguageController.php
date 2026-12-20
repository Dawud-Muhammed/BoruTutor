<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Preferences\UpdateLanguagePreference;
use App\Http\Requests\Preferences\LanguageRequest;
use App\Support\Localization\Languages;
use Illuminate\Http\JsonResponse;

final class LanguageController
{
    public function __invoke(LanguageRequest $request, UpdateLanguagePreference $update): JsonResponse
    {
        // A tab can outlive its account. Never replay that tab's choice for another member.
        $scope = $request->header('X-Language-Scope');
        abort_if($scope !== null && $scope !== (string) ($request->user()?->getAuthIdentifier() ?? 'guest'), 409);
        $locale = $update->execute($request->user(), $request->validated('locale'));

        return response()->json(['locale' => $locale, 'messages' => Languages::messages($locale)]);
    }
}
