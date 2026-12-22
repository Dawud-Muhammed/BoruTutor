<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Actions\Bookings\ChangeSchedule;
use App\Actions\Bookings\ReserveBooking;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Tutoring\RegisterTutorPayoutDestination;
use App\Models\StudyGroup;
use App\Models\TutoringRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\BookingPlanFactory;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Agreements\Agreements;
use Tests\Feature\Participation\StudyGroupTest;

trait BookingScenarios
{
    use Agreements;

    private CarbonImmutable $monday;

    private function setupWeek(): void
    {
        $this->parties();
        $this->monday = CarbonImmutable::now('Africa/Addis_Ababa')->startOfWeek(CarbonImmutable::MONDAY)->addWeeks(2);
        $this->advertise($this->tutor);
    }

    private function advertise(User $tutor): void
    {
        foreach ([2, 3, 4] as $day) {
            DB::table('tutor_availability')->insert(['user_id' => $tutor->id, 'day' => $day, 'starts' => 480, 'ends' => 1140, 'format' => 'formatOnline']);
        }
    }

    private function additionalTutor(): User
    {
        $tutor = $this->participant('Second tutor', 'tutor');
        $this->advertise($tutor);
        app(RegisterTutorPayoutDestination::class)->execute($tutor, 0, '0700000022');

        return $tutor;
    }

    private function team(User $leader, User ...$members): StudyGroup
    {
        $group = app(CreateStudyGroup::class)->execute($leader, StudyGroupTest::DRAFT);
        foreach ($members as $member) {
            $invite = app(InviteGroupMember::class)->execute($leader, $group->id, $member->mobile);
            app(DecideGroupInvitation::class)->execute($member, $invite->id, 'accept');
        }

        return $group->refresh();
    }

    private function forTeam(StudyGroup $team): TutoringRequest
    {
        $leader = User::findOrFail($team->leader_id);

        return $this->opportunity($leader, ['kind' => 'group', 'source' => $team->id, 'source_version' => $team->version, 'subject' => null, 'grade' => null]);
    }

    private function agreed(?User $customer = null, ?User $tutor = null, array $meetings = [[2, '09:00']], ?TutoringRequest $request = null, string $grouping = 'together', ?array $terms = null): TutoringRequest
    {
        $former = [$this->customer, $this->tutor];
        $this->customer = $customer ?? $this->customer;
        $this->tutor = $tutor ?? $this->tutor;
        try {
            $r = $this->hired($request);
            $this->submit($r, $terms ?? BookingPlanFactory::make($this->monday, $meetings, grouping: $grouping));
            $this->sign($this->customer, $r);
            $this->sign($this->tutor, $r);

            return $r;
        } finally {
            [$this->customer, $this->tutor] = $former;
        }
    }

    private function reserve(TutoringRequest $r, ?string $operation = null, array $units = [0], int $revision = 1, array $renewals = []): string
    {
        return app(ReserveBooking::class)->execute(User::findOrFail($r->customer_id), $r, $revision, $units, $operation ?? (string) Str::uuid(), $renewals)[0];
    }

    private function propose(string $id, string $time = '14:00', int $day = 3, int $version = 1, ?User $actor = null): string
    {
        app(ChangeSchedule::class)->execute($actor ?? $this->tutor, $id, ['operation' => 'propose', 'session' => 0, 'version' => $version,
            'date' => $this->monday->addDays($day - 1)->toDateString(), 'time' => $time, 'reason' => 'A different time would help.']);

        return DB::table('schedule_changes')->where('booking_id', $this->booking($id)->id)->where('status', 'pending')->sole()->public_id;
    }

    private function answer(string $id, string $change, string $operation = 'accept', int $version = 2): void
    {
        app(ChangeSchedule::class)->execute($operation === 'withdraw' ? $this->tutor : $this->customer, $id,
            compact('operation', 'version', 'change'));
    }

    private function booking(string $id): object
    {
        return DB::table('bookings')->where('public_id', $id)->sole();
    }

    private function attempt(string $id): object
    {
        return DB::table('reservation_attempts')->where('booking_id', $this->booking($id)->id)->latest('id')->firstOrFail();
    }

    private function activeClaims(): array
    {
        return DB::table('participant_claims')->whereNull('released_at')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function conflict(Closure $operation): void
    {
        try {
            $operation();
            self::fail('Another appointment already occupies this time.');
        } catch (DomainException $error) {
            self::assertSame('bkConflict', $error->getMessage());
        }
    }
}
