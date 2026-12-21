<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Actions\Family\SaveFamilyRoster;
use App\Http\Requests\Family\FamilyRequest;
use App\Queries\Family\FamilyWorkspace;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class FamilyController extends Controller
{
    public function index(FamilyRequest $request, FamilyWorkspace $workspace): Response
    {
        Inertia::encryptHistory();
        Inertia::clearHistory();

        return Inertia::render('family/index', $workspace->for($request->user(), $request->validated()));
    }

    public function requestLink(FamilyRequest $request, RequestGuardianLink $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated('mobile'));

        return to_route('family.index')->with('workspace_notice', 'familySent');
    }

    public function change(FamilyRequest $request, int $link, ChangeGuardianLink $action): RedirectResponse
    {
        $action->execute($request->user(), $link, $request->validated('operation'));

        return to_route('family.index')->with('workspace_notice', 'familyChanged');
    }

    public function save(FamilyRequest $request, SaveFamilyRoster $action): RedirectResponse
    {
        $roster = $action->execute($request->user(), $request->validated());

        return to_route('family.index', ['roster' => $roster->id])->with('workspace_notice', 'familySaved');
    }
}
