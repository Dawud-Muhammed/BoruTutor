<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Enums\AccountCategory;
use App\Models\User;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class ProfileAiTutorTest extends TestCase
{
    use ProfileFixtures;

    public function test_publish_a_fictional_sample_after_verifying_no_assisted_draft_was_saved(): void
    {
        $this->assertSame('1', getenv('PROFILE_ACCOUNTS'));
        $this->assertMatchesRegularExpression('~^/tmp/borututor-test-[a-zA-Z0-9]{8}/media-profile-ai$~D', config('filesystems.disks.private-media.root'));
        $id = getenv('BROWSER_PROFILE_MEMBER');
        $this->assertTrue(is_string($id) && ctype_digit($id));
        $this->assertTrue(config('ai.fake'));
        $this->assertDatabaseCount('member_profiles', 0);
        $member = User::where('category', AccountCategory::Member)->where('name', 'Demo Member')->findOrFail($id);
        $profile = $this->publishedTutor($member);
        $this->assertSame('Hana teaches mathematics. A lesson costs 250 ETB.', $profile->biography);
    }
}
