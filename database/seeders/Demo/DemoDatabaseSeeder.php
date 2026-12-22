<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\AccountCategory;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The regular DatabaseSeeder never calls the optional workflow. Direct db:seed cannot select a write mode. */
final class DemoDatabaseSeeder extends Seeder
{
    /**
     * @param  list<string>  $selection
     * @return array<string,string>
     */
    public function run(array $selection = [], string $mode = 'dry-run', bool $agreements = false, bool $bookings = false, bool $messaging = false): array
    {
        if (! in_array($mode, ['apply', 'remove', 'dry-run'], true)) {
            throw new DomainException('Invalid demo operation.');
        }
        $keys = DemoScenarios::keys($selection, $mode === 'remove');
        DemoEnvironment::credentialsPath();
        if (! Schema::hasTable('observation_decisions') || ! Schema::hasTable('tutor_service_areas')
            || ! Schema::hasTable('tutor_bookmarks') || ! Schema::hasTable('discovery_approvals')
            || ! Schema::hasTable('tutor_hires') || ! Schema::hasTable('request_bookmarks')
            || ! Schema::hasColumn('request_revisions', 'availability')
            || ($messaging && ! Schema::hasTable('notification_preferences'))) {
            throw new DomainException('Apply the forward test migrations before loading demonstration data.');
        }

        $bookings = $bookings || $messaging;

        return DB::transaction(function () use ($keys, $mode, $agreements, $bookings, $messaging): array {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtextextended('borututor.bootstrap-owner', 0))");
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('borututor.access'))");
            $accounts = new DemoAccounts;
            $changes = [];
            $users = [];
            if ($mode === 'apply') {
                $this->callSilent(DatabaseSeeder::class);
            }
            foreach ($keys as $key) {
                $existing = $accounts->existing($key);
                if ($mode === 'remove') {
                    if ($existing) {
                        $accounts->remove($key, $existing);
                    }
                    $changes[$key] = $existing ? 'Removed' : 'Absent';

                    continue;
                }
                if ($existing) {
                    $users[$key] = $existing;
                    $changes[$key] = 'Kept';

                    continue;
                }
                if ($mode === 'dry-run') {
                    $changes[$key] = 'Would add';

                    continue;
                }
                $user = $users[$key] = $accounts->create($key);
                if ($user->category === AccountCategory::Staff && $key !== 'staff') {
                    app(DemoReviewers::class)->assign($key, $users['owner'], $user);
                } elseif ($user->category === AccountCategory::Member) {
                    app(DemoProfiles::class)->create($key, $user, $users);
                }
                $changes[$key] = 'Added';
            }
            if ($mode === 'apply' && isset($users['guardian'])) {
                app(DemoParticipation::class)->create($users);
            }
            if ($mode !== 'remove' && count($keys) === count(DemoScenarios::NAMES)) {
                $changes['marketplace'] = app(DemoRequests::class)->create($users, $mode === 'dry-run');
            }
            if (($agreements || $bookings) && $mode !== 'remove') {
                $changes['agreements'] = app(DemoAgreements::class)->create($users, $mode === 'dry-run');
            }
            if ($bookings && $mode !== 'remove') {
                $changes['bookings'] = app(DemoBookings::class)->create($users, $mode === 'dry-run');
            }
            if ($messaging && $mode !== 'remove') {
                $changes['messaging'] = app(DemoMessaging::class)->create($users, $mode === 'dry-run');
            }
            if (array_intersect($changes, ['Added', 'Removed'])) {
                $accounts->save();
            }

            return $changes;
        });
    }
}
