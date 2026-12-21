<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Actions\Access\ManageGrants;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RevokeProfileAccessTest extends TestCase
{
    public function test_owner_revokes_active_reviewer_access_on_isolated_connection(): void
    {
        $this->assertSame('1', getenv('PROFILE_ACCOUNTS'));
        $owner = User::findOrFail((int) getenv('BROWSER_OWNER'));
        $staff = User::findOrFail((int) getenv('BROWSER_STAFF'));
        $grants = DB::table('staff_grants')->where('staff_id', $staff->id)->whereNull('revoked_at')->pluck('id');
        $this->assertCount(2, $grants);
        foreach ($grants as $grant) {
            app(ManageGrants::class)->revoke($owner, $staff->id, $staff->refresh()->access_version, $grant, 'security');
        }
    }
}
