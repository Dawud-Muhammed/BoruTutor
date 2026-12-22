<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\ChangeSchedule;
use App\Actions\Bookings\ReserveBooking;
use App\Http\Requests\BookingRequest;
use App\Models\TutoringRequest;
use App\Policies\AgreementPolicy;
use App\Policies\BookingPolicy;
use App\Policies\ProposalPolicy;
use App\Queries\Bookings\BookingCalendar;
use App\Queries\Bookings\ReservationReview;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BookingController
{
    public function index(Request $request, ProposalPolicy $members): Response
    {
        $members->member($request->user());

        return Inertia::render('bookings/index');
    }

    public function listing(BookingRequest $request, BookingCalendar $calendar): JsonResponse
    {
        return response()->json($calendar->page($request->user(), $request->validated('from'), $request->validated('to'), $request->validated('page', 1), $request->validated('status'), $request->validated('format')));
    }

    public function show(Request $request, BookingPolicy $policy, string $publicId): Response
    {
        abort_unless($policy->visible($request->user())->where('b.public_id', $publicId)->exists(), 404);

        return Inertia::render('bookings/show', compact('publicId'));
    }

    public function read(BookingRequest $request, BookingCalendar $calendar, string $publicId): JsonResponse
    {
        return response()->json($calendar->details($request->user(), $publicId));
    }

    public function review(Request $request, AgreementPolicy $policy, string $publicId): Response
    {
        $record = $this->record($publicId);
        $policy->view($request->user(), $record);
        abort_unless($record->customer_id === $request->user()->id, 403);

        return Inertia::render('bookings/review', compact('publicId'));
    }

    public function preview(BookingRequest $request, ReservationReview $review, string $publicId): JsonResponse
    {
        return response()->json($review->read($request->user(), $this->record($publicId)));
    }

    public function reserve(BookingRequest $request, ReserveBooking $reserve, string $publicId): JsonResponse
    {
        $data = $request->validated();
        try {
            $ids = $reserve->execute($request->user(), $this->record($publicId), $data['revision'], $data['units'], $data['operationId'], $data['renewals'] ?? []);

            return response()->json(['bookings' => $ids]);
        } catch (DomainException $failure) {
            return $this->error($failure);
        }
    }

    public function store(BookingRequest $request, CancelBooking $cancel, ChangeSchedule $changes, string $publicId): JsonResponse
    {
        $data = $request->validated();
        try {
            if ($data['operation'] === 'cancel') {
                $cancel->execute($request->user(), $publicId, $data['version'], $data['reason'], $data['session'] ?? null);
            } else {
                $changes->execute($request->user(), $publicId, $data);
            }

            return response()->json(['saved' => true]);
        } catch (DomainException $failure) {
            return $this->error($failure);
        }
    }

    private function error(DomainException $failure): JsonResponse
    {
        return response()->json(['errors' => ['form' => str_starts_with($failure->getMessage(), 'bk') ? $failure->getMessage() : 'bkUnavailable']], 422);
    }

    private function record(string $publicId): TutoringRequest
    {
        return TutoringRequest::where('public_id', $publicId)->firstOrFail();
    }
}
