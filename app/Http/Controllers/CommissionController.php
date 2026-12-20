<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Tutoring\PublishTutoringCommission;
use App\Http\Requests\CommissionRequest;
use App\Queries\TutoringPolicies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final readonly class CommissionController
{
    public function show(CommissionRequest $request, TutoringPolicies $policies): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('owner/commission', $policies->listing($request->user()));
    }

    public function preview(CommissionRequest $request, PublishTutoringCommission $action): JsonResponse
    {
        return response()->json($action->preview(
            $request->user(), $request->session()->getId(), $request->integer('version'), $request->amount(),
            $request->validated('policy') === 'new' ? null : $request->integer('policy'),
            $request->rate(), $request->validated('rounding'),
        ));
    }

    public function publish(CommissionRequest $request, PublishTutoringCommission $action): RedirectResponse
    {
        $action->publish($request->user(), $request->session()->getId(), $request->validated('review'), $request->validated('reason'));

        return to_route('owner.commission')->with('workspace_notice', 'eventCommissionPublished');
    }
}
