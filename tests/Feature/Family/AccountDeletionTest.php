<?php

declare(strict_types=1);

namespace Tests\Feature\Family;

use App\Actions\Auth\DeleteMemberAccount;
use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Actions\Family\SaveFamilyRoster;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Participation\FreezeRoster;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Participation\StudyGroupTest;
use Tests\TestCase;

final class AccountDeletionTest extends TestCase
{
    use FamilyFixtures,RefreshDatabase;

    public function test_unaccepted_requests_never_prevent_recipient_deletion_or_pass_to_another_account(): void
    {
        $recipient = $this->participant('Recipient');
        $number = $recipient->mobile;
        $sender = $this->participant('Sender');
        $action = app(RequestGuardianLink::class);
        $pending = $action->execute($sender, $number);
        $declined = $action->execute($this->participant('Other'), $number);
        app(ChangeGuardianLink::class)->execute($recipient, $declined->id, 'decline');
        app(DeleteMemberAccount::class)->execute($recipient);
        $this->assertDatabaseMissing('users', ['id' => $recipient->id]);
        self::assertNull($pending->refresh()->learner_id);
        self::assertNull($declined->refresh()->learner_id);
        self::assertSame('declined', $declined->status);
        $new = User::factory()->create(['mobile' => $number]);
        $this->asParticipant($new)->postJson('/family/links/'.$pending->id, ['operation' => 'accept', 'confirmed' => true])->assertForbidden();
        $this->expectException(QueryException::class);
        DB::transaction(static fn () => DB::table('guardian_links')->where('id', $pending->id)->update(['learner_id' => $new->id]));
    }

    public function test_accepted_revoked_and_recorded_participation_returns_localized_deletion_errors(): void
    {
        $guardian = $this->participant('Guardian');
        $learner = $this->participant('Learner');
        $tutor = $this->participant('Tutor', 'tutor');
        $leader = $this->participant('Leader', 'basic');
        $request = app(RequestGuardianLink::class)->execute($guardian, $learner->mobile);
        $this->assertDeletionBlocked($guardian);
        $change = app(ChangeGuardianLink::class);
        $link = $change->execute($learner, $request->id, 'accept');
        $this->assertDeletionBlocked($learner);
        $roster = app(SaveFamilyRoster::class)->execute($guardian, $this->preparation($link));
        app(FreezeRoster::class)->execute($guardian, 'family', $roster->id, 1, $tutor);
        $change->execute($learner, $link->id, 'revoke');
        $this->assertDeletionBlocked($learner);
        $this->assertDeletionBlocked($tutor);
        app(CreateStudyGroup::class)->execute($leader, StudyGroupTest::DRAFT);
        $this->assertDeletionBlocked($leader);
        self::assertSame('revoked', $link->refresh()->status);
        $this->assertDatabaseCount('participation_revisions', 1);
    }

    private function assertDeletionBlocked(User $member): void
    {
        $this->asParticipant($member)->from(route('profile.edit'))->delete(route('profile.destroy'), ['password' => UserFactory::password()])
            ->assertSessionHasErrors(['password' => __('family.familyDeleteBlocked')]);
        $this->assertAuthenticatedAs($member);
        self::assertNotNull($member->fresh());
    }
}
