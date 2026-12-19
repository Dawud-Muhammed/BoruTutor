<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Actions\Auth\RegisterMember;
use App\Actions\Auth\RequestMobileChange;
use App\Actions\Auth\RequestPasswordRecovery;
use App\Actions\Auth\SendChallengeSms;
use App\Contracts\SmsSender;
use App\Enums\SmsDelivery;
use App\Jobs\DeliverChallengeSms;
use App\Models\SmsOutbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class OutboxTest extends TestCase
{
    use RefreshDatabase;

    private function register(): SmsOutbox
    {
        $id = app(RegisterMember::class)->execute(
            'ሰላም', '0912345678', Str::password(), Str::random(40), (string) Str::uuid(),
        );

        return SmsOutbox::where('challenge_id', $id)->sole();
    }

    public function test_real_database_queue_waits_for_the_outermost_commit(): void
    {
        DB::beginTransaction();
        try {
            $this->register();
            $this->assertDatabaseCount('sms_outbox_messages', 1);
            $this->assertDatabaseCount('jobs', 0);
        } finally {
            DB::rollBack();
        }

        $this->assertDatabaseCount('jobs', 0);
        foreach (['users', 'auth_commands', 'auth_challenges', 'sms_outbox_messages', 'security_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_database_job_contains_only_an_encrypted_reference_to_the_effect(): void
    {
        $message = $this->register();
        $this->assertDatabaseCount('jobs', 1);
        $payload = json_decode(DB::table('jobs')->value('payload'), true, flags: JSON_THROW_ON_ERROR);
        $command = Crypt::decrypt($payload['data']['command']);
        $this->assertStringContainsString($message->id, $command);
        $this->assertStringNotContainsString($message->challenge->destination, $command);
        $this->assertFalse(str_contains($command, '"'.$message->code.'"'));
        $this->assertTrue($message->getRawOriginal('code') !== $message->code);
        $this->assertArrayNotHasKey('code', $message->toArray());
    }

    public function test_recovery_after_lost_job_and_duplicate_delivery(): void
    {
        Event::listen(JobQueueing::class, static function (): void {
            throw new RuntimeException('Simulated queue interruption');
        });
        $requestId = (string) Str::uuid();
        request()->attributes->set('request_id', $requestId);
        $message = $this->register();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame('pending', $message->status);
        $this->assertDatabaseHas('security_events', ['event' => 'sms.dispatch_failed', 'request_id' => $requestId]);

        Queue::fake();
        $this->artisan('sms:recover')->assertSuccessful();
        Queue::assertPushed(DeliverChallengeSms::class, fn ($job) => $job->outboxId === $message->id);
        $this->mock(SmsSender::class)->shouldReceive('send')->once()
            ->with($message->id, '+251912345678', 'BoruTutor sign-up code: '.$message->code.'. Do not share it.')
            ->andReturn(SmsDelivery::Delivered);

        $job = new DeliverChallengeSms($message->id);
        $job->handle(app(SendChallengeSms::class));
        $job->handle(app(SendChallengeSms::class));
        $this->assertSame('delivered', $message->refresh()->status);
        $this->assertNull($message->code);
        $this->assertDatabaseHas('security_events', ['event' => 'sms.delivered', 'request_id' => $requestId]);
        $this->artisan('sms:recover')->assertSuccessful();
        Queue::assertPushed(DeliverChallengeSms::class, 1);
    }

    public function test_interrupted_claim_becomes_dispatchable_after_lease_expires(): void
    {
        Queue::fake();
        $message = $this->register();
        $message->status = 'sending';
        $message->save();
        $this->mock(SmsSender::class)->shouldReceive('send')->once()->andReturn(SmsDelivery::Delivered);
        $action = app(SendChallengeSms::class);
        $action->execute($message->id);
        $this->assertSame('sending', $message->refresh()->status);
        $this->travel(2)->minutes();
        $this->artisan('sms:recover --stale')->assertSuccessful();
        Queue::assertPushed(DeliverChallengeSms::class, 2);
        $action->execute($message->id);
        $this->assertSame('delivered', $message->refresh()->status);
    }

    public function test_sender_checks_supersession_expiry_and_member_eligibility_before_delivery(): void
    {
        Queue::fake();
        $this->mock(SmsSender::class)->shouldNotReceive('send');
        $first = $this->register();
        $this->travel(config('mobile.resend_seconds') + 1)->seconds();
        $second = $this->register();
        $this->assertNull($first->refresh()->code);
        $this->travel(config('mobile.ttl_minutes') + 1)->minutes();
        app(SendChallengeSms::class)->execute($second->id);
        $this->assertSame('suppressed', $second->refresh()->status);

        $third = $this->register();
        $third->challenge->user->forceFill(['suspended_at' => now()])->save();
        foreach ([$first, $second, $third] as $message) {
            app(SendChallengeSms::class)->execute($message->id);
            $this->assertSame('suppressed', $message->refresh()->status);
            $this->assertNull($message->code);
        }
    }

    public function test_worker_uses_original_locale_purpose_and_intended_destination(): void
    {
        Queue::fake();
        $user = User::factory()->create(['mobile' => '+251912345678']);
        app()->setLocale('am');
        $id = app(RequestPasswordRecovery::class)->execute($user->mobile, Str::random(40), (string) Str::uuid());
        $recovery = SmsOutbox::where('challenge_id', $id)->sole();
        app()->setLocale('en');
        $id = app(RequestMobileChange::class)->execute($user, '0712345678', Str::random(40), (string) Str::uuid());
        $change = SmsOutbox::where('challenge_id', $id)->sole();

        $sender = $this->mock(SmsSender::class);
        $sender->shouldReceive('send')->once()->withArgs(fn ($id, $to, $body) => $id === $recovery->id
            && $to === '+251912345678' && str_contains($body, 'የይለፍ ቃል') && str_contains($body, $recovery->code))
            ->andReturn(SmsDelivery::Delivered);
        $sender->shouldReceive('send')->once()->withArgs(fn ($id, $to, $body) => $id === $change->id
            && $to === '+251712345678' && str_contains($body, 'mobile change') && str_contains($body, $change->code))
            ->andReturn(SmsDelivery::Delivered);

        foreach ([$recovery, $change] as $message) {
            app(SendChallengeSms::class)->execute($message->id);
            $this->assertSame('delivered', $message->refresh()->status);
        }
    }

    public function test_no_transport_is_a_definite_failure_and_does_not_fall_back_to_email(): void
    {
        Queue::fake();
        Notification::fake();
        $message = $this->register();
        app(SendChallengeSms::class)->execute($message->id);
        Notification::assertNothingSent();
        $this->assertSame('failed', $message->refresh()->status);
        $this->assertNull($message->code);
        $this->assertDatabaseHas('security_events', ['event' => 'sms.failed']);
    }

    public function test_uncertain_delivery_does_not_log_the_transport_exception_or_retry_the_secret(): void
    {
        Queue::fake();
        $message = $this->register();
        $this->mock(SmsSender::class)->shouldReceive('send')->once()
            ->andThrow(new RuntimeException('Sensitive provider response '.$message->code));
        app(SendChallengeSms::class)->execute($message->id);
        $this->assertSame('uncertain', $message->refresh()->status);
        $this->assertNull($message->code);
        $this->assertDatabaseHas('security_events', ['event' => 'sms.uncertain']);
        $this->assertDatabaseCount('failed_jobs', 0);
        app(SendChallengeSms::class)->execute($message->id);
    }
}
