<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Contracts\ActivitySource;
use App\Enums\AccountCategory;
use App\Enums\Activity;
use App\Models\User;
use App\Policies\RelationshipPolicy;
use App\Services\Ai\AiScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MemberActivitiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_t04_switching_requires_current_eligibility_and_cannot_change_authority(): void
    {
        $user = User::factory()->create(['locale' => 'am']);
        $this->actingAs($user);
        $baseline = $this->get('/dashboard')->assertOk()->inertiaProps('workspace');
        $this->assertSame(['overview'], $baseline['activities']);
        $this->post('/workspace/activity', ['activity' => 'tutor'])->assertForbidden();
        $this->post('/workspace/activity', ['activity' => 'staff'])->assertForbidden();

        $source = new class($user->id) implements ActivitySource
        {
            public array $activities = [Activity::Student, Activity::Tutor, Activity::Buyer, Activity::Seller, Activity::Guardian, Activity::Participant];

            public function __construct(private int $id) {}

            public function available(User $member): iterable
            {
                return $member->id === $this->id ? $this->activities : [];
            }
        };
        $this->app->instance($source::class, $source);
        $this->app->tag($source::class, ActivitySource::class);
        $contexts = [$baseline['version']];
        foreach ($source->activities as $activity) {
            $this->post('/workspace/activity', ['activity' => $activity->value])->assertRedirectToRoute('dashboard');
            $page = $this->get('/dashboard')->assertOk()->assertHeader('Content-Language', 'am')->inertiaProps();
            $this->assertSame($user->id, $page['auth']['user']['id']);
            $this->assertSame($activity->value, $page['workspace']['activity']);
            $this->assertFalse($page['workspace']['canReview']);
            $this->assertNotContains($page['workspace']['version'], $contexts);
            $contexts[] = $page['workspace']['version'];
        }
        $this->get('/owner/roles')->assertForbidden();
        $this->get('/staff/reviews')->assertForbidden();
        $source->activities = [Activity::Buyer];
        $after = $this->get('/dashboard')->assertOk()->inertiaProps('workspace');
        $this->assertSame(['overview', 'buyer'], $after['activities']);
        $this->assertSame('overview', $after['activity']);
        $this->assertSame('accessUpdated', $after['notice']);
        $this->assertNotContains($after['version'], $contexts);
        $this->assertSame(AiScope::usage($user, $baseline['version']), AiScope::usage($user, $after['version']));
        $this->post('/workspace/activity', ['activity' => 'participant'])->assertForbidden();
        $source->activities = [];
        $latest = $this->getJson('/workspace/version')->assertOk()->json('version');
        $this->assertNotSame($after['version'], $latest);
        $this->assertNotSame($baseline['version'], $latest);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_accepted_relationships_are_specific_to_the_operation_and_never_supply_settlement_authority(): void
    {
        $rules = new RelationshipPolicy;
        [$student,$payer,$tutor,$participant] = User::factory(4)->create()->all();
        $this->assertTrue($rules->hire($student, $student->id, $tutor->id, true));
        $this->assertFalse($rules->hire($student, $student->id, $student->id, true));
        $this->assertFalse($rules->hire($student, $student->id, $tutor->id, false));
        $this->assertTrue($rules->confirmDelivery($student, $student->id, $tutor->id, true));
        $this->assertFalse($rules->confirmDelivery($tutor, $tutor->id, $tutor->id, true));
        $this->assertFalse($rules->confirmDelivery($student, $student->id, $tutor->id, false));
        $this->assertTrue($rules->designated($payer, $payer->id));
        $this->assertFalse($rules->confirmDelivery($payer, $student->id, $tutor->id, true));
        $this->assertFalse($rules->observe($payer, $payer->id, true, false));
        $this->assertFalse($rules->observe($payer, $payer->id, false, true));
        $this->assertTrue($rules->observe($payer, $payer->id, true, true));
        $this->assertTrue($rules->participate($participant, [$participant->id]));
        $this->assertFalse($rules->participate($participant, [$student->id]));
        $this->assertFalse($rules->designated($participant, $student->id));
        $this->assertFalse($rules->accessPurchase($student, $participant->id, true));
        $this->assertFalse($rules->accessPurchase($student, $student->id, false));
        $this->assertTrue($rules->accessPurchase($student, $student->id, true));
        $accepted = [$student->id, $participant->id];
        $this->assertTrue($rules->agreeRoster($student, $student->id, $accepted, $accepted, false));
        $this->assertFalse($rules->agreeRoster($student, $student->id, [$student->id, $payer->id], $accepted, false));
        $this->assertFalse($rules->agreeRoster($participant, $student->id, $accepted, $accepted, false));
        $this->assertFalse($rules->agreeRoster($student, $student->id, [$student->id], $accepted, true));
        $this->assertTrue($rules->proposeTerms($tutor, $tutor->id, true, false));
        $this->assertFalse($rules->proposeTerms($tutor, $tutor->id, true, true));
        $this->assertFalse($rules->proposeTerms($tutor, $tutor->id, false, false));
        $this->assertFalse($rules->redirectPendingPayout($tutor));
        $this->assertFalse($rules->grantEntitlement($student));
        foreach ([$participant, $tutor, $student, $payer] as $person) {
            $this->assertFalse($rules->publish($person));
            $this->assertFalse($rules->settle($person));
        }
        foreach ([AccountCategory::Staff, AccountCategory::Owner] as $category) {
            $actor = User::factory()->withTwoFactor()->create(['category' => $category]);
            $this->assertFalse($rules->observe($actor, $actor->id, true, true));
            $this->assertFalse($rules->confirmDelivery($actor, $actor->id, $tutor->id, true));
            $this->assertFalse($rules->settle($actor));
            $this->assertFalse($rules->publish($actor));
        }
    }
}
