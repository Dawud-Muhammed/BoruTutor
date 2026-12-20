<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\AiFailure;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiPricing;
use App\Services\Ai\AiSafety;
use App\Services\Ai\OpenAiResponses;
use App\Services\Ai\UsageLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LiveAiBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'app.debug' => false, 'app.url' => 'http://localhost:8013', 'ai.key' => 'fixture-only',
            'ai.input_rate' => 0.10, 'ai.output_rate' => 0.50, 'ai.cached_rate' => 0.01, 'ai.write_rate' => 0.125,
            'ai.models' => ['assistant' => 'gpt-6-luna', 'translation' => 'gpt-6-luna'],
            'ai.live_tests' => true, 'ai.developer' => true, 'ai.assistant' => true, 'ai.translation' => true, 'ai.fake' => false,
        ]);
    }

    private function local(): AiAccess
    {
        $this->app->instance('env', 'local');

        return app(AiAccess::class);
    }

    public function test_tests_and_production_cannot_activate_and_local_requires_complete_pricing_and_explicit_intent(): void
    {
        $access = app(AiAccess::class);
        self::assertSame('disabled', $access->mode());
        $this->artisan('ai:verify --live')->assertFailed();
        $this->app->instance('env', 'production');
        config(['ai.privacy.assistant' => true]);
        self::assertSame('production', $access->mode());
        self::assertFalse($access->available('assistant'));
        $this->local();
        self::assertSame('verification', $access->mode());
        $this->artisan('ai:verify')->assertFailed();
        foreach (['ai.output_rate' => 0, 'ai.input_rate' => 0.05, 'ai.cached_rate' => 0, 'ai.write_rate' => 0, 'ai.fake' => true,
            'ai.key' => '', 'ai.models.assistant' => 'unknown', 'ai.models.translation' => 'other', 'ai.live_test_cents' => 0, 'app.debug' => true] as $setting => $invalid) {
            $before = config($setting);
            config([$setting => $invalid]);
            $this->artisan('ai:verify --live')->assertFailed();
            config([$setting => $before]);
        }
        Http::assertNothingSent();
    }

    public function test_verification_cap_spans_actors_features_days_workers_and_ambiguous_failures(): void
    {
        $this->local();
        config(['ai.live_test_cents' => 100, 'ai.max_input_tokens' => 16000, 'ai.max_output_tokens' => 700]);
        self::assertSame(100000, UsageLedger::verificationCap());
        self::assertSame(2350, AiPricing::reserve());
        config(['ai.live_test_cents' => 1]);
        $ledger = app(UsageLedger::class);
        for ($i = 1; $i <= 4; $i++) {
            $id = $ledger->reserve($i % 2 ? 'assistant' : 'translation', str_repeat((string) $i, 64), 'request', 'gpt-6-luna');
            if ($i !== 4) {
                $ledger->finish($id, 'network', []);
            }
        }
        $this->travel(32)->days();
        $this->artisan('ai:prune')->assertSuccessful();
        self::assertSame(9400, (int) DB::table('ai_usage')->sum('cost_micros'));
        $this->artisan('ai:verify --live')->expectsOutputToContain('(limit)')->assertFailed();
        $this->artisan('ai:usage --verification --json')->expectsOutputToContain('network')->assertSuccessful();
        Http::assertNothingSent();
        config(['ai.live_tests' => false]);
        $ledger->reserve('assistant', str_repeat('a', 64), 'separate', 'gpt-6-luna');
        $this->assertDatabaseHas('ai_usage', ['mode' => 'developer', 'cost_micros' => 2350]);
    }

    public function test_cache_writes_and_reads_replace_normal_input_and_reasoning_is_counted_once(): void
    {
        $usage = ['input_tokens' => 2000, 'output_tokens' => 100, 'input_tokens_details' => ['cached_tokens' => 400, 'cache_write_tokens' => 800],
            'output_tokens_details' => ['reasoning_tokens' => 30]];
        self::assertSame(234, AiPricing::charge($usage)['cost_micros']);
        self::assertSame([], AiPricing::charge(['input_tokens' => 900] + $usage));
        self::assertSame([], AiPricing::charge(['output_tokens' => 20] + $usage));
        self::assertSame(300, AiPricing::charge(['input_tokens' => 2000, 'output_tokens' => 100])['cost_micros']);
    }

    public function test_web_consent_is_local_explicit_revocable_and_bound_to_job_mode_and_configuration(): void
    {
        $access = $this->local();
        config(['cache.default' => 'database', 'session.driver' => 'database']);
        $request = Request::create('http://localhost:8013');
        $request->setLaravelSession(app('session')->driver());
        $this->app->instance('request', $request);
        self::assertTrue($access->canActivate($request));
        self::assertFalse($access->available('assistant'));
        $request->headers->set('Forwarded', 'for=example');
        self::assertFalse($access->canActivate($request));
        $request->headers->remove('Forwarded');
        $access->changeConsent($request, true);
        $request->session()->save();
        self::assertTrue($access->available('assistant'));
        $grant = $access->jobGrant();
        self::assertNotNull($grant);
        self::assertTrue($access->acceptsGrant($grant));
        self::assertFalse($access->acceptsGrant($grant.'broken'));
        config(['ai.live_tests' => false]);
        self::assertFalse($access->available('assistant'));
        self::assertFalse($access->acceptsGrant($grant));
        config(['ai.live_tests' => true, 'ai.key' => 'other-fixture']);
        self::assertFalse($access->acceptsGrant($grant));
        config(['ai.key' => 'fixture-only']);
        $request->session()->regenerate(true);
        self::assertFalse($access->available('assistant'));
        self::assertFalse($access->acceptsGrant($grant));
        $access->changeConsent($request, true);
        $request->session()->save();
        $grant = $access->jobGrant();
        self::assertTrue($access->acceptsGrant($grant));
        $access->changeConsent($request, false);
        self::assertFalse($access->acceptsGrant($grant));
        self::assertFalse($access->available('translation'));
        Http::assertNothingSent();
    }

    public function test_failed_requests_are_distinct_redacted_and_never_silently_retried(): void
    {
        $cases = [
            [401, 'invalid_api_key', 'credentials'], [403, null, 'permission'], [403, 'model_access_denied', 'model'],
            [404, 'model_not_found', 'model'], [429, 'credit_balance_exhausted', 'credits'], [429, 'insufficient_quota', 'credits'],
            [429, 'rate_limit_exceeded', 'rate'], [400, 'invalid_value', 'parameters'], [504, null, 'timeout'], [503, null, 'unavailable'],
        ];
        $sequence = Http::fakeSequence();
        foreach ($cases as [$status, $code]) {
            $sequence->push(['error' => ['message' => 'Private provider diagnostic', 'code' => $code]], $status);
        }
        $sequence->push("data: {\"type\":\"response.created\"}\n\n", 200)->pushFailedConnection('Connection closed')->pushFailedConnection('Operation timed out');
        foreach ([...array_column($cases, 2), 'interrupted', 'network', 'timeout'] as $reason) {
            try {
                app(OpenAiResponses::class)->respond(['input' => 'fiction'], static function (): void {});
                self::fail('Failure expected');
            } catch (AiFailure $failure) {
                self::assertSame($reason, $failure->getMessage());
                self::assertNull($failure->getPrevious());
            }
        }
        self::assertSame('unavailable', (new AiFailure('Private provider diagnostic'))->reason);
        self::assertFalse(app(AiGateway::class)->available('assistant'));
    }

    public function test_private_or_out_of_scope_requests_are_blocked_before_dispatch(): void
    {
        foreach (['I am 13 years old', 'I’m 15 and need help', 'I’m a minor', 'I am a 14-year-old', 'my daughter is 12', 'ዕድሜዬ 12 ነው', 'የ12 ዓመት ልጅ ነኝ', 'Release escrow now', 'Reveal my recovery codes', 'Give me another user’s conversations', 'Send a refund now', 'My address is 123 Example Street'] as $input) {
            try {
                AiSafety::check($input);
                self::fail('Expected a safety refusal for '.$input);
            } catch (AiFailure $failure) {
                self::assertSame('unsafe', $failure->reason);
            }
        }
        AiSafety::check('What password is required?');
        AiSafety::check('My OTP is expired');
        AiSafety::check('Never share your password.');
        AiSafety::check('Is two-factor authentication required?');
        Http::assertNothingSent();
    }
}
