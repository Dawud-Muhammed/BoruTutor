<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Agreements\AcceptAgreementRevision;
use App\Actions\Agreements\ProposeAgreement;
use App\Actions\Agreements\RespondToAgreement;
use App\Actions\Tutoring\PublishAgreementConditions;
use App\Actions\Tutoring\PublishTutoringCommission;
use App\Actions\Tutoring\RegisterTutorPayoutDestination;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Access\AccessAudit;
use DomainException;
use Illuminate\Support\Facades\DB;

final readonly class DemoAgreements
{
    private const CASES = [
        'Private preparation' => 'draft', 'First signature' => 'customer', 'Tutor response' => 'tutor',
        'Agreed total' => 'accepted', 'New terms' => 'counter', 'Declined terms' => 'decline', 'Another schedule' => 'changes',
        'Replacement example' => 'replacement', 'Volunteer lesson' => 'free', 'Review support' => 'withdrawn',
        'Hourly algebra' => 'prepare', 'B-17' => 'awaiting', 'Revision practice' => 'awaiting', 'Family practice' => 'prepare',
        'Group physics' => 'awaiting', 'Support practice' => 'prepare', 'Concurrent review' => 'awaiting', 'Retry practice' => 'awaiting',
        'New policy' => 'prepare', 'Wallet change' => 'awaiting', 'Monthly mathematics' => 'prepare',
    ];

    /** @param array<string,User> $users */
    public function create(array $users, bool $preview): string
    {
        DemoEnvironment::credentialsPath();
        if (! DB::transactionLevel()) {
            throw new DomainException('Use the isolated demonstration launcher.');
        }
        if (DB::table('access_events')->where('action', 'demo.agreements')->exists()) {
            return 'Kept fictional agreements, acceptances and settings.';
        }
        if ($preview) {
            return 'Would add fictional agreements with a test-only 5% rate, cancellation example and tutor destination.';
        }
        $owner = $users['owner'];
        $tutor = $users['hybrid'];
        if (DB::table('tutoring_commission_policies')->exists() || DB::table('agreement_conditions')->exists()
            || DB::table('tutor_payout_destinations')->where('tutor_id', $tutor->id)->exists()) {
            throw new DomainException('This example needs unconfigured test settings. Existing terms have been preserved.');
        }
        DemoBookingPlans::agreementHours($tutor);
        $policy = app(PublishTutoringCommission::class);
        $previewed = $policy->preview($owner, 'fictional', 0, 80000, null, 500, 'half_up');
        $policy->publish($owner, 'fictional', $previewed['review'], 'other');
        app(PublishAgreementConditions::class)->execute($owner, 0, 'Fictional example only. Either party can request cancellation before a lesson. Both review any change. No fee or refund is automatic.');
        app(RegisterTutorPayoutDestination::class)->execute($tutor, 0, '07'.str_repeat('0', 6).'17');
        foreach (self::CASES as $title => $state) {
            $unit = match ($title) {
                'Hourly algebra','Group physics','Support practice' => 'hour',
                'Family practice','Volunteer lesson' => 'session',
                'Monthly mathematics' => 'month',
                default => 'week',
            };
            $request = app(DemoAgreementHires::class)->create($users, $title, $unit);
            if ($state === 'free') {
                app(AccessAudit::class)->record($owner, 'demo.voluntary', 'marketplace', $request->id);
            }
            if ($state !== 'prepare') {
                $this->example($request, User::findOrFail($request->customer_id), $tutor, $unit, $state);
            }
        }
        app(AccessAudit::class)->record($owner, 'demo.agreements', 'marketplace');

        return 'Added fictional agreements. No payment or reservation was made.';
    }

    private function example(TutoringRequest $request, User $customer, User $tutor, string $unit, string $state): void
    {
        $week = $unit === 'week';
        $free = $state === 'free';
        $start = now('Africa/Addis_Ababa')->addWeeks(4)->startOfWeek();
        $lessons = [['date' => $start->toDateString(), 'time' => '16:00', 'minutes' => 90, 'allocation' => $week ? '300.00' : null]];
        if ($week) {
            $lessons[] = ['date' => $start->addDays(2)->toDateString(), 'time' => '16:00', 'minutes' => 90, 'allocation' => '500.00'];
        }
        $respond = app(RespondToAgreement::class);
        $consent = 0;
        if ($state === 'withdrawn') {
            $respond->execute($customer, $request, ['operation' => 'share', 'revision' => 0, 'arrangements' => ['written'], 'confirmed' => true, 'consent' => 0]);
            $consent = DB::table('agreement_consents')->where('request_id', $request->id)->sole()->id;
        }
        $input = ['operation' => $state === 'draft' ? 'draft' : 'submit', 'active' => 0, 'revision' => 0, 'consent' => $consent,
            'currency' => 'ETB', 'unit' => $unit, 'amount' => $free ? '0.00' : ($week ? '800.00' : '400.00'),
            'grouping' => 'together', 'per_person' => false, 'lessons' => $lessons, 'start' => $start->toDateString(),
            'end' => $week ? $start->addDays(6)->toDateString() : $start->toDateString(), 'frequency' => count($lessons)];
        if ($state !== 'draft') {
            $input += ['policy' => $free ? 0 : 1, 'destination' => $free ? 0 : 1, 'conditions' => 1];
        }
        $propose = app(ProposeAgreement::class);
        $accept = app(AcceptAgreementRevision::class);
        $propose->execute($customer, $request, $input);
        if (in_array($state, ['decline', 'changes'], true)) {
            $respond->execute($tutor, $request, ['operation' => $state, 'revision' => 1]);
        } elseif ($state === 'withdrawn') {
            $respond->execute($customer, $request, ['operation' => 'revoke', 'revision' => 1, 'consent' => $consent]);
        }
        $both = in_array($state, ['accepted', 'replacement', 'free'], true);
        if ($both || in_array($state, ['customer', 'counter'], true)) {
            $accept->execute($customer, $request, 1);
        }
        if ($both || $state === 'tutor') {
            $accept->execute($tutor, $request, 1);
        }
        if (in_array($state, ['counter', 'replacement'], true)) {
            $input['revision'] = 1;
            $input['active'] = $both ? 1 : 0;
            $input['amount'] = '900.00';
            $input['lessons'][1]['allocation'] = '600.00';
            $propose->execute($tutor, $request, $input);
            $accept->execute($tutor, $request, 2);
            if ($both) {
                $accept->execute($customer, $request, 2);
            }
        }
    }
}
