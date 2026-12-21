<?php

declare(strict_types=1);

namespace Tests\Feature\Family;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Models\GuardianLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class GuardianLinksTest extends TestCase
{
    use FamilyFixtures, RefreshDatabase;

    public function test_outgoing_requests_are_masked_and_only_the_exact_verified_recipient_can_accept(): void
    {
        $guardian = $this->participant('Example Guardian');
        $learner = $this->participant('Private Learner');
        $stranger = $this->participant('Other Member');
        $this->asParticipant($guardian);
        $this->post('/family/requests', ['mobile' => $guardian->mobile])->assertSessionHasErrors('mobile');
        $this->post('/family/requests', ['mobile' => $learner->mobile, 'status' => 'accepted'])->assertSessionHasErrors('form');
        $this->assertDatabaseCount('guardian_links', 0);
        $this->post('/family/requests', ['mobile' => $learner->mobile])->assertRedirect('/family')->assertSessionHas('workspace_notice', 'familySent');
        $link = GuardianLink::sole();
        $this->post('/family/requests', ['mobile' => $learner->mobile])->assertRedirect('/family');
        $this->assertDatabaseCount('guardian_links', 1);
        $this->assertSame('pending', $link->status);
        $this->get('/family')->assertOk()->assertDontSee($learner->name)->assertDontSee($learner->mobile)->assertInertia(fn (Assert $page) => $page
            ->component('family/index')->where('links.data.0.name', null)->where('links.data.0.suffix', substr($learner->mobile, -4))->where('learners.total', 0));
        $this->get('/family?learner='.$link->id)->assertNotFound();

        $url = '/family/links/'.$link->id;
        $accept = ['operation' => 'accept', 'confirmed' => true];
        $this->post($url, $accept)->assertForbidden();
        $this->asParticipant($stranger)->post($url, $accept)->assertForbidden();
        $this->asParticipant($learner)->get('/family')->assertOk()->assertDontSee($guardian->mobile)->assertDontSee($guardian->email)
            ->assertInertia(fn (Assert $page) => $page->where('links.data.0.name', $guardian->name)
                ->where('links.data.0.operations', ['decline', 'accept'])->missing('links.data.0.guardian_id'));
        $this->post($url, ['operation' => 'accept'])->assertSessionHasErrors('confirmed');
        $this->post($url, ['operation' => 'cancel', 'confirmed' => true])->assertForbidden();
        $this->post($url, $accept)->assertRedirect('/family');
        $this->post($url, $accept)->assertRedirect('/family');
        $this->post($url, ['operation' => 'decline', 'confirmed' => true])->assertSessionHasErrors('form');
        $this->assertSame(1, DB::table('access_events')->where('action', 'guardian.accepted')->count());
        $this->assertSame('accepted', $link->refresh()->status);
        $this->asParticipant($guardian)->get('/family?learner='.$link->id)->assertOk()
            ->assertDontSee($learner->email)->assertDontSee($learner->mobile)
            ->assertInertia(fn (Assert $page) => $page->where('selected', $link->id)->where('learners.data.0.name', $learner->name));
        $this->post($url, ['operation' => 'revoke', 'confirmed' => true])->assertRedirect('/family');
        $this->get('/family?learner='.$link->id)->assertNotFound();
        $this->asParticipant($learner)->post($url, $accept)->assertSessionHasErrors('form');
        $this->assertSame('revoked', $link->refresh()->status);
    }

    public function test_unknown_or_ineligible_number_has_an_indistinguishable_receipt_but_can_never_be_claimed(): void
    {
        $guardian = $this->participant('Fictional guardian');
        $suspended = $this->participant('Suspended learner');
        $suspended->forceFill(['suspended_at' => now()])->save();
        $number = '+251700000001';
        $this->asParticipant($guardian);
        foreach ([$number, $suspended->mobile] as $mobile) {
            $this->post('/family/requests', ['mobile' => $mobile])->assertRedirect('/family')->assertSessionHas('workspace_notice', 'familySent');
            $this->get('/family')->assertOk()->assertDontSee($mobile)->assertDontSee($suspended->name)
                ->assertInertia(fn (Assert $page) => $page->where('links.data.0.operations', ['cancel'])->where('links.data.0.status', 'pending'));
        }
        $this->assertSame(2, GuardianLink::whereNull('learner_id')->count());
        $this->assertDatabaseCount('jobs', 0);
        $new = User::factory()->create(['mobile' => $number]);
        $link = GuardianLink::oldest('id')->firstOrFail();
        $this->asParticipant($new)->post('/family/links/'.$link->id, ['operation' => 'accept', 'confirmed' => true])->assertForbidden();
        $this->asParticipant($guardian)->post('/family/links/'.$link->id, ['operation' => 'cancel', 'confirmed' => true])->assertRedirect('/family');
        $this->assertSame('cancelled', $link->refresh()->status);
    }

    public function test_decline_cancel_expiry_repeat_limit_and_reciprocal_requests_are_enforced(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $request = app(RequestGuardianLink::class);
        $change = app(ChangeGuardianLink::class);
        $send = fn () => $request->execute($guardian, $learner->mobile);
        $link = $send();
        $receipt = $request->execute($learner, $guardian->mobile);
        self::assertNull($receipt->learner_id);
        $change->execute($learner, $receipt->id, 'cancel');
        $change->execute($learner, $link->id, 'decline');
        $link = $send();
        $change->execute($guardian, $link->id, 'cancel');
        $link = $send();
        $change->execute($learner, $link->id, 'decline');
        $this->asParticipant($guardian)->post('/family/requests', ['mobile' => $learner->mobile])->assertSessionHasErrors('mobile');
        $this->travel(2)->days();
        $expired = $send();
        $this->travel(8)->days();
        $this->asParticipant($learner)->get('/family')->assertInertia(fn (Assert $page) => $page->where('links.data.0.status', 'expired')->where('links.data.0.operations', []));
        $this->post('/family/links/'.$expired->id, ['operation' => 'accept', 'confirmed' => true])->assertSessionHasErrors('form');
        self::assertNotSame($expired->id, $send()->id);
        self::assertSame('expired', $expired->refresh()->status);
        self::assertSame(1, GuardianLink::where('status', 'pending')->count());
        self::assertSame(0, GuardianLink::where('status', 'accepted')->count());
    }

    public static function activeRelationships(): iterable
    {
        yield 'incoming request' => ['pending'];
        yield 'accepted link' => ['accepted'];
    }

    #[DataProvider('activeRelationships')]
    public function test_reciprocal_requests_match_unknown_receipts_without_notifying_or_linking_the_target(string $status): void
    {
        $this->freezeTime();
        $guardian = $this->participant('Existing guardian');
        $learner = $this->participant('Existing learner');
        $request = app(RequestGuardianLink::class);
        $change = app(ChangeGuardianLink::class);
        $original = $request->execute($guardian, $learner->mobile);
        if ($status === 'accepted') {
            $change->execute($learner, $original->id, 'accept');
        }
        $jobs = DB::table('jobs')->count();
        $this->asParticipant($learner);
        $suffix = substr($guardian->mobile, -4);
        $receipts = [];
        foreach ([$guardian->mobile, '+25170000'.$suffix] as $mobile) {
            $this->post('/family/requests', ['mobile' => $mobile])->assertRedirect('/family')->assertSessionHas('workspace_notice', 'familySent');
            $row = $this->get('/family')->assertOk()->assertDontSee($mobile)->inertiaProps('links.data.0');
            self::assertSame(['cancel'], $row['operations']);
            self::assertSame('pending', $row['status']);
            self::assertFalse($row['incoming']);
            self::assertNull($row['name']);
            self::assertSame($suffix, $row['suffix']);
            unset($row['id']);
            $receipts[] = $row;
        }
        self::assertSame($receipts[0], $receipts[1]);
        $receipt = $request->execute($learner, $guardian->mobile);
        self::assertNull($receipt->learner_id);
        $this->assertDatabaseCount('guardian_links', 3);
        $this->asParticipant($guardian)->post('/family/links/'.$receipt->id, ['operation' => 'accept', 'confirmed' => true])->assertForbidden();
        $change->execute($learner, $receipt->id, 'cancel');
        for ($i = 0; $i < 2; $i++) {
            $next = $request->execute($learner, $guardian->mobile);
            self::assertNull($next->learner_id);
            $change->execute($learner, $next->id, 'cancel');
        }
        $this->asParticipant($learner)->post('/family/requests', ['mobile' => $guardian->mobile])->assertSessionHasErrors('mobile');
        self::assertSame($status, $original->refresh()->status);
        self::assertSame(1, GuardianLink::whereNotNull('learner_id')->count());
        $this->assertDatabaseCount('jobs', $jobs);
    }

    public function test_contact_change_and_guardian_suspension_prevent_pending_acceptance(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $request = app(RequestGuardianLink::class)->execute($guardian, $learner->mobile);
        $mobile = $learner->mobile;
        $learner->forceFill(['mobile' => '+251700000099'])->save();
        $this->asParticipant($learner);
        $accept = fn () => $this->post('/family/links/'.$request->id, ['operation' => 'accept', 'confirmed' => true]);
        $accept()->assertSessionHasErrors('form');
        $learner->forceFill(['mobile' => $mobile])->save();
        $guardian->forceFill(['suspended_at' => now()])->save();
        $accept()->assertSessionHasErrors('form');
        self::assertNull($request->refresh()->accepted_at);
    }

    public function test_a_rolled_back_invitation_never_leaves_a_receipt_audit_or_delivery_job(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        DB::beginTransaction();
        app(RequestGuardianLink::class)->execute($guardian, $learner->mobile);
        $this->assertDatabaseCount('jobs', 1);
        DB::rollBack();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('guardian_links', 0);
        $this->assertDatabaseMissing('access_events', ['action' => 'guardian.requested']);
    }
}
