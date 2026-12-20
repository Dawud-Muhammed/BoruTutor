<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Enums\AccountCategory;
use App\Enums\ReviewPermission;
use App\Models\User;
use App\Services\Ai\AiAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

final class AccessDemo extends Command
{
    protected $signature = 'borututor:access-demo {operation}';

    protected $hidden = true;

    private const PEOPLE = [
        'member' => ['Demo Member', AccountCategory::Member],
        'a' => ['Staff A', AccountCategory::Staff],
        'b' => ['Staff B', AccountCategory::Staff],
        'owner' => ['Platform Owner', AccountCategory::Owner],
    ];

    public function handle(): int
    {
        $operation = $this->argument('operation');
        if (! $this->eligible() || ! in_array($operation, ['check', 'ready', 'seed', 'fixture', 'credentials'], true)
            || ($operation === 'fixture' && (getenv('BORUTUTOR_BROWSER') !== 'phase2' || stream_isatty(STDOUT)))
            || ($operation === 'credentials' && ! stream_isatty(STDOUT))) {
            $this->error('Use scripts/access-demo.sh with the isolated local test database and a private terminal.');

            return self::FAILURE;
        }
        if ($operation === 'check') {
            return self::SUCCESS;
        }

        $file = storage_path('app/access-demo/accounts.enc');
        if ($operation === 'seed') {
            DB::transaction(function () use ($file): void {
                DB::selectOne("SELECT pg_advisory_xact_lock(hashtextextended('borututor.demo', 0))");
                if (User::query()->exists() || DB::table('roles')->exists() || DB::table('review_records')->exists()) {
                    throw new \LogicException('Demo preparation requires an empty test database.');
                }
                File::replace($file, Crypt::encryptString(json_encode($this->seed(), JSON_THROW_ON_ERROR)), 0600);
            });

            return self::SUCCESS;
        }

        try {
            $accounts = $this->accounts($file);
        } catch (Throwable) {
            $this->error('The private demo no longer matches the test database. Run bash scripts/access-demo.sh prepare.');

            return self::FAILURE;
        }
        if ($operation === 'fixture') {
            $this->line(json_encode($accounts, JSON_THROW_ON_ERROR));
        } elseif ($operation === 'credentials') {
            $this->line('Keep this terminal private. Codes refresh every 30 seconds and can only be used once.');
            foreach ($accounts as $key => $row) {
                $this->line(implode('   ', [self::PEOPLE[$key][0], $row['mobile'], $row['password'], $row['code'] ?? '']));
            }
            $this->line('SMS Catcher   developer   '.getenv('SMS_CATCHER_PASSWORD'));
        }

        return self::SUCCESS;
    }

    private function eligible(): bool
    {
        return PHP_SAPI === 'cli' && getenv('BORUTUTOR_ACCESS_DEMO') === 'phase2'
            && app()->isLocal() && ! app()->configurationIsCached() && ! config('app.debug')
            && config('app.url') === 'http://localhost:8015' && config('sms-catcher.enabled') === true
            && str_starts_with((string) getenv('SMS_CATCHER_INBOX'), 'access-')
            && app(AiAccess::class)->mode() === 'demo' && blank(config('ai.key'))
            && config('database.default') === 'pgsql' && blank(config('database.connections.pgsql.url'))
            && config('database.connections.pgsql.host') === '127.0.0.1'
            && (int) config('database.connections.pgsql.port') === 55433
            && config('database.connections.pgsql.database') === 'borututor_test'
            && config('database.connections.pgsql.username') === 'borututor_test'
            && DB::scalar(<<<'SQL'
                SELECT current_database() = 'borututor_test' AND current_user = 'borututor_test'
                    AND inet_server_port() = 55433 AND inet_server_addr() = '127.0.0.1'::inet
                    AND current_schema() = 'public'
                SQL, [], false) === true;
    }

    /** @return array<string,array{id:int,mobile:string,password:string}> */
    private function seed(): array
    {
        $prefix = '+2519'.random_int(1000000, 9999999);
        $accounts = $people = [];
        foreach (self::PEOPLE as $key => [$name,$category]) {
            $password = Str::random(28).'aA1!';
            $user = new User;
            $user->name = $name;
            $user->mobile = $prefix.count($accounts);
            $user->mobile_verified_at = now();
            $user->category = $category;
            $user->password = $password;
            $user->save();
            if ($user->isPrivileged()) {
                app(EnableTwoFactorAuthentication::class)($user);
                $user->two_factor_confirmed_at = now();
                $user->save();
            }
            $accounts[$key] = ['id' => $user->id, 'mobile' => $user->mobile, 'password' => $password];
            $people[$key] = $user;
        }

        if (! isset($people['member'], $people['owner'], $people['b'])) {
            throw new \LogicException('Missing participants for sample reviews.');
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

        return $accounts;
    }

    /** @return array<string,array{id:int,mobile:string,password:string,code?:string}> */
    private function accounts(string $file): array
    {
        $accounts = json_decode(Crypt::decryptString(File::get($file)), true, flags: JSON_THROW_ON_ERROR);
        foreach (self::PEOPLE as $key => [, $category]) {
            $row = $accounts[$key];
            $user = User::whereKey($row['id'])->where('mobile', $row['mobile'])->where('category', $category)->firstOrFail();
            if ($user->isPrivileged()) {
                $accounts[$key]['code'] = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
            }
        }

        return $accounts;
    }
}
