<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Enums\AccountCategory;
use App\Enums\ReviewPermission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class WorkspaceAccountsTest extends TestCase
{
    use ProfileFixtures;

    public function test_create_browser_accounts_on_the_verified_test_connection(): void
    {
        $rows = json_decode((string) getenv('BROWSER_ACCOUNTS'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['member', 'a', 'b', 'owner'], array_keys($rows));
        $this->assertDatabaseCount('users', 0);
        DB::transaction(function () use ($rows): void {
            foreach ($rows as $key => $row) {
                $category = match ($key) {
                    'member' => AccountCategory::Member,
                    'owner' => AccountCategory::Owner,
                    default => AccountCategory::Staff,
                };
                $this->assertTrue(preg_match('/^[a-f0-9]{32}!aA1$/D', $row['password']) === 1);
                $factory = User::factory();
                $factors = [];
                if ($category !== AccountCategory::Member) {
                    $factory = $factory->withTwoFactor();
                    $factors['two_factor_secret'] = encrypt($row['secret']);
                }
                $people[$key] = $factory->create([
                    'id' => $row['id'], 'name' => $row['name'], 'category' => $category,
                    'password' => $row['password'], 'mobile' => $row['mobile'], ...$factors,
                ]);
            }

            if (getenv('PROFILE_ACCOUNTS') === '1') {
                $this->grantVerification($people['owner'], $people['b'], 'basic');
                $this->grantVerification($people['owner'], $people['b'], 'tutor');

                return;
            }
            $queues = DB::table('review_queues')->pluck('id', 'name');
            foreach (['A', 'B'] as $name) {
                DB::table('review_records')->insert([
                    'queue_id' => $queues[$name], 'title' => 'Sample '.$name,
                    'subject_id' => $people['member']->id, 'consent' => true,
                ]);
            }
            $role = app(ManageRoles::class)->create($people['owner'], 'Profile Reviewer', 'View assigned examples', [ReviewPermission::View->value], 'team');
            app(ManageGrants::class)->assign($people['owner'], $people['b']->id, 0, $role, $queues['B'], null, 'team', 0);
        });
    }
}
