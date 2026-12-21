<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Observation\CancelObservation;
use App\Actions\Observation\RecordObserverConsent;
use App\Actions\Observation\RequestObservation;
use App\Actions\Observation\WithdrawObserverConsent;
use App\Http\Requests\Observation\ObservationForm;
use App\Queries\ObservationInbox;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ObservationController extends Controller
{
    public function index(ObservationForm $form, ObservationInbox $inbox): Response
    {
        Inertia::encryptHistory();
        Inertia::clearHistory();

        return Inertia::render('observation/index', ['observations' => $inbox->for($form->user())]);
    }

    public function request(ObservationForm $form, int $revision, RequestObservation $action): RedirectResponse
    {
        $action->execute($form->user(), $revision);

        return to_route('observation.index')->with('workspace_notice', 'observationSaved');
    }

    public function respond(ObservationForm $form, int $requestId, RecordObserverConsent $record,
        WithdrawObserverConsent $withdraw, CancelObservation $cancel): RedirectResponse
    {
        $actor = $form->user();
        $operation = $form->validated('operation');
        match ($operation) {
            'cancel' => $cancel->execute($actor, $requestId),
            'withdraw' => $withdraw->execute($actor, $requestId),
            default => $record->execute($actor, $requestId, $operation),
        };

        return to_route('observation.index')->with('workspace_notice', 'observationSaved');
    }
}
