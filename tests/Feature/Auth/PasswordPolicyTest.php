<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\SmsOutbox;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_accepts_exactly_eight_characters_and_preserves_spaces(): void
    {
        Queue::fake();
        $password = ' '.Str::random(2).'Aa2! ';
        $this->post(route('register.store'), [
            'name' => 'Demo Member',
            'mobile' => '0912345678',
            'operation_id' => (string) Str::uuid(),
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('verification.notice');

        $this->assertTrue(Hash::check($password, User::sole()->password));
    }

    public function test_registration_requires_all_character_classes_and_respects_the_byte_limit(): void
    {
        Queue::fake();
        $letters = Str::password(4, numbers: false, symbols: false);
        $invalid = [
            substr($letters, 0, 3).'Aa1!',
            strtolower($letters).'aa1!',
            strtoupper($letters).'AA1!',
            $letters.'Aab!',
            $letters.'Aa12',
            $letters.'Aa 1',
            $letters."Aa\u{00a0}1",
            $letters."Aa1!\0",
            $letters.'Aa1!'.str_repeat('ሀ', 22),
        ];
        foreach ($invalid as $i => $password) {
            $this->post(route('register.store'), [
                'name' => 'Demo Member',
                'mobile' => '091234567'.$i,
                'operation_id' => (string) Str::uuid(),
                'password' => $password,
                'password_confirmation' => $password,
            ])->assertSessionHasErrors('password');
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_recovery_accepts_eight_characters_with_unicode_letters_and_symbols(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->post(route('password.recover'), ['mobile' => $user->mobile, 'operation_id' => (string) Str::uuid()])
            ->assertRedirectToRoute('verification.notice');
        $this->post(route('verification.verify'), ['code' => SmsOutbox::sole()->code])->assertRedirectToRoute('password.reset');
        $password = random_int(1000, 9999).'Äé።ሀ';
        $this->post(route('password.update'), ['password' => $password, 'password_confirmation' => $password])
            ->assertSessionHasNoErrors()->assertRedirectToRoute('login');

        $this->assertTrue(Hash::check($password, $user->refresh()->password));
    }

    public function test_security_settings_accept_eight_characters_and_require_confirmation(): void
    {
        $user = User::factory()->create();
        $password = Str::random(4).'Aa2!';
        $data = ['current_password' => UserFactory::password(), 'password' => $password];
        $this->actingAs($user)->put(route('user-password.update'), $data)->assertSessionHasErrors('password');
        $this->put(route('user-password.update'), $data + ['password_confirmation' => $password])
            ->assertSessionHasNoErrors()->assertRedirectToRoute('security.edit');

        $this->assertTrue(Hash::check($password, $user->refresh()->password));
    }
}
