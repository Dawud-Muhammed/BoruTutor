<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Offers\AcceptProposal;
use App\Actions\Offers\AnswerInvitation;
use App\Actions\Offers\InviteTutor;
use App\Actions\Offers\ManageProposal;
use App\Actions\Offers\SubmitOffer;
use App\Models\MemberProfile;
use App\Models\TutoringRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class DemoOffers
{
    public function __construct(private SubmitOffer $submit, private ManageProposal $manage,
        private InviteTutor $invite, private AnswerInvitation $answer) {}

    public function direct(TutoringRequest $r, User $tutor): void
    {
        $invite = DB::table('tutor_invitations')->where('request_id', $r->id)->firstOrFail();
        $this->answer->execute($tutor, $r, 1, $invite->id, 'accept');
        $this->propose($r, $tutor, '400');
    }

    public function selected(TutoringRequest $r, User $customer, User $tutor): void
    {
        $proposal = $this->propose($r, $tutor, '550', 'session');
        app(AcceptProposal::class)->execute($customer, $r, 1, $proposal, 1);
    }

    /** @param array<string,User> $accounts */
    public function examples(int $index, TutoringRequest $r, array $accounts): void
    {
        if ($index === 0) {
            $hana = $accounts['hana'];
            $selam = $accounts['hybrid'];
            $this->ask($r, $hana, $selam);
            $id = $this->propose($r, $selam, '425');
            $this->propose($r, $hana, '380', 'hour', $id, 1);
            $this->propose($r, $selam, '400', 'hour', $id, 2);
            $this->manage->execute($hana, $r, 1, $id, 3, 'shortlist');
            $this->propose($r, $accounts['math-01'], '550', 'session');
            $this->ask($r, $hana, $accounts['math-01']);
            $this->ask($r, $hana, $accounts['math-02']);
            $declined = $this->ask($r, $hana, $accounts['math-03']);
            $this->answer->execute($accounts['math-03'], $r, 1, $declined, 'decline');
        }
        if ($index === 2) {
            foreach (['local-01', 'local-02'] as $key) {
                $this->propose($r, $accounts[$key], '500', local: true);
            }
        }
        if ($index === 6) {
            $this->ask($r, $accounts['sami'], $accounts['hybrid']);
            $this->propose($r, $accounts['math-06'], '450');
        }
        if ($index === 8) {
            $this->propose($r, $accounts['math-04'], '400');
        }
        if ($index === 12) {
            $id = $this->propose($r, $accounts['math-03'], '350');
            $this->manage->execute($accounts['math-03'], $r, 1, $id, 1, 'withdraw');
        }
    }

    private function ask(TutoringRequest $r, User $customer, User $tutor): int
    {
        return $this->invite->execute($customer, $r, 1, MemberProfile::findOrFail($tutor->id)->public_id, 'Please review the proposed schedule.');
    }

    private function propose(TutoringRequest $r, User $actor, string $amount, string $unit = 'hour', ?int $proposal = null, int $version = 0, bool $local = false): int
    {
        return $this->submit->execute($actor, $r, 1, $proposal, $version, [
            'amount' => $amount, 'unit' => $unit, 'minutes' => 90, 'sessions' => 1, 'frequency' => 1,
            'schedule' => $local ? 'Monday mornings' : 'Wednesday afternoons',
            'approach' => $local ? 'Model motion and compare examples.' : 'Work through a sample equation and check the solution.',
            'message' => $version === 1 ? 'Could we adjust the rate for the first lesson?' : 'We can review the topic together.',
            'clarification' => null, 'per_person' => false, 'format' => $local ? 'formatInPerson' : 'formatOnline',
            'support' => $local ? ['supportText'] : [],
        ]);
    }
}
