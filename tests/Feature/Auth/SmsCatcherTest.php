<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Contracts\SmsSender;
use App\Enums\SmsDelivery;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use SmsCatcher\SmsCatcherServiceProvider;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SmsCatcherTest extends TestCase
{
    private Kernel $kernel;

    private string $inbox;

    private string $password;

    /** Boot the actual provider in isolation. This process has no database driver configured. */
    private function boot(string $environment, bool $enabled = true, ?string $password = null): void
    {
        $this->inbox = 'phpunit-'.Str::random(24);
        $this->password = $password ?? Str::random(48);
        foreach ([
            'APP_ENV' => $environment,
            'APP_DEBUG' => 'false',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'DB_CONNECTION' => 'disabled-for-inbox-tests',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'SMS_CATCHER_ENABLED' => $enabled ? 'true' : 'false',
            'SMS_CATCHER_PASSWORD' => $this->password,
            'SMS_CATCHER_INBOX' => $this->inbox,
        ] as $key => $value) {
            $_SERVER[$key] = $_ENV[$key] = $value;
        }

        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        $app->loadEnvironmentFrom('.env.testing');
        $this->assertFalse($app->configurationIsCached());
        $this->kernel = $app->make(Kernel::class);
    }

    protected function tearDown(): void
    {
        if (isset($this->inbox)) {
            File::deleteDirectory(storage_path('app/sms-catcher/'.$this->inbox));
        }

        parent::tearDown();
    }

    /** @param array<string,string> $server */
    private function visit(string $suffix = '', array $server = [], bool $authenticated = true): Response
    {
        if ($authenticated) {
            $server += ['PHP_AUTH_USER' => 'developer', 'PHP_AUTH_PW' => $this->password];
        }

        return $this->kernel->handle(Request::create('http://localhost/sms-catcher'.$suffix, server: $server));
    }

    public function test_real_inbox_is_private_encrypted_and_deduplicates_an_interrupted_capture(): void
    {
        $this->boot('local');
        $this->assertSame(401, $this->visit(authenticated: false)->getStatusCode());
        $this->assertTrue(app()->providerIsLoaded(SmsCatcherServiceProvider::class));
        $this->assertSame(401, $this->visit('/api/messages', ['PHP_AUTH_PW' => Str::random(30)])->getStatusCode());
        $this->assertSame(404, $this->visit('/api/messages', ['REMOTE_ADDR' => '192.0.2.1'])->getStatusCode());
        $this->assertSame(404, $this->visit('/api/messages', ['HTTP_X_FORWARDED_FOR' => '192.0.2.1'])->getStatusCode());

        $id = (string) Str::uuid();
        $body = Str::random(32);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->assertSame(SmsDelivery::Delivered, app(SmsSender::class)->send($id, '+251912345678', $body));
        }

        $path = storage_path('app/sms-catcher/'.$this->inbox.'/messages.enc');
        $this->assertSame(0600, fileperms($path) & 0777);
        $this->assertSame(0700, fileperms(dirname($path)) & 0777);
        $this->assertFalse(str_contains(File::get($path), $body));
        $response = $this->visit();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue(str_contains($response->getContent(), $body));
        $messages = json_decode($this->visit('/api/messages')->getContent(), true, flags: JSON_THROW_ON_ERROR)['messages'];
        $this->assertCount(1, $messages);
        $this->assertSame('+251912345678', $messages[0]['to']);
        $this->assertSame($body, $messages[0]['body']);
        $this->assertSame(200, $this->visit('/messages/'.$id)->getStatusCode());

        $this->assertSame(0, Artisan::call('sms:clear'));
        $this->assertSame('{"messages":[]}', $this->visit('/api/messages')->getContent());
    }

    public function test_production_does_not_expose_routes_even_with_explicit_enablement(): void
    {
        $this->boot('production');
        $this->assertSame(404, $this->visit()->getStatusCode());
        $this->assertSame(404, $this->visit('/api/messages')->getStatusCode());
        $this->assertFalse(app()->providerIsLoaded(SmsCatcherServiceProvider::class));
        $this->assertSame(SmsDelivery::Failed, app(SmsSender::class)->send((string) Str::uuid(), '+251912345678', Str::random()));
    }

    public function test_disabled_local_configuration_does_not_expose_the_inbox(): void
    {
        $this->boot('local', false);
        $this->assertSame(404, $this->visit()->getStatusCode());
        $this->assertFalse(app()->providerIsLoaded(SmsCatcherServiceProvider::class));
    }

    public function test_missing_local_password_does_not_expose_the_inbox(): void
    {
        $this->boot('local', password: '');
        $this->assertSame(404, $this->visit()->getStatusCode());
        $this->assertFalse(app()->providerIsLoaded(SmsCatcherServiceProvider::class));
    }
}
