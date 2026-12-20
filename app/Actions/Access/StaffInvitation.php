<?php

declare(strict_types=1);

namespace App\Actions\Access;

use App\Actions\Auth\ConsumeChallenge;
use App\Actions\Auth\RevokeOtherSessions;
use App\Concerns\PasswordValidationRules;
use App\Enums\AccountCategory;
use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Support\Localization\FieldMessages;
use App\Support\MobileNumber;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class StaffInvitation
{
    use PasswordValidationRules;

    public function __construct(
        private ConsumeChallenge $consume,
        private RevokeOtherSessions $revoke,
        private AccessAudit $audit,
    ) {}

    /** The administrator may send the invitation from a different device than the recipient. */
    public static function flow(string $mobile): string
    {
        return hash_hmac('sha256', 'invitation:'.$mobile, Config::string('app.key'));
    }

    public function accept(
        string $mobile,
        #[SensitiveParameter] string $code,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $confirmation
    ): User {
        Validator::make(['password' => $password, 'password_confirmation' => $confirmation], [
            'password' => $this->passwordRules(),
        ])->validate();
        $mobile = MobileNumber::requireCanonical($mobile);
        $hash = Hash::make($password);
        $challenge = AuthChallenge::where('user_id', User::select('id')->where('mobile', $mobile)->where('category', AccountCategory::Staff))
            ->where('purpose', ChallengePurpose::Invitation)->whereNull('invalidated_at')->whereNull('consumed_at')
            ->first(['id', 'user_id']);

        try {
            return $this->consume->execute($challenge?->id, self::flow($mobile), $code, [ChallengePurpose::Invitation],
                function (AuthChallenge $challenge) use ($hash): User {
                    $staff = $challenge->user;
                    $staff->password = $hash;
                    $staff->mobile_verified_at = now();
                    $staff->access_version++;
                    $staff->save();
                    $this->revoke->execute($staff);
                    $this->audit->record($staff, 'staff.accept', 'staff', $staff->id, ['status' => 'pending'], ['status' => 'enrolling']);

                    return $staff;
                });
        } catch (ValidationException) {
            $this->audit->record(null, 'staff.accept', 'staff', $challenge?->user_id, outcome: 'denied');
            throw FieldMessages::failure('code', 'mobile.recovery');
        }
    }
}
