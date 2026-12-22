<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        // Check the write connection before RefreshDatabase can run migrate:fresh.
        if ($app->configurationIsCached()
            || ! $app->environment('testing')
            || $app->environmentFile() !== '.env.testing'
            || config('database.default') !== 'pgsql'
            || filled(config('database.connections.pgsql.url'))
            || config('database.connections.pgsql.database') !== 'borututor_test'
            || config('database.connections.pgsql.username') !== 'borututor_test'
            || DB::scalar("select current_database() = 'borututor_test' and current_user = 'borututor_test' and session_user = 'borututor_test'", [], false) !== true
        ) {
            throw new RuntimeException('Unsafe test database. Clear the configuration cache and check .env.testing. Tests require the borututor_test database and role.');
        }

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
