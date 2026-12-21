<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Actions\Family\SaveFamilyRoster;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Groups\ReportParticipantConcern;
use App\Actions\Observation\RecordObserverConsent;
use App\Actions\Observation\RequestObservation;
use App\Actions\Observation\WithdrawObserverConsent;
use App\Actions\Participation\FreezeRoster;
use App\Models\FamilyRoster;
use App\Models\GuardianLink;
use App\Models\User;
use Illuminate\Support\Str;
use LogicException;

final class DemoParticipation
{
    /** @param array<string,User> $users */
    public function create(array $users): void
    {
        DemoEnvironment::credentialsPath();
        $guardian = $users['guardian'];
        // The entire initial scenario commits together. Never undo a later withdrawal or a learner's refusal.
        if (GuardianLink::where('guardian_id', $guardian->id)->exists()) {
            return;
        }
        $hana = $this->link($guardian, $users['hana']);
        $liya = $this->link($guardian, $users['liya']);
        $abel = $this->link($guardian, $users['abel']);
        $this->link($guardian, $users['ruth'], 'pending');
        $this->link($guardian, $users['kebede'], 'revoked');
        $this->link($users['second-guardian'], $users['ruth']);

        $data = ['roster' => null, 'version' => 0, 'format' => 'formatOnline', 'language' => 'teachEnglish', 'payer' => 0,
            'customer' => $hana, 'learners' => [['link' => $hana, 'grade' => 'gradeNine', 'subjects' => ['subjectMath']]]];
        $save = app(SaveFamilyRoster::class);
        $individual = $save->execute($guardian, $data);
        $data['learners'][] = ['link' => $liya, 'grade' => 'gradeEleven', 'subjects' => ['subjectPhysics', 'subjectMath']];
        $data['learners'][] = ['link' => $abel, 'grade' => 'gradeTen', 'subjects' => ['subjectEnglish']];
        $family = $save->execute($guardian, $data);
        $tutor = $users['hybrid'];
        $this->observations($guardian, $users['hana'], $individual, $tutor);
        app(FreezeRoster::class)->execute($guardian, 'family', $family->id, $family->version, $tutor);
        $this->physics($users, $hana);
    }

    private function link(User $guardian, User $learner, string $state = 'accepted'): int
    {
        $link = app(RequestGuardianLink::class)->execute($guardian, (string) $learner->mobile);
        if ($link->learner_id !== $learner->id) {
            throw new LogicException('Demo link unavailable.');
        }
        if ($state !== 'pending') {
            app(ChangeGuardianLink::class)->execute($learner, $link->id, 'accept');
            if ($state === 'revoked') {
                app(ChangeGuardianLink::class)->execute($learner, $link->id, 'revoke');
            }
        }

        return $link->id;
    }

    private function observations(User $guardian, User $learner, FamilyRoster $roster, User $tutor): void
    {
        foreach (['approved', 'declined', 'withdrawn', 'available'] as $state) {
            $revision = app(FreezeRoster::class)->execute($guardian, 'family', $roster->id, $roster->version, $tutor);
            if ($state === 'available') {
                continue;
            }
            $request = app(RequestObservation::class)->execute($guardian, $revision->id);
            $consent = app(RecordObserverConsent::class);
            $consent->execute($learner, $request->id, 'accept');
            $consent->execute($tutor, $request->id, $state === 'declined' ? 'decline' : 'accept');
            if ($state === 'withdrawn') {
                app(WithdrawObserverConsent::class)->execute($learner, $request->id);
            }
        }
    }

    /** @param array<string,User> $users */
    private function physics(array $users, int $link): void
    {
        $leader = $users['sami'];
        $group = app(CreateStudyGroup::class)->execute($leader, [
            'name' => 'Lake Tana physics circle', 'objective' => 'Practise motion and energy problems together.',
            'language' => 'teachEnglish', 'format' => 'formatInPerson', 'area' => 'areaBahirDar', 'subject' => 'subjectPhysics', 'grade' => 'gradeEleven',
        ]);
        foreach (['hana', 'liya', 'abel', 'ruth', 'kebede', 'basic-pending'] as $key) {
            $member = $users[$key];
            $invite = app(InviteGroupMember::class)->execute($leader, $group->id, (string) $member->mobile);
            if ($invite && $key !== 'ruth') {
                app(DecideGroupInvitation::class)->execute($member, $invite->id, $key === 'kebede' ? 'decline' : 'accept');
            }
        }
        app(ReportParticipantConcern::class)->execute($users['liya'], $group->id, 'other', 'Please review how practice partners are selected.', Str::uuid()->toString());
        app(FreezeRoster::class)->execute($leader, 'group', $group->id, $group->refresh()->version, $users['hybrid'], [$users['hana']->id => $link]);
    }
}
