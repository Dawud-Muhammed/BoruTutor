<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Family\SaveFamilyRoster;
use App\Actions\Offers\AcceptProposal;
use App\Actions\Offers\SubmitOffer;
use App\Models\MemberProfile;
use App\Models\TutoringRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Every agreement starts with a real tutor offer selected through the marketplace. */
final readonly class DemoAgreementHires
{
    public function __construct(private DemoRequests $requests, private DemoOffers $offers, private SubmitOffer $submit, private AcceptProposal $select) {}

    /** @param array<string,User> $accounts */
    public function create(array $accounts, string $title, string $unit): TutoringRequest
    {
        $customer = $accounts['hana'];
        $tutor = $accounts['hybrid'];
        $creator = $customer;
        $series = in_array($unit, ['week', 'month'], true);
        $request = [
            'title' => $title, 'amount' => $series ? '800.00' : '400.00', 'unit' => $unit,
            'frequency' => $series ? 2 : 1, 'sessions' => $series ? 2 : 1,
            'start_date' => now('Africa/Addis_Ababa')->addWeeks(4)->startOfWeek()->toDateString(),
        ];
        if ($title === 'Monthly mathematics') {
            $request['duration'] = 120;
            $request['sessions'] = 8;
            $request['start_date'] = max('2027-02-01', $request['start_date']);
        } elseif ($title === 'Hourly algebra') {
            $creator = $accounts['guardian'];
            $request += ['kind' => 'linked', 'days' => [3], 'source' => $this->link($creator, $customer), 'target' => MemberProfile::findOrFail($tutor->id)->public_id];
        } elseif ($title === 'Group physics') {
            $creator = $customer = $accounts['sami'];
            $group = DB::table('study_groups')->where('leader_id', $creator->id)->where('name', 'Lake Tana physics circle')->sole();
            $request += ['kind' => 'group', 'source' => $group->id, 'source_version' => $group->version, 'subject' => null, 'grade' => null,
                'language' => 'teachEnglish', 'format' => 'formatInPerson', 'area' => 'areaBahirDar', 'brief' => 'Study mechanics together.', 'objective' => 'Explain motion and energy.'];
        } elseif ($title === 'Family practice') {
            $creator = $customer = $accounts['guardian'];
            $family = app(SaveFamilyRoster::class)->execute($creator, [
                'version' => 0, 'format' => 'formatOnline', 'language' => 'teachEnglish', 'payer' => 0, 'customer' => 0,
                'learners' => [
                    ['link' => $this->link($creator, $accounts['hana']), 'grade' => 'gradeTen', 'subjects' => ['subjectMath']],
                    ['link' => $this->link($creator, $accounts['liya']), 'grade' => 'gradeEleven', 'subjects' => ['subjectPhysics']],
                ],
            ]);
            $request += ['kind' => 'family', 'source' => $family->id, 'source_version' => $family->version, 'subject' => null, 'grade' => null,
                'language' => 'teachEnglish', 'brief' => 'Practise mathematics and physics.', 'objective' => 'Connect equations to motion.'];
        } elseif ($title === 'Support practice') {
            $request['private_support'] = 'Keep this fictional author note private.';
        }

        return $this->hire($creator, $customer, $tutor, $request);
    }

    /** @param array<string,mixed> $request */
    public function hire(User $creator, User $customer, User $tutor, array $request): TutoringRequest
    {
        $record = $this->requests->open($creator, $request);
        if ($record->target_id) {
            $this->offers->direct($record, $tutor);
            $proposal = DB::table('tutor_proposals')->where('request_id', $record->id)->sole()->id;
        } else {
            $proposal = $this->submit->execute($tutor, $record, 1, null, 0, [
                'amount' => $request['amount'], 'unit' => $request['unit'], 'minutes' => $request['duration'] ?? 90, 'sessions' => $request['sessions'], 'frequency' => $request['frequency'],
                'schedule' => isset($request['start']) ? $request['start_date'].' at '.$request['start'] : (in_array($request['unit'], ['week', 'month'], true) ? 'Monday and Wednesday at 16:00' : 'Monday at 16:00'),
                'approach' => 'Work through examples together.', 'message' => 'We can review the steps as we go.',
                'clarification' => null, 'per_person' => false, 'format' => $request['format'] ?? 'formatOnline', 'support' => [],
            ]);
        }
        $this->select->execute($customer, $record, 1, $proposal, 1);

        return $record->refresh();
    }

    private function link(User $guardian, User $learner): int
    {
        return DB::table('guardian_links')->where(['guardian_id' => $guardian->id, 'learner_id' => $learner->id, 'status' => 'accepted'])->sole()->id;
    }
}
