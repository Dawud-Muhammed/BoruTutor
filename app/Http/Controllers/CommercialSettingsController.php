<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Tutoring\PublishAgreementConditions;
use App\Actions\Tutoring\RegisterTutorPayoutDestination;
use App\Http\Requests\CommercialSettingsRequest;
use App\Queries\Agreements\CommercialHistory;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class CommercialSettingsController
{
    public function conditions(CommercialSettingsRequest $request, CommercialHistory $history): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('owner/conditions', $history->conditions($request->user()));
    }

    public function publish(CommercialSettingsRequest $request, PublishAgreementConditions $action): RedirectResponse
    {
        $action->execute($request->user(), $request->integer('version'), $request->validated('terms'));

        return to_route('owner.conditions')->with('workspace_notice', 'eventConditionsPublished');
    }

    public function payout(CommercialSettingsRequest $request, CommercialHistory $history): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('tutor/payout', $history->destinations($request->user()));
    }

    public function register(CommercialSettingsRequest $request, RegisterTutorPayoutDestination $action): RedirectResponse
    {
        $phone = $request->validated('operation') === 'register' ? $request->validated('phone') : null;
        $action->execute($request->user(), $request->integer('version'), $phone);

        return to_route('tutor.payout')->with('workspace_notice', 'vSaved');
    }
}
