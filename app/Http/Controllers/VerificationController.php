<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Verification\ReviewSubmission;
use App\Http\Requests\VerificationRequest;
use App\Queries\VerificationQueue;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class VerificationController
{
    public function index(VerificationRequest $request, VerificationQueue $queue): Response
    {
        return Inertia::render('staff/verifications', $queue->listing($request->user(), $request->validated()));
    }

    public function show(VerificationRequest $request, int $submission, VerificationQueue $queue): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('staff/verification', $queue->detail($request->user(), $submission));
    }

    public function decide(VerificationRequest $request, int $submission, ReviewSubmission $review): RedirectResponse
    {
        $review->execute($request->user(), $submission, $request->integer('revision'), $request->validated('decision'),
            $request->validated('feedback'), $request->validated('notes'));

        return to_route('verifications.show', $submission)->with('workspace_notice', 'vSaved');
    }
}
