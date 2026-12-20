<?php

declare(strict_types=1);

namespace App\Actions\Access;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Contracts\SmsSender;
use App\Enums\AccountCategory;
use App\Enums\SmsDelivery;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Support\Localization\FieldMessages;
use App\Support\MobileNumber;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use SensitiveParameter;
use Throwable;

final readonly class BootstrapPlatformOwner
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private SmsSender $sms, private AccessAudit $audit) {}

    public function exists(): bool
    {
        return User::where('category', AccountCategory::Owner)->exists();
    }

    /** @param Closure():string $prompt */
    public function execute(
        string $name,
        string $mobile,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $confirmation,
        Closure $prompt,
    ): ?User {
        if (! app()->runningInConsole() || request()->route()) {
            throw new AuthorizationException;
        }
        if ($this->exists()) {
            return null;
        }
        if (! Fortify::confirmsTwoFactorAuthentication()) {
            throw FieldMessages::failure('mobile', 'auth.unavailable');
        }
        Validator::make([
            'name' => $name,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => $this->nameRules(),
            'password' => $this->passwordRules(),
        ])->validate();
        $mobile = MobileNumber::requireCanonical($mobile);
        if (User::where('mobile', $mobile)->exists()) {
            throw FieldMessages::failure('mobile', 'mobile.unavailable');
        }

        $this->verify($mobile, $prompt);
        $hash = Hash::make($password);

        try {
            return DB::transaction(function () use ($name, $mobile, $hash): ?User {
                // Serialize only the initial creation, leaving future ownership policy independent.
                DB::selectOne("SELECT pg_advisory_xact_lock(hashtextextended('borututor.bootstrap-owner', 0))");
                if ($this->exists()) {
                    return null;
                }

                $owner = new User;
                $owner->name = trim($name);
                $owner->mobile = $mobile;
                $owner->mobile_verified_at = now();
                $owner->password = $hash;
                $owner->category = AccountCategory::Owner;
                $owner->save();
                $this->audit->record(null, 'owner.bootstrap', 'owner', $owner->id, after: ['status' => 'enrolling']);

                return $owner;
            });
        } catch (UniqueConstraintViolationException $error) {
            if (! str_contains($error->getMessage(), 'users_mobile_unique')) {
                throw $error;
            }
            throw FieldMessages::failure('mobile', 'mobile.unavailable');
        }
    }

    /** @param Closure():string $prompt */
    private function verify(string $mobile, Closure $prompt): void
    {
        if (RateLimiter::hit('owner-bootstrap') > Config::integer('mobile.request_limit')) {
            throw FieldMessages::failure('code', 'errors.limited');
        }
        // One attempt in this process. Interrupting the command discards the proof and creates no account.
        $code = sprintf('%08d', random_int(0, 99999999));
        $until = now()->addMinutes(Config::integer('mobile.ttl_minutes'));
        try {
            $result = $this->sms->send((string) Str::uuid(), $mobile, __('sms.bootstrap', ['code' => $code]));
        } catch (Throwable) {
            $result = SmsDelivery::Uncertain;
        }
        if ($result !== SmsDelivery::Delivered) {
            $this->audit->record(null, 'owner.bootstrap', 'owner', outcome: 'failed');
            throw FieldMessages::failure('code', 'privilege.ownerDeliveryFailed');
        }

        if (! hash_equals($code, $prompt()) || ! $until->isFuture()) {
            $this->audit->record(null, 'owner.bootstrap', 'owner', outcome: 'denied');
            throw FieldMessages::failure('code', 'mobile.recovery');
        }
    }
}
