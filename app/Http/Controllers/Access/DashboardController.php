<?php

declare(strict_types=1);

namespace App\Http\Controllers\Access;

use App\Enums\AccountCategory;
use App\Queries\Access\AuditHistory;
use App\Queries\Access\StaffDirectory;
use App\Queries\Access\StaffReviews;
use App\Queries\Agreements\AgreementSummary;
use App\Queries\Bookings\BookingCalendar;
use App\Queries\ParticipationSummary;
use App\Queries\Requests\RequestSummary;
use App\Queries\VerificationQueue;
use App\Services\Access\MemberActivities;
use App\Services\Ai\AiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    public function show(Request $request, StaffDirectory $staff, StaffReviews $reviews, AuditHistory $history, VerificationQueue $verification, ParticipationSummary $participation, RequestSummary $requests): Response
    {
        $actor = $request->user();

        return match ($actor->category) {
            AccountCategory::Member => Inertia::render('dashboard', ['bookings' => app(BookingCalendar::class)->summary($actor), 'agreements' => app(AgreementSummary::class)->for($actor), 'requests' => $requests->for($actor), 'participation' => $participation->for($actor), 'profileSummary' => $verification->summary($actor), 'security' => [
                'twoFactor' => $actor->hasEnabledTwoFactorAuthentication(),
                'passkeys' => $actor->passkeys()->count(), 'google' => $actor->google_id_hash !== null,
            ]]),
            AccountCategory::Staff => Inertia::render('staff/dashboard', $reviews->listing($actor) + ['profilePending' => $verification->pending($actor)]),
            AccountCategory::Owner => Inertia::render('owner/dashboard', ['counts' => $staff->counts($actor), 'events' => $history->latest($actor)]),
        };
    }

    public function version(Request $request): JsonResponse
    {
        return response()->json(['version' => AiScope::owner($request)]);
    }

    public function activity(Request $request, MemberActivities $activities): RedirectResponse
    {
        abort_unless(is_string($request->input('activity')) && ! $request->except('activity', '_token'), 422);
        $activities->select($request->user(), $request->input('activity'));

        return to_route('dashboard');
    }
}
