<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Models\User;
use App\Support\Localization\Languages;
use Tests\TestCase;

// Invoked explicitly by Playwright after the runner's database refresh.
// TestCase checks the live database and role again before any fixture write.
final class LegacyMembersTest extends TestCase
{
    public function test_prepare_email_only_members_for_browser_enrolment(): void
    {
        $passwords = json_decode((string) getenv('BROWSER_LEGACY_PASSWORDS'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(array_keys(Languages::SUPPORTED), array_keys($passwords));

        foreach ($passwords as $locale => $password) {
            $this->assertTrue(preg_match('/^[0-9a-f]{32}!aA1$/D', $password) === 1);
            $user = User::factory()->create([
                'name' => 'Legacy Member '.$locale,
                'email' => 'legacy-'.$locale.'@example.test',
                'password' => $password,
                'mobile' => null,
                'mobile_verified_at' => null,
            ]);
            $this->assertFalse($user->isEligible());
        }
    }
}
