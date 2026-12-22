<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AccountCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Generate one unpredictable password per test process.
     */
    private static ?string $password = null;

    public static function password(): string
    {
        return self::$password ??= Str::random(20).'!aA1';
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'mobile' => fake()->unique()->numerify('+2519########'),
            'mobile_verified_at' => now(),
            'session_version' => 0,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => Hash::make(self::password()),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    public function fictionalMember(string $name, string $mobile): static
    {
        return $this->state(['name' => $name, 'mobile' => $mobile, 'mobile_verified_at' => now(), 'category' => AccountCategory::Member]);
    }

    public function withReadingPreferences(): static
    {
        return $this->state(['display_preferences' => ['textSize' => 150, 'reducedMotion' => true, 'contrast' => true, 'calendar' => 'ethiopian']]);
    }

    /**
     * Indicate that the member's mobile number should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'mobile_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode([Str::random(20)])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
