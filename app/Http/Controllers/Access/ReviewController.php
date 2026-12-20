<?php

declare(strict_types=1);

namespace App\Http\Controllers\Access;

use App\Actions\Access\QueueReview;
use App\Http\Requests\Access\AccessRequest;
use App\Queries\Access\StaffReviews;
use App\Services\Access\Authority;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ReviewController
{
    public function index(AccessRequest $request, StaffReviews $reviews, Authority $authority): Response
    {
        abort_unless($authority->canReview($request->user()), 403);
        $q = (string) $request->input('q');
        $queue = (string) $request->input('queue');

        return Inertia::render('staff/reviews', ['filters' => compact('q', 'queue')] + $reviews->listing($request->user(), $q, $queue));
    }

    public function show(AccessRequest $request, int $record, StaffReviews $reviews): Response
    {
        return Inertia::render('staff/record', ['record' => $reviews->detail($request->user(), $record)]);
    }

    public function check(AccessRequest $request, int $record, QueueReview $check): RedirectResponse
    {
        $check->execute($request->user(), $record);

        return to_route('staff.record', $record)->with('workspace_notice', 'eventReviewQueued');
    }
}
