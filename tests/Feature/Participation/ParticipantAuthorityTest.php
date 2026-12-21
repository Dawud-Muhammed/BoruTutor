<?php

declare(strict_types=1);

namespace Tests\Feature\Participation;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\SaveFamilyRoster;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Observation\WithdrawObserverConsent;
use App\Actions\Participation\FreezeRoster;
use App\Models\ParticipationRevision;
use App\Queries\ParticipantAuthority;
use App\Services\Participation\RosterTotal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ParticipantAuthorityTest extends TestCase
{
    use ObservationFixtures, RefreshDatabase;

    public function test_retiring_reference_data_blocks_new_arrangements_without_altering_existing_revisions(): void
    {
        $guardian = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $roster = $this->roster($guardian, [$this->link($guardian, $this->participant())]);
        $original = $this->arrange($guardian, $roster, $tutor);
        foreach (['subjectMath', 'gradeNine', 'formatOnline', 'teachEnglish'] as $code) {
            $reference = DB::table('reference_values')->where('code', $code);
            $reference->update(['active' => false]);
            try {
                $this->arrange($guardian, $roster, $tutor);
                self::fail("A new arrangement included the retired choice $code.");
            } catch (HttpException $error) {
                self::assertSame(409, $error->getStatusCode());
            }
            $reference->update(['active' => true]);
        }
        self::assertSame($original->id, ParticipationRevision::sole()->id);
    }

    public function test_guardian_06_individual_customer_keeps_explicit_approval_and_payment_grants_no_private_access(): void
    {
        $guardian = $this->participant('Almaz');
        $student = $this->participant('Hana');
        $tutor = $this->participant('Selam', 'tutor');
        $link = $this->link($guardian, $student);
        $record = $this->arrange($guardian, $this->roster($guardian, [$link]), $tutor);
        self::assertSame('individual', $record->kind);
        $authority = app(ParticipantAuthority::class);
        foreach (['approve', 'dispute', 'accept', 'participate'] as $right) {
            self::assertFalse($authority->permits($guardian, $record, $right));
            self::assertTrue($authority->permits($student, $record, $right));
        }
        foreach (['messages', 'observe', 'meeting', 'release'] as $right) {
            self::assertFalse($authority->permits($guardian, $record, $right));
        }
        self::assertTrue($authority->permits($guardian, $record, 'pay'));
        self::assertFalse($authority->permits($student, $record, 'pay'));
        $record->customer_id = $guardian->id;
        self::assertFalse($authority->permits($guardian, $record, 'approve'));
        app(ChangeGuardianLink::class)->execute($student, $link, 'revoke');
        self::assertFalse($authority->permits($guardian, $record, 'pay'));
        self::assertTrue($authority->permits($guardian, $record, 'own_payment_result'));
        self::assertFalse($authority->permits($student, $record, 'own_payment_result'));
        self::assertSame($student->id, $record->refresh()->customer_id);
    }

    public function test_family_03_04_05_mixed_grades_price_basis_and_authority_survive_source_edits(): void
    {
        $guardian = $this->participant();
        $student = $this->participant('Liya');
        $links = [$this->link($guardian, $student), $this->link($guardian, $this->participant()), $this->link($guardian, $this->participant())];
        $data = ['roster' => null, 'version' => 0, 'format' => 'formatInPerson', 'language' => 'teachAmharic', 'payer' => 0, 'customer' => $links[0],
            'learners' => [
                ['link' => $links[0], 'grade' => 'gradeEleven', 'subjects' => ['subjectPhysics', 'subjectMath']],
                ['link' => $links[1], 'grade' => 'gradeNine', 'subjects' => ['subjectEnglish']],
                ['link' => $links[2], 'grade' => 'gradeTen', 'subjects' => ['subjectBiology']],
            ]];
        $save = app(SaveFamilyRoster::class);
        $roster = $save->execute($guardian, $data);
        $tutor = $this->participant('Tutor', 'tutor');
        $record = $this->arrange($guardian, $roster, $tutor);
        self::assertSame('family', $record->kind);
        self::assertSame('formatInPerson', $record->format);
        self::assertSame('teachAmharic', $record->language);
        $authority = app(ParticipantAuthority::class);
        self::assertTrue($authority->permits($guardian, $record, 'pay'));
        self::assertTrue($authority->permits($student, $record, 'approve'));
        self::assertTrue($authority->permits($student, $record, 'dispute'));
        self::assertFalse($authority->permits($guardian, $record, 'approve'));
        self::assertFalse($authority->permits($guardian, $record, 'dispute'));
        self::assertTrue((new RosterTotal('flat', 80000, 3, 80000))->matches($record));
        self::assertFalse((new RosterTotal('flat', 80000, 3, 240000))->matches($record));
        self::assertTrue((new RosterTotal('per_learner', 30000, 3, 90000))->matches($record));
        self::assertFalse((new RosterTotal('per_learner', 30000, 2, 60000))->matches($record));
        self::assertFalse((new RosterTotal('per_learner', PHP_INT_MAX, 3, 0))->matches($record));
        self::assertFalse((new RosterTotal('implicit', 30000, 3, 90000))->matches($record));

        $student->forceFill(['name' => 'Updated'])->save();
        $data['learners'][0]['subjects'] = ['subjectHistory'];
        $data['learners'][0]['grade'] = 'gradeTwelve';
        $data['roster'] = $roster->id;
        $data['version'] = 1;
        $save->execute($guardian, $data);
        self::assertFalse($authority->current($record));
        $frozen = $record->members()->where('user_id', $student->id)->sole();
        self::assertSame('gradeEleven', $frozen->grade);
        self::assertSame(['subjectMath', 'subjectPhysics'], DB::table('participation_subjects')->where('member_id', $frozen->id)->orderBy('subject')->pluck('subject')->all());
        foreach ([
            fn () => DB::table('participation_revisions')->update(['payer_id' => $student->id]),
            fn () => DB::table('participation_members')->delete(),
            fn () => DB::table('participation_members')->insert(['revision_id' => $record->id, 'grade' => 'gradeTen', 'user_id' => $guardian->id]),
            fn () => DB::table('participation_subjects')->insert(['member_id' => $frozen->id, 'subject' => 'subjectHistory']),
        ] as $tamper) {
            try {
                DB::transaction($tamper);
                self::fail('The database must reject a change to a sealed roster.');
            } catch (QueryException $error) {
                self::assertSame('P0001', $error->getCode());
            }
        }
    }

    public function test_group_12_13_only_the_original_current_leader_may_commit_and_no_successor_is_assumed(): void
    {
        $leader = $this->participant('Sami', 'basic');
        $members = array_map(fn ($name) => $this->participant($name, 'basic'), ['Hana', 'Abel', 'Liya']);
        $guardian = $this->participant('Almaz');
        $link = $this->link($guardian, $members[0]);
        $tutor = $this->participant('Teacher', 'tutor');
        $group = app(CreateStudyGroup::class)->execute($leader, [
            'name' => 'Algebra practice', 'objective' => 'Solve equations together', 'subject' => 'subjectMath', 'grade' => 'gradeNine',
            'language' => 'teachEnglish', 'format' => 'formatOnline',
        ]);
        foreach ($members as $member) {
            $invite = app(InviteGroupMember::class)->execute($leader, $group->id, $member->mobile);
            app(DecideGroupInvitation::class)->execute($member, $invite->id, 'accept');
        }
        $freeze = app(FreezeRoster::class);
        $revision = $freeze->execute($leader, 'group', $group->id, $group->refresh()->version, $tutor, [$members[0]->id => $link]);
        $authority = app(ParticipantAuthority::class);
        self::assertTrue((new RosterTotal('flat', 80000, 4, 80000))->matches($revision));
        foreach (['accept', 'request', 'invite_tutor', 'negotiate', 'pay', 'approve', 'dispute'] as $right) {
            self::assertTrue($authority->permits($leader, $revision, $right));
            self::assertFalse($authority->permits($members[0], $revision, $right));
            self::assertFalse($authority->permits($tutor, $revision, $right));
        }
        $request = $this->observe($guardian, $revision);
        $this->accept($request, $tutor, $leader, ...$members);
        self::assertTrue($authority->permits($guardian, $revision, 'observe'));
        app(WithdrawObserverConsent::class)->execute($members[1], $request->id);
        self::assertFalse($authority->permits($guardian, $revision, 'observe'));
        foreach ($members as $member) {
            self::assertTrue($authority->participates($member, $revision));
        }
        app(ChangeGroupMembership::class)->execute($members[2], $group->id, 'leave', $group->version);
        self::assertFalse($authority->current($revision));
        self::assertCount(4, $revision->members);
        $updated = $freeze->execute($leader, 'group', $group->id, $group->refresh()->version, $tutor);
        self::assertCount(3, $updated->members);
        self::assertTrue($authority->current($updated));
        self::assertSame('designated', $authority->approvalState($updated));
        $leader->forceFill(['suspended_at' => now()])->save();
        self::assertFalse($authority->current($updated));
        self::assertSame('review_required', $authority->approvalState($updated));
        self::assertFalse($authority->permits($leader, $updated, 'approve'));
        self::assertFalse($authority->permits($members[0], $updated, 'pay'));
        self::assertSame($leader->id, ParticipationRevision::findOrFail($updated->id)->customer_id);
    }
}
