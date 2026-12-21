<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Discovery\SetServiceArea;
use App\Http\Requests\ServiceAreaRequest;
use Illuminate\Http\RedirectResponse;

final class ServiceAreaController
{
    public function __invoke(ServiceAreaRequest $request, SetServiceArea $change): RedirectResponse
    {
        $change->execute($request->user(), $request->integer('version'), $request->validated('place'), $request->integer('radius'));

        return to_route('profile.tutor')->with('workspace_notice', 'vSaved');
    }
}
