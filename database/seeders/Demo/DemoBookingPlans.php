<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Agreements\AcceptAgreementRevision;
use App\Actions\Agreements\ProposeAgreement;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Profiles\PublishProfile;
use App\Actions\Profiles\UpdateTutorDetails;
use App\Actions\Tutoring\RegisterTutorPayoutDestination;
use App\Models\MemberProfile;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\ProfileData;
use App\Services\Access\AccessAudit;
use Carbon\CarbonImmutable;
use Database\Factories\BookingPlanFactory;
use DomainException;
use Illuminate\Support\Facades\DB;

final readonly class DemoBookingPlans
{
    public CarbonImmutable $monday;

    /** @var array<string,array<string,mixed>> */
    private array $rosters;

    /** @param array<string,User> $users */
    public function __construct(private array $users, ?string $additionalGroup = null)
    {
        DemoEnvironment::credentialsPath();
        $this->monday = CarbonImmutable::now('Africa/Addis_Ababa')->startOfWeek(CarbonImmutable::MONDAY)->addWeek();
        if ($additionalGroup === null) {
            self::hours($users['hybrid'], [1, 2, 3, 4, 5], true);
            self::hours($users['math-03'], [2, 4, 5], false);
            app(RegisterTutorPayoutDestination::class)->execute($users['math-03'], 0, '07'.str_repeat('0', 6).'18');
        }
        $this->rosters = $this->rosters($additionalGroup ?? 'Physics revision team');
    }

    /** The monthly agreement needs Monday even when the booking examples are omitted. */
    public static function agreementHours(User $tutor): void
    {
        DemoEnvironment::credentialsPath();
        if (! DB::transactionLevel()) {
            throw new DomainException('Use the isolated demonstration launcher.');
        }
        self::hours($tutor, [1], true);
    }

    /** @return list<array{day:int,start:string,end:string,format:string}> */
    private static function teachingDay(int $day): array
    {
        return [
            ['day' => $day, 'start' => '08:00', 'end' => '12:00', 'format' => 'formatOnline'],
            ['day' => $day, 'start' => '12:00', 'end' => '13:00', 'format' => 'formatInPerson'],
            ['day' => $day, 'start' => '13:00', 'end' => '19:00', 'format' => 'formatOnline'],
        ];
    }

    /** Add only the extra windows for the fictional teaching week, preserving prior ones.
     * @param list<int> $days */
    private static function hours(User $tutor, array $days, bool $local): void
    {
        $profile = MemberProfile::findOrFail($tutor->id);
        $data = app(ProfileData::class)->editor($tutor, $profile);
        $original = $data['availability'];
        // Older agreement catalogues only advertised Wednesday. Newly seeded
        // catalogues already have the exact Monday windows used for bookings.
        if ($local && array_slice($original, 0, 3) === self::teachingDay(1)) {
            $days = array_diff($days, [1]);
            $original = array_slice($original, 3);
        }
        if (! $profile->published || ($local ? $original !== [
            ['day' => 3, 'start' => '10:30', 'end' => '12:30', 'format' => 'formatInPerson'],
            ['day' => 3, 'start' => '16:00', 'end' => '18:00', 'format' => 'formatOnline'],
        ] : count($original) !== 1)) {
            throw new DomainException('The original demo tutor settings changed. Use a fresh isolated catalogue for the calendar examples.');
        }
        if (! $days) {
            return;
        }
        foreach ($data['experience'] as &$row) {
            $row['ends_on'] = $row['ends_on'] ?: null;
        }
        foreach ($days as $day) {
            if ($day === 3) {
                // Selam already advertises Wednesday 10:30–12:30 locally and 16:00–18:00 online.
                $data['availability'][] = ['day' => 3, 'start' => '13:00', 'end' => '16:00', 'format' => 'formatOnline'];

                continue;
            }
            if ($local) {
                array_push($data['availability'], ...self::teachingDay($day));
            } else {
                $data['availability'][] = ['day' => $day, 'start' => '08:00', 'end' => '19:00', 'format' => 'formatOnline'];
            }
        }
        $updated = app(UpdateTutorDetails::class)->execute($tutor, $data);
        app(PublishProfile::class)->execute($tutor, $updated->version, true);
    }

    /** @return array<string,array<string,mixed>> */
    private function rosters(string $name): array
    {
        $leader = $this->users['sami'];
        $group = app(CreateStudyGroup::class)->execute($leader, [
            'name' => $name, 'objective' => 'Practise motion and energy problems together.',
            'language' => 'teachEnglish', 'format' => 'formatInPerson', 'area' => 'areaBahirDar', 'subject' => 'subjectPhysics', 'grade' => 'gradeEleven',
        ]);
        foreach (['hana', 'liya', 'abel', 'kebede'] as $key) {
            $user = $this->users[$key];
            $invite = app(InviteGroupMember::class)->execute($leader, $group->id, (string) $user->mobile);
            if (! $invite) {
                throw new DomainException('The five demo learners are no longer available.');
            }
            app(DecideGroupInvitation::class)->execute($user, $invite->id, 'accept');
        }
        $family = DB::table('request_revisions')->where('author_id', $this->users['guardian']->id)->where('title', 'Family practice')->sole();
        $link = DB::table('guardian_links')->where(['guardian_id' => $this->users['guardian']->id, 'learner_id' => $this->users['hana']->id, 'status' => 'accepted'])->sole();
        $shared = ['subject' => null, 'grade' => null, 'language' => 'teachEnglish', 'brief' => 'Apply algebra to mechanics.', 'objective' => 'Explain motion and energy.'];

        return [
            'linked' => ['kind' => 'linked', 'source' => $link->id, 'target' => MemberProfile::findOrFail($this->users['hybrid']->id)->public_id],
            'family' => ['kind' => 'family', 'source' => $family->family_roster_id, 'source_version' => $family->source_version] + $shared,
            'group' => ['kind' => 'group', 'source' => $group->id, 'source_version' => $group->refresh()->version, 'format' => 'formatInPerson', 'area' => 'areaBahirDar'] + $shared,
        ];
    }

    /** @param non-empty-list<array{int,string}> $slots */
    public function accepted(string $title, User $customer, User $tutor, array $slots, string $kind, string $mode): TutoringRequest
    {
        $free = $mode === 'free';
        $plan = BookingPlanFactory::make($this->monday, $slots, $kind === 'linked' ? 90 : 60, $mode === 'separate' ? 'separate' : 'together', $free);
        $creator = $kind === 'linked' ? $this->users['guardian'] : $customer;
        $request = app(DemoAgreementHires::class)->hire($creator, $customer, $tutor, [
            'title' => $title, 'amount' => $free ? '400.00' : $plan['amount'], 'unit' => $plan['unit'],
            'frequency' => count($slots), 'sessions' => count($slots), 'days' => array_column($slots, 0),
            'start_date' => $plan['lessons'][0]['date'], 'start' => $slots[0][1], 'end' => '19:00', 'duration' => $plan['lessons'][0]['minutes'],
        ] + ($this->rosters[$kind] ?? []));
        if ($free) {
            app(AccessAudit::class)->record($this->users['owner'], 'demo.voluntary', 'marketplace', $request->id);
        }
        $this->sign($customer, $tutor, $request, $plan);
        if ($mode === 'replacement') {
            $plan['lessons'][0]['time'] = '16:00';
            $this->sign($customer, $tutor, $request, ['revision' => 1, 'active' => 1] + $plan);
        }

        return $request;
    }

    /** @param array<string,mixed> $plan */
    private function sign(User $customer, User $tutor, TutoringRequest $request, array $plan): void
    {
        app(ProposeAgreement::class)->execute($customer, $request, $plan);
        foreach ([$customer, $tutor] as $actor) {
            app(AcceptAgreementRevision::class)->execute($actor, $request, $plan['revision'] + 1);
        }
    }
}
