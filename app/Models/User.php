<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountCategory;
use App\Support\MobileNumber;
use Carbon\CarbonInterface as Carbon;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property AccountCategory $category
 * @property int $access_version
 * @property string|null $locale
 * @property array<string, bool|int|string>|null $display_preferences
 * @property int $display_revision
 * @property string|null $photo_uuid
 * @property int $photo_revision
 * @property list<string>|null $accommodations
 * @property string $name
 * @property string|null $email
 * @property string|null $google_id_hash
 * @property string|null $mobile
 * @property Carbon|null $mobile_verified_at
 * @property Carbon|null $suspended_at
 * @property int $session_version
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['photo_uuid', 'photo_revision', 'accommodations', 'category', 'access_version', 'locale', 'display_preferences', 'display_revision', 'google_id_hash', 'mobile', 'session_version', 'suspended_at', 'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** @var array<string, mixed> */
    protected $attributes = ['category' => 'member', 'access_version' => 0, 'session_version' => 0, 'photo_revision' => 0];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => AccountCategory::class,
            'access_version' => 'integer',
            'display_preferences' => 'encrypted:array',
            'display_revision' => 'integer',
            'photo_revision' => 'integer',
            'accommodations' => 'encrypted:array',
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function hasVerifiedMobile(): bool
    {
        return $this->mobile !== null && $this->mobile_verified_at !== null;
    }

    public function isEligible(): bool
    {
        return $this->hasVerifiedMobile() && $this->suspended_at === null;
    }

    public function isPrivileged(): bool
    {
        return $this->category !== AccountCategory::Member;
    }

    public function privilegedReady(): bool
    {
        return $this->isPrivileged() && $this->isEligible() && $this->two_factor_confirmed_at !== null
            && filled($this->two_factor_secret);
    }

    public function staffStatus(): string
    {
        return match (true) {
            $this->category !== AccountCategory::Staff => throw new \LogicException('Expected a staff account.'),
            $this->mobile === null => 'cancelled',
            $this->suspended_at !== null => 'suspended',
            $this->mobile_verified_at === null => 'pending',
            ! $this->privilegedReady() => 'enrolling',
            default => 'active',
        };
    }

    public function lockForAccountChange(): self
    {
        $current = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
        if ($current->session_version !== $this->session_version || ! $this->can('manage', $current) || ! $current->isEligible()) {
            throw new AuthorizationException;
        }

        return $current;
    }

    public function getPasskeyUsername(): string
    {
        return $this->mobile ? MobileNumber::mask($this->mobile) : (string) $this->getKey();
    }
}
