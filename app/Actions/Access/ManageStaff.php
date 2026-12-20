<?php

declare(strict_types=1);

namespace App\Actions\Access;

use App\Actions\Auth\InvalidateChallenges;
use App\Actions\Auth\IssueChallenge;
use App\Actions\Auth\RevokeOtherSessions;
use App\Concerns\ProfileValidationRules;
use App\Data\ChallengeCommand;
use App\Enums\AccountCategory;
use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Support\Localization\FieldMessages;
use App\Support\MobileNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final readonly class ManageStaff
{
    use ProfileValidationRules;

    public function __construct(
        private Authority $authority,
        private IssueChallenge $issue,
        private RevokeOtherSessions $revoke,
        private InvalidateChallenges $invalidate,
        private AccessAudit $audit,
    ) {}

    public function invite(User $actor, string $name, string $mobile, string $reason): User
    {
        try {
            return $this->authority->admin($actor, function (User $owner) use ($name, $mobile, $reason): User {
                Validator::make(['name' => $name], ['name' => $this->nameRules()])->validate();
                $staff = new User;
                $staff->name = trim($name);
                $staff->category = AccountCategory::Staff;
                $staff->mobile = MobileNumber::requireCanonical($mobile);
                $staff->password = Str::random(64);
                $staff->save();
                $this->send($owner, $staff);
                $this->audit->record($owner, 'staff.invite', 'staff', $staff->id, [], ['status' => 'pending'], $reason);

                return $staff;
            });
        } catch (UniqueConstraintViolationException $error) {
            if (! str_contains($error->getMessage(), 'users_mobile_unique')) {
                throw $error;
            }

            throw FieldMessages::failure('mobile', 'privilege.staffCollision');
        }
    }

    public function change(User $actor, int $id, int $version, string $operation, string $reason): void
    {
        $this->authority->admin($actor, function (User $owner) use ($id, $version, $operation, $reason): void {
            $staff = User::where('category', AccountCategory::Staff)->lockForUpdate()->findOrFail($id);
            $before = $staff->staffStatus();
            $allowed = match ($before) {
                'pending' => ['resend', 'cancel'],
                'active', 'enrolling' => ['suspend'],
                'suspended' => ['reactivate'],
                default => [],
            };

            if ($staff->access_version !== $version || ! in_array($operation, $allowed, true)) {
                throw FieldMessages::failure('form', 'mobile.conflict');
            }

            if ($operation === 'resend') {
                $this->send($owner, $staff);
            } elseif ($operation === 'reactivate') {
                $staff->suspended_at = null;
            } else {
                $this->invalidate->execute($staff);
                $this->revoke->execute($staff);
                if ($operation === 'cancel') {
                    $staff->mobile = null;
                } else {
                    $staff->suspended_at = now();
                }
            }

            $staff->access_version++;
            $staff->save();
            if ($operation === 'cancel') {
                app(ManageGrants::class)->cancel($owner, $id, $reason);
            }
            $this->audit->record($owner, 'staff.'.$operation, 'staff', $id, ['status' => $before], ['status' => $staff->staffStatus()], $reason);
        });
    }

    /** The caller holds the staff row lock. */
    private function send(User $owner, User $staff): void
    {
        $mobile = (string) $staff->mobile;
        if (AuthChallenge::where('user_id', $staff->id)->where('purpose', ChallengePurpose::Invitation)
            ->where('created_at', '>', now()->subSeconds(Config::integer('mobile.resend_seconds')))
            ->exists()) {
            throw FieldMessages::failure('form', 'mobile.cooldown', ['seconds' => Config::integer('mobile.resend_seconds')]);
        }

        $this->issue->execute(
            new ChallengeCommand(ChallengePurpose::Invitation, $mobile, StaffInvitation::flow($mobile), (string) Str::uuid()),
            static fn () => $staff, $owner
        );
    }
}
