<?php

declare(strict_types=1);

namespace App\Actions\Agreements;

use App\Data\AgreementState;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Agreements\AgreementBook;
use App\Services\Agreements\AgreementEvents;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class RespondToAgreement
{
    public function __construct(private AgreementBook $book, private AgreementEvents $events) {}

    /** @param array<string,mixed> $input */
    public function execute(User $actor, TutoringRequest $request, array $input): void
    {
        $this->book->open($actor, $request, $input['revision'], function (AgreementState $state) use ($actor, $input) {
            $r = $state->request;
            $operation = $input['operation'];
            if (in_array($operation, ['share', 'revoke'], true)) {
                $this->consent($state, $input);
                $event = $operation === 'share' ? 'shared' : 'revoked';
            } else {
                abort_unless(in_array($operation, ['decline', 'changes'], true), 422);
                $this->book->assertPending($state);
                $event = $operation === 'decline' ? 'declined' : 'changes';
                DB::table('agreement_responses')->insert(['request_id' => $r->id, 'revision' => $input['revision'],
                    'side' => $state->side, 'decision' => $event]);
            }
            $this->events->record($r, $actor, $event, [$state->other()], $input['revision']);
        });
    }

    /** @param array<string,mixed> $input */
    private function consent(AgreementState $state, array $input): void
    {
        abort_unless($state->side === 'customer', 403);
        abort_unless($input['consent'] === $state->consentVersion, 409);
        if ($input['operation'] === 'revoke') {
            abort_unless($state->consent !== null, 409);
            DB::table('agreement_withdrawals')->insert(['consent_id' => $state->consent->id]);

            return;
        }

        abort_if($state->consent !== null, 409);
        abort_unless(($input['confirmed'] ?? false) === true, 422);
        DB::table('agreement_consents')->insert([
            'request_id' => $state->request->id, 'customer_id' => $state->request->customer_id, 'tutor_id' => $state->offer->tutor_id,
            'arrangements' => Crypt::encryptString(json_encode($input['arrangements'], JSON_THROW_ON_ERROR)),
        ]);
    }
}
