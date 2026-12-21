<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Offers\AcceptProposal;
use App\Actions\Offers\AnswerInvitation;
use App\Actions\Offers\InviteTutor;
use App\Actions\Offers\ManageProposal;
use App\Actions\Offers\SubmitOffer;
use App\Http\Requests\OfferRequest;
use App\Models\TutoringRequest;
use App\Policies\ProposalPolicy;
use App\Queries\Offers\ProposalDesk;
use App\Queries\Requests\RequestAuthority;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OfferController
{
    public function index(Request $request, ProposalPolicy $policy, RequestAuthority $authority, string $publicId, ?string $publicIdTutor = null): Response
    {
        $record = $this->record($publicId);
        abort_unless($policy->view($request->user(), $record), 404);
        abort_if($publicIdTutor && (! $policy->customer($request->user(), $record) || $record->target_id || $record->status !== 'open'), 404);
        $authority->assertCurrent($record, false);

        return Inertia::render('offers/index', ['publicId' => $publicId, 'initialTutor' => $publicIdTutor]);
    }

    public function read(Request $request, ProposalDesk $desk, string $publicId): JsonResponse
    {
        $filters = $request->validate([
            'page' => 'integer:strict|between:1,10000', 'invitations' => 'integer:strict|between:1,10000',
            'sort' => 'string|in:newest,oldest', 'shortlist' => 'boolean:strict',
            'search' => 'string|max:80', 'tutor' => 'uuid', 'compare' => 'array|list|between:1,3',
            'compare.*' => 'integer:strict|min:1|distinct:strict',
        ]);

        return response()->json($desk->read($request->user(), $this->record($publicId), $filters));
    }

    public function preview(OfferRequest $request, SubmitOffer $submit, string $publicId): JsonResponse
    {
        $data = $request->validated();
        abort_unless($data['operation'] === 'offer', 404);
        $total = $submit->execute($request->user(), $this->record($publicId), $data['revision'], $data['proposal'], $data['version'], $data, preview: true);

        return response()->json(['total' => $total]);
    }

    public function store(OfferRequest $request, string $publicId): JsonResponse
    {
        $r = $this->record($publicId);
        $actor = $request->user();
        $data = $request->validated();
        $revision = $data['revision'];
        $operation = $data['operation'];
        match ($operation) {
            'invite' => app(InviteTutor::class)->execute($actor, $r, $revision, $data['tutor'], $data['note'] ?? null),
            'accept','declineInvite','cancel' => app(AnswerInvitation::class)->execute($actor, $r, $revision, $data['invitation'], $operation === 'declineInvite' ? 'decline' : $operation),
            'offer' => app(SubmitOffer::class)->execute($actor, $r, $revision, $data['proposal'], $data['version'], $data),
            'hire' => app(AcceptProposal::class)->execute($actor, $r, $revision, $data['proposal'], $data['version']),
            default => app(ManageProposal::class)->execute($actor, $r, $revision, $data['proposal'], $data['version'], $operation),
        };

        return response()->json(['saved' => true]);
    }

    private function record(string $publicId): TutoringRequest
    {
        return TutoringRequest::where('public_id', $publicId)->firstOrFail();
    }
}
