<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Actions\Access\ManageStaff;
use App\Actions\Access\StaffInvitation;
use App\Enums\AccountCategory;
use App\Models\SmsOutbox;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ConcurrentInvitationTest extends TestCase
{
    use RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_competing_invitation_redemptions_only_set_the_first_password(): void
    {
        RefreshDatabaseState::$migrated = false;
        Queue::fake();
        $owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $staff = app(ManageStaff::class)->invite($owner, 'Test reviewer', '+251911000015', 'team');
        $password = UserFactory::password();
        $code = SmsOutbox::sole()->code;
        $accept = static fn (string $value) => app(StaffInvitation::class)->accept($staff->mobile, $code, $value, $value);

        $this->assertConcurrentOutcome(
            static function () use ($accept, $password): void {
                self::assertSame('enrolling', $accept($password)->staffStatus());
            },
            static function () use ($accept, $password): string {
                try {
                    $accept($password.'b');

                    return 'replayed';
                } catch (ValidationException $error) {
                    return array_key_first($error->errors());
                }
            },
            'code'
        );

        self::assertTrue(Hash::check($password, $staff->fresh()->password));
        self::assertSame(1, DB::table('access_events')->where('action', 'staff.accept')->where('outcome', 'success')->count());
        $this->assertDatabaseHas('access_events', ['action' => 'staff.accept', 'outcome' => 'denied']);
    }
}
