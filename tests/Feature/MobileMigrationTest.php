<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_safe_rollback_and_upgrade_preserve_legacy_credentials_and_relationships(): void
    {
        $files = glob(database_path('migrations/2026_12_16_*'));
        $this->assertCount(5, $files);
        $files[] = database_path('migrations/2026_12_19_000001_add_google_identity_to_users.php');
        $files[] = database_path('migrations/2026_12_19_000002_add_locale_to_users.php');
        $files[] = database_path('migrations/2026_12_19_000003_add_display_preferences_to_users.php');
        $files = [...$files, ...glob(database_path('migrations/2026_12_21_*'))];
        // Owner policy foreign keys depend on the original account-category column.
        $publication = glob(database_path('migrations/2026_12_23_*'));
        $this->assertCount(3, $publication);
        // Review history uses the access trigger and profiles reference the Member category.
        $profiles = glob(database_path('migrations/2026_12_24_*'));
        $this->assertCount(11, $profiles);
        // Group eligibility references Member profiles. Unwind dependent tables first.
        $participation = glob(database_path('migrations/2026_12_26_*'));
        $this->assertCount(5, $participation);
        $discovery = glob(database_path('migrations/2026_12_27_*'));
        $this->assertCount(3, $discovery);
        // Request revisions depend on study groups and family rosters.
        $marketplace = glob(database_path('migrations/2026_12_28_*'));
        $this->assertCount(5, $marketplace);
        $files = [...$files, ...$publication, ...$profiles, ...$participation, ...$discovery, ...$marketplace, ...glob(database_path('migrations/2026_12_29_*')), ...glob(database_path('migrations/2026_12_30_*'))];
        $files = [...$files, ...glob(database_path('migrations/2026_12_31_*'))];
        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        $this->assertFalse(Schema::hasColumn('users', 'mobile'));
        $this->assertFalse(Schema::hasTable('observation_requests'));
        $this->assertFalse(Schema::hasTable('study_groups'));
        $this->assertFalse(Schema::hasTable('guardian_links'));
        $this->assertFalse(Schema::hasTable('tutoring_requests'));
        $this->assertFalse(Schema::hasTable('tutor_hires'));
        $this->assertFalse(Schema::hasTable('bookings'));
        $this->assertFalse(Schema::hasTable('conversations'));
        $record = User::factory()->withTwoFactor()->make()->getAttributes();
        unset($record['mobile'],$record['mobile_verified_at'],$record['session_version'],$record['category'],$record['access_version']);
        $id = DB::table('users')->insertGetId($record);
        $credential = Str::random();
        DB::table('passkeys')->insert(['user_id' => $id, 'name' => 'Demo', 'credential_id' => $credential, 'credential' => '{}']);
        foreach ($files as $file) {
            (require $file)->up();
        }
        $user = User::findOrFail($id);
        foreach (['email', 'name', 'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'] as $field) {
            $this->assertTrue($record[$field] === $user->getRawOriginal($field), $field);
        }
        $this->assertSame('member', $user->category->value);
        $this->assertSame(0, $user->access_version);
        $this->assertNull($user->locale);
        $this->assertNull($user->display_preferences);
        $this->assertSame(0, $user->display_revision);
        $this->assertNull($user->google_id_hash);
        $this->assertNull($user->mobile);
        $this->assertNull($user->mobile_verified_at);
        $this->assertTrue($user->hasEnabledTwoFactorAuthentication());
        $this->assertTrue($user->passkeys()->sole()->credential_id === $credential);
        $this->assertFalse($user->isEligible());
        $this->seed();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('public_content_revisions', 6);
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
        $this->assertDatabaseCount('member_profiles', 0);
        $this->assertDatabaseCount('profile_submissions', 0);
        $this->assertDatabaseCount('profile_decisions', 0);
        foreach (['guardian_links', 'family_rosters', 'study_groups', 'participation_revisions', 'observation_requests', 'tutor_service_areas', 'tutor_bookmarks', 'discovery_approvals'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        foreach (['tutoring_requests', 'request_revisions', 'request_requirements', 'tutor_invitations', 'tutor_proposals', 'proposal_offers', 'tutor_hires', 'request_bookmarks'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        User::factory()->create(['email' => null]);
        $this->expectException(\LogicException::class);
        (require $files[0])->down();
    }
}
