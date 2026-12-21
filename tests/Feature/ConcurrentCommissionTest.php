<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Tutoring\PublishTutoringCommission;
use App\Enums\AccountCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Access\SerializesOperations;
use Tests\TestCase;

final class ConcurrentCommissionTest extends TestCase
{
    use RefreshDatabase, SerializesOperations;

    /** @var list<string> */
    protected array $connectionsToTransact = [];

    public function test_two_sessions_reviewing_the_same_policy_cannot_both_publish(): void
    {
        RefreshDatabaseState::$migrated = false;
        $owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $action = app(PublishTutoringCommission::class);
        $first = $action->preview($owner, 'session-one', 0, 80000, null, 500, 'half_up')['review'];
        $second = $action->preview($owner, 'session-two', 0, 80000, null, 700, 'floor')['review'];

        $this->assertConcurrentOutcome(
            static fn () => $action->publish($owner, 'session-one', $first, 'other'),
            static function () use ($action, $owner, $second): string {
                try {
                    $action->publish($owner, 'session-two', $second, 'other');

                    return 'duplicate';
                } catch (ValidationException $error) {
                    return isset($error->errors()['version']) ? 'version' : 'unexpected-validation';
                }
            }, 'version');
        $this->assertDatabaseCount('tutoring_commission_policies', 1);
        $this->assertDatabaseHas('tutoring_commission_policies', ['version' => 1, 'rate_bps' => 500]);
        $this->assertDatabaseHas('access_events', ['action' => 'access.denied', 'actor_id' => $owner->id]);
    }
}
