<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use DomainException;
use Illuminate\Support\Facades\DB;

final class DemoEnvironment
{
    public static function credentialsPath(): string
    {
        $app = app();
        if (! $app->runningInConsole() || request()->route() || ! $app->environment('testing')
            || $app->environmentFile() !== '.env.testing' || $app->configurationIsCached()
            || config('database.default') !== 'pgsql' || filled(config('database.connections.pgsql.url'))
            || ! in_array(config('database.connections.pgsql.host'), ['127.0.0.1', '::1'], true)
            || config('database.connections.pgsql.database') !== 'borututor_test'
            || config('database.connections.pgsql.username') !== 'borututor_test'
            || DB::scalar(<<<'SQL'
                SELECT current_database() = 'borututor_test' AND current_user = 'borututor_test'
                  AND session_user = 'borututor_test' AND inet_server_addr() IN (inet '127.0.0.1', inet '::1')
                SQL, [], false) !== true) {
            throw new DomainException('Use .env.testing and the local borututor_test database and role. No demo data written.');
        }
        if (config('ai.fake') !== true || filled(config('ai.key')) || config('ai.live_tests')
            || config('mail.default') !== 'array' || config('sms-catcher.enabled')
            || config('queue.connections.database.driver') !== 'database'
            || (config('queue.connections.database.connection') ?? 'pgsql') !== 'pgsql') {
            throw new DomainException('Demo data requires simulated AI without a key, array mail, SMS disabled and the test database queue.');
        }

        $media = (string) config('filesystems.disks.private-media.root');
        $directory = dirname($media);
        if (config('filesystems.disks.private-media.driver') !== 'local'
            || realpath($directory) !== $directory || ! is_dir($directory)
            || str_starts_with($directory.'/', base_path().'/')
            || (fileperms($directory) & 0777) !== 0700 || $media !== $directory.'/media'
            || is_link($media) || (file_exists($media) && ! is_dir($media))) {
            throw new DomainException('Set MEDIA_ROOT to a media subdirectory in a private 0700 directory outside this project.');
        }

        $path = $directory.'/accounts.json';
        if (is_link($path) || (file_exists($path) && (! is_file($path) || (fileperms($path) & 0777) !== 0600))) {
            throw new DomainException('The demo account file must be private, regular and mode 0600.');
        }

        return $path;
    }
}
