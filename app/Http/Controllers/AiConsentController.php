<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\AiAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AiConsentController
{
    public function __invoke(Request $request, AiAccess $access): RedirectResponse
    {
        abort_unless($access->canActivate($request), 404);
        $activate = $request->input('adultDeveloper');
        abort_unless(is_bool($activate) && count($request->all()) === 1, 422);
        $access->changeConsent($request, $activate);

        return back();
    }
}
