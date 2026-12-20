<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Models\SmsOutbox;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use SensitiveParameter;

final class LocalizedChallengeTest extends LocalizedTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** @return array<string, string> */
    private function registration(): array
    {
        return [
            'name' => 'Demo Member', 'mobile' => '0912345678', 'operation_id' => (string) Str::uuid(),
            'password' => UserFactory::password(), 'password_confirmation' => UserFactory::password(),
        ];
    }

    private function wrongCode(#[SensitiveParameter] string $code): string
    {
        return ($code[0] === '0' ? '1' : '0').substr($code, 1);
    }

    #[DataProvider('languages')]
    public function test_empty_registration_and_invalid_numbers_use_translated_field_names_and_errors(string $locale): void
    {
        $this->withUnencryptedCookie('locale', $locale);
        $errors = ['mobile' => $this->line($locale, 'auth.mobile')];
        foreach (['name', 'password', 'operation_id'] as $field) {
            $errors[$field] = $this->line($locale, 'validation.required', [
                'attribute' => __("validation.attributes.$field", [], $locale),
            ]);
        }
        $this->post(route('register.store'))->assertSessionHasErrors($errors);
        $this->post(route('register.store'), ['mobile' => 'invalid'] + $this->registration())
            ->assertSessionHasErrors(['mobile' => $errors['mobile']]);
        $this->assertDatabaseCount('users', 0);
        Queue::assertNothingPushed();
    }

    #[DataProvider('languages')]
    public function test_each_password_requirement_and_confirmation_has_a_localized_failure(string $locale): void
    {
        $this->withUnencryptedCookie('locale', $locale);
        $letters = Str::password(4, numbers: false, symbols: false);
        $cases = [
            [substr($letters, 0, 3).'Aa1!', 'min.string'],
            [strtolower($letters).'aa1!', 'password.mixed'],
            [strtoupper($letters).'AA1!', 'password.mixed'],
            [$letters.'Aab!', 'password.numbers'],
            [$letters.'Aa12', 'password.symbols'],
        ];
        foreach ($cases as $index => [$password, $rule]) {
            $expected = $this->line($locale, 'validation.'.$rule, [
                'attribute' => __('validation.attributes.password', [], $locale), 'min' => 8,
            ]);
            $this->post(route('register.store'), [
                'mobile' => '091200000'.$index, 'password' => $password, 'password_confirmation' => $password,
            ] + $this->registration())->assertSessionHasErrors(['password' => $expected])
                ->assertSessionMissingInput(['password', 'password_confirmation']);
        }
        $this->post(route('register.store'), ['password_confirmation' => Str::random()] + $this->registration())
            ->assertSessionHasErrors(['password' => $this->line($locale, 'validation.confirmed')]);
        $this->assertDatabaseCount('users', 0);
    }

    #[DataProvider('languages')]
    public function test_switch_during_signup_keeps_the_same_code_and_cannot_claim_a_verified_identity(string $locale): void
    {
        $this->withUnencryptedCookie('locale', $this->otherLanguage($locale))
            ->post(route('register.store'), $this->registration())->assertRedirectToRoute('verification.notice');
        $code = SmsOutbox::sole()->code;
        $this->postJson(route('language.update'), ['locale' => $locale])->assertOk();
        $this->assertGuest();
        $this->assertFalse(User::sole()->hasVerifiedMobile());
        $this->post(route('verification.verify'), ['code' => $code])->assertRedirectToRoute('dashboard');
        $member = User::sole();
        $this->assertAuthenticatedAs($member);
        $this->assertSame($locale, $member->locale);
        $this->assertTrue($member->hasVerifiedMobile());
        $this->post(route('logout'))->assertRedirect();
        $this->withUnencryptedCookie('locale', $locale)->post(route('register.store'), $this->registration())
            ->assertSessionHasErrors(['mobile' => $this->line($locale, 'mobile.unavailable')]);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('sms_outbox_messages', 1);
        $this->assertGuest();
    }

    #[DataProvider('languages')]
    public function test_attempts_carry_over_when_the_language_changes(string $locale): void
    {
        config(['mobile.max_attempts' => 2]);
        $this->withUnencryptedCookie('locale', $locale)->post(route('register.store'), $this->registration());
        $code = SmsOutbox::sole()->code;
        $wrong = $this->wrongCode($code);
        $this->post(route('verification.verify'), ['code' => 'bad'])
            ->assertSessionHasErrors(['code' => $this->line($locale, 'validation.digits', ['digits' => 6])]);
        $this->post(route('verification.verify'), ['code' => $wrong])
            ->assertSessionHasErrors(['code' => $this->line($locale, 'mobile.incorrect')])->assertSessionMissingInput('code');
        $other = $this->otherLanguage($locale);
        $this->postJson(route('language.update'), ['locale' => $other])->assertOk();
        $this->post(route('verification.verify'), ['code' => $wrong])
            ->assertSessionHasErrors(['code' => $this->line($other, 'mobile.exhausted')]);
        $this->postJson(route('language.update'), ['locale' => $locale])->assertOk();
        $this->post(route('verification.verify'), ['code' => $code])
            ->assertSessionHasErrors(['code' => $this->line($locale, 'mobile.exhausted')]);
        $this->assertGuest();
        $this->assertFalse(User::sole()->hasVerifiedMobile());
    }

    #[DataProvider('languages')]
    public function test_switching_language_cannot_bypass_resend_delay_or_extend_expiry(string $locale): void
    {
        $this->freezeSecond();
        $this->withUnencryptedCookie('locale', $this->otherLanguage($locale))
            ->post(route('register.store'), $this->registration());
        $this->travel(1)->second();
        $this->postJson(route('language.update'), ['locale' => $locale])->assertOk();
        $this->post(route('verification.send'), ['operation_id' => (string) Str::uuid()])
            ->assertSessionHasErrors(['code' => $this->line($locale, 'mobile.cooldown', [
                'seconds' => config('mobile.resend_seconds') - 1,
            ])]);
        $this->travel(config('mobile.ttl_minutes') * 60 - 1)->seconds();
        $this->post(route('verification.verify'), ['code' => SmsOutbox::sole()->code])
            ->assertSessionHasErrors(['code' => $this->line($locale, 'mobile.expired')]);
        $this->assertGuest();
    }

    #[DataProvider('languages')]
    public function test_recovery_errors_are_neutral_and_only_the_correct_code_grants_a_reset(string $locale): void
    {
        $member = User::factory()->create(['mobile' => '+251912345678', 'locale' => $this->otherLanguage($locale)]);
        $this->withUnencryptedCookie('locale', $locale);
        $error = $this->line($locale, 'mobile.recovery');
        foreach (['0712345678', $member->mobile] as $number) {
            $this->post(route('password.recover'), ['mobile' => $number, 'operation_id' => (string) Str::uuid()])
                ->assertRedirectToRoute('verification.notice');
            $code = SmsOutbox::first()?->code;
            $this->post(route('verification.verify'), ['code' => $code ? $this->wrongCode($code) : sprintf('%06d', random_int(0, 999999))])
                ->assertSessionHasErrors(['code' => $error])->assertSessionMissing('reset_grant');
        }
        $this->post(route('verification.verify'), ['code' => SmsOutbox::sole()->code])->assertRedirectToRoute('password.reset');
        $password = Str::random(16).'Aa1!';
        $this->post(route('password.update'), ['password' => $password, 'password_confirmation' => $password])
            ->assertRedirectToRoute('login');
        $this->assertTrue(Hash::check($password, $member->refresh()->password));
        $this->assertSame($this->otherLanguage($locale), $member->locale);
        $this->assertGuest();
    }

    #[DataProvider('languages')]
    public function test_replacement_requires_current_password_and_proof_in_the_members_language(string $locale): void
    {
        $member = User::factory()->create(['mobile' => '+251912345678', 'locale' => $locale]);
        $request = ['mobile' => '0712345678', 'operation_id' => (string) Str::uuid()];
        $this->actingAs($member)->post(route('mobile.store'), ['current_password' => Str::random()] + $request)
            ->assertSessionHasErrors(['current_password' => $this->line($locale, 'validation.current_password')]);
        $this->post(route('mobile.store'), ['current_password' => UserFactory::password()] + $request)
            ->assertRedirectToRoute('verification.notice');
        $code = SmsOutbox::sole()->code;
        $this->post(route('verification.verify'), ['code' => $this->wrongCode($code)])
            ->assertSessionHasErrors(['code' => $this->line($locale, 'mobile.incorrect')]);
        $this->assertSame('+251912345678', $member->refresh()->mobile);
        $this->post(route('verification.verify'), ['code' => $code])->assertRedirectToRoute('profile.edit');
        $this->assertSame('+251712345678', $member->refresh()->mobile);
        $this->assertSame($locale, $member->locale);
        $this->assertAuthenticatedAs($member);
    }
}
