<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Contracts\SmsSender;
use App\Enums\SmsDelivery;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Support\Localization\Languages;
use Database\Factories\UserFactory;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use SensitiveParameter;

final class LocalizedSmsTest extends LocalizedTestCase
{
    #[DataProvider('languages')]
    public function test_every_queued_purpose_keeps_its_original_locale_destination_and_code_after_a_switch(string $locale): void
    {
        $legacy = User::factory()->create(['mobile' => null, 'mobile_verified_at' => null]);
        $recovery = User::factory()->create(['mobile' => '+251911000003', 'locale' => $this->otherLanguage($locale)]);
        $member = User::factory()->create(['mobile' => '+251911000004', 'locale' => $locale]);
        $password = UserFactory::password();
        $this->withUnencryptedCookie('locale', $locale);
        $this->post(route('register.store'), [
            'mobile' => '0911000001', 'operation_id' => (string) Str::uuid(), 'name' => 'Demo Member',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirectToRoute('verification.notice');
        $this->post(route('legacy.store'), [
            'mobile' => '0911000002', 'operation_id' => (string) Str::uuid(), 'email' => $legacy->email, 'password' => $password,
        ])->assertRedirectToRoute('verification.notice');
        $this->post(route('password.recover'), ['mobile' => $recovery->mobile, 'operation_id' => (string) Str::uuid()])
            ->assertRedirectToRoute('verification.notice');
        $this->actingAs($member)->post(route('mobile.store'), [
            'mobile' => '0711000005', 'operation_id' => (string) Str::uuid(), 'current_password' => $password,
        ])->assertRedirectToRoute('verification.notice');
        $this->postJson(route('language.update'), ['locale' => $this->otherLanguage($locale)])->assertOk();

        $this->deliver([
            [$locale, 'registration', '+251911000001'],
            [$locale, 'legacy', '+251911000002'],
            [$locale, 'recovery', $recovery->mobile],
            [$locale, 'change', '+251711000005'],
        ]);
    }

    public function test_a_restarted_worker_retries_an_abandoned_job_and_isolates_consecutive_languages(): void
    {
        $expected = [];
        foreach (array_keys(Languages::SUPPORTED) as $index => $locale) {
            $mobile = '+25191100000'.$index;
            $this->withUnencryptedCookie('locale', $locale)->post(route('register.store'), [
                'mobile' => $mobile, 'operation_id' => (string) Str::uuid(), 'name' => 'Demo Member',
                'password' => UserFactory::password(), 'password_confirmation' => UserFactory::password(),
            ])->assertRedirectToRoute('verification.notice');
            $expected[] = [$locale, 'registration', $mobile];
        }
        $worker = app('queue.worker');
        $this->assertNotNull(Queue::connection('database')->pop());
        $this->travel(config('queue.connections.database.retry_after') + 1)->seconds();
        app()->forgetInstance('queue.worker');
        $this->assertNotSame($worker, app('queue.worker'));
        $this->deliver($expected);
    }

    /** @param list<array{string, string, string}> $expected */
    private function deliver(array $expected): void
    {
        $messages = SmsOutbox::orderBy('challenge_id')->get();
        $this->assertCount(count($expected), $messages);
        $this->assertDatabaseCount('jobs', count($expected));
        $deliveries = [];
        foreach ($expected as $index => [$locale, $purpose, $mobile]) {
            $message = $messages[$index];
            $this->assertSame($locale, $message->locale);
            $this->assertTrue(preg_match('/^[0-9]{6}$/D', $message->code) === 1);
            $template = $this->line($locale, 'sms.'.$purpose);
            $this->assertSame(1, substr_count($template, ':code'));
            $deliveries[$message->id] = [$mobile, str_replace(':code', $message->code, $template)];
        }

        // A failed comparison must not print a destination or a one-time code.
        $this->mock(SmsSender::class)->shouldReceive('send')->times(count($expected))
            ->andReturnUsing(static function (string $id, #[SensitiveParameter] string $to, #[SensitiveParameter] string $body) use ($deliveries): SmsDelivery {
                return ($deliveries[$id] ?? null) === [$to, $body] ? SmsDelivery::Delivered : SmsDelivery::Failed;
            });
        $ambient = $this->otherLanguage($expected[0][0]);
        app()->setLocale($ambient);
        $worker = app('queue.worker');
        foreach ($messages as $message) {
            $worker->runNextJob('database', config('queue.connections.database.queue'), new WorkerOptions(sleep: 0));
            $this->assertSame($ambient, app()->getLocale());
            $this->assertSame('delivered', $message->refresh()->status);
            $this->assertTrue($message->code === null, 'A delivered SMS retained its verification code.');
        }
        $this->assertDatabaseCount('jobs', 0);
    }
}
