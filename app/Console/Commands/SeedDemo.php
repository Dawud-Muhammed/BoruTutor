<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\Demo\DemoDatabaseSeeder;
use Database\Seeders\Demo\DemoEnvironment;
use Database\Seeders\Demo\DemoScenarios;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

final class SeedDemo extends Command
{
    protected $signature = 'borututor:demo-seed
        {--check : Validate the connection and environment without changes}
        {--list : List fictional examples without connecting to a database}
        {--agreements : Include isolated agreement examples and illustrative commercial settings}
        {--bookings : Include agreements, calendar examples and simulated scheduling outcomes}
        {--messaging : Include booking, conversation and protected attachment examples}
        {--scenario=* : Select a named example. Repeat for more examples}
        {--dry-run : Check which records would be added (default)}
        {--apply : Add selected examples and their dependencies, or all examples}
        {--remove : Remove only named unused examples, preserving any linked data}';

    protected $description = 'Explore fictional accounts in the local isolated borututor_test environment';

    public function handle(DemoDatabaseSeeder $seeder): int
    {
        $modes = array_values(array_filter(['check', 'list', 'dry-run', 'apply', 'remove'], fn ($option) => $this->option($option)));
        if (count($modes) > 1) {
            $this->error('Choose one operation.');

            return self::FAILURE;
        }
        $mode = $modes[0] ?? 'dry-run';
        if ($mode === 'list') {
            foreach (DemoScenarios::NAMES as $key => $name) {
                $this->line($key.' · '.DemoScenarios::category($key)->name.' · '.$name);
            }

            return self::SUCCESS;
        }

        try {
            if ($mode === 'check') {
                DemoEnvironment::credentialsPath();
                $this->info('Verified local borututor_test database and role.');

                return self::SUCCESS;
            }
            $selection = array_values($this->option('scenario'));
            if (in_array(null, $selection, true)) {
                throw new DomainException('Each --scenario needs a name.');
            }
            $messaging = (bool) $this->option('messaging');
            $bookings = $messaging || (bool) $this->option('bookings');
            $agreements = $bookings || (bool) $this->option('agreements');
            if ($agreements && ($selection || $mode === 'remove')) {
                throw new DomainException('The agreement walkthrough requires the full demo catalogue.');
            }
            $changes = $seeder->run($selection, $mode, $agreements, $bookings, $messaging);
            foreach ($changes as $key => $status) {
                $this->line($key.' · '.$status);
            }
            if ($mode === 'apply') {
                $this->info('Private test credentials saved in '.DemoEnvironment::credentialsPath());
            }
        } catch (DomainException $failure) {
            $this->error($failure->getMessage());

            return self::FAILURE;
        } catch (Throwable $failure) {
            // Database exceptions can include full rows, including sensitive account information.
            $this->error('Demo operation failed. Check the isolated test migrations, media path and existing fixtures. '.get_debug_type($failure));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
