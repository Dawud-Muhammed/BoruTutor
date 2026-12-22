<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Agreements\AcceptAgreementRevision;
use App\Actions\Agreements\ProposeAgreement;
use App\Actions\Agreements\RespondToAgreement;
use App\Http\Requests\AgreementRequest;
use App\Models\TutoringRequest;
use App\Policies\AgreementPolicy;
use App\Policies\ProposalPolicy;
use App\Queries\Agreements\AgreementDesk;
use App\Queries\Agreements\AgreementList;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AgreementController
{
    public function index(Request $request, ProposalPolicy $members): Response
    {
        $members->member($request->user());

        return Inertia::render('agreements/index');
    }

    public function listing(Request $request, AgreementList $list): JsonResponse
    {
        $filters = $request->validate(['page' => 'integer:strict|between:1,10000']);

        return response()->json($list->page($request->user(), $filters['page'] ?? 1));
    }

    public function show(Request $request, AgreementPolicy $policy, string $publicId): Response
    {
        $policy->view($request->user(), $this->record($publicId));

        return Inertia::render('agreements/show', ['publicId' => $publicId]);
    }

    public function read(Request $request, AgreementDesk $desk, string $publicId): JsonResponse
    {
        return response()->json($desk->read($request->user(), $this->record($publicId)));
    }

    public function preview(AgreementRequest $request, string $publicId): JsonResponse
    {
        return $this->propose($request, $publicId);
    }

    public function store(AgreementRequest $request, string $publicId): JsonResponse
    {
        if (in_array($request->validated('operation'), ['draft', 'submit'], true)) {
            return $this->propose($request, $publicId);
        }
        app(RespondToAgreement::class)->execute($request->user(), $this->record($publicId), $request->validated());

        return response()->json(['saved' => true]);
    }

    public function accept(AgreementRequest $request, AcceptAgreementRevision $action, string $publicId): JsonResponse
    {
        $action->execute($request->user(), $this->record($publicId), $request->validated('revision'));

        return response()->json(['saved' => true]);
    }

    private function propose(AgreementRequest $request, string $publicId): JsonResponse
    {
        try {
            return response()->json(app(ProposeAgreement::class)->execute($request->user(), $this->record($publicId), $request->validated()));
        } catch (DomainException $failure) {
            $key = $failure->getMessage();
            $field = match ($key) {
                'comCoverage','comAllocation' => $request->has('pattern') ? 'pattern' : 'lessons',
                'agNoDates','agPickDays','agCheckTime','agChooseSplit' => 'pattern',
                'comAmount' => 'amount',
                default => 'form',
            };

            return response()->json(['errors' => [$field => $field === 'form' ? 'vField' : $key]], 422);
        }
    }

    private function record(string $publicId): TutoringRequest
    {
        return TutoringRequest::where('public_id', $publicId)->firstOrFail();
    }
}
