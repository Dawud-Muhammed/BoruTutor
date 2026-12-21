<?php

declare(strict_types=1);

namespace Tests\Feature\Agreements;

use App\Actions\Agreements\AcceptAgreementRevision;
use App\Actions\Agreements\ProposeAgreement;
use App\Actions\Offers\AcceptProposal;
use App\Actions\Tutoring\PublishAgreementConditions;
use App\Actions\Tutoring\PublishTutoringCommission;
use App\Actions\Tutoring\RegisterTutorPayoutDestination;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Agreements\AgreementDesk;
use Tests\Support\OfferFixtures;

trait Agreements
{
    use OfferFixtures;

    private User $customer;

    private User $tutor;

    private User $owner;

    private function parties(bool $configure = true): void
    {
        $this->customer = $this->participant('Hana');
        $this->tutor = $this->participant('Selam', 'tutor');
        $this->owner = User::where('category', 'owner')->sole();
        if ($configure) {
            $this->commission();
            $this->conditions();
            $this->destination();
        }
    }

    private function commission(int $version = 0): void
    {
        $action = app(PublishTutoringCommission::class);
        $review = $action->preview($this->owner, 'fixture', $version, 80000, null, $version ? 700 : 500, 'half_up')['review'];
        $action->publish($this->owner, 'fixture', $review, 'other');
    }

    private function destination(int $version = 0, ?string $phone = '0700000021'): void
    {
        app(RegisterTutorPayoutDestination::class)->execute($this->tutor, $version, $phone);
    }

    private function conditions(int $version = 0): void
    {
        app(PublishAgreementConditions::class)->execute($this->owner, $version, 'Fictional terms for testing. Review cancellation requests together. Version '.($version + 1));
    }

    private function hired(?TutoringRequest $request = null): TutoringRequest
    {
        $r = $request ?? $this->opportunity($this->customer);
        $id = $this->apply($this->tutor, $r);
        app(AcceptProposal::class)->execute($this->customer, $r, $r->revision, $id, 1);

        return $r->refresh();
    }

    /** @return array<string,mixed> */
    private function terms(): array
    {
        $day = now('Africa/Addis_Ababa')->addWeeks(3);

        return ['currency' => 'ETB', 'unit' => 'week', 'amount' => '800.00', 'per_person' => false, 'grouping' => 'together',
            'frequency' => 2, 'start' => $day->toDateString(), 'end' => $day->copy()->addDays(6)->toDateString(),
            'lessons' => [
                ['date' => $day->toDateString(), 'time' => '14:00', 'minutes' => 90, 'allocation' => '300.00'],
                ['date' => $day->copy()->addDays(2)->toDateString(), 'time' => '14:00', 'minutes' => 90, 'allocation' => '500.00'],
            ]];
    }

    /** @return array<string,mixed> */
    private function submission(int $revision = 0): array
    {
        return $this->terms() + ['operation' => 'submit', 'revision' => $revision, 'active' => 0, 'consent' => 0, 'conditions' => 1, 'policy' => 1, 'destination' => 1];
    }

    /** @param array<string,mixed> $input */
    private function submit(TutoringRequest $r, array $input = [], ?User $author = null): void
    {
        app(ProposeAgreement::class)->execute($author ?? $this->customer, $r, $input + $this->submission());
    }

    private function sign(User $actor, TutoringRequest $r, int $revision = 1): void
    {
        app(AcceptAgreementRevision::class)->execute($actor, $r, $revision);
    }

    /** @return array<string,mixed> */
    private function desk(TutoringRequest $r, ?User $actor = null): array
    {
        return app(AgreementDesk::class)->read($actor ?? $this->customer, $r);
    }

    private function acting(User $actor): static
    {
        return $this->asParticipant($actor)->withHeader('X-Profile-Scope', (string) $actor->id);
    }

    /** @return array<string,mixed> */
    private function confirmation(int $revision = 1): array
    {
        return ['operation' => 'accept', 'confirmed' => true, 'revision' => $revision];
    }
}
