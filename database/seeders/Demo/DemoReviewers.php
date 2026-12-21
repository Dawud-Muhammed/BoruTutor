<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Enums\ReviewPermission;
use App\Models\User;
use App\Policies\VerificationPolicy;
use Illuminate\Support\Facades\DB;

final readonly class DemoReviewers
{
    public function __construct(private ManageRoles $roles, private ManageGrants $grants) {}

    public function assign(string $key, User $owner, User $staff): void
    {
        DemoEnvironment::credentialsPath();
        [$name, $queue, $abilities] = match ($key) {
            'basic-reviewer' => ['Profile review', VerificationPolicy::QUEUES['basic'], [ReviewPermission::BasicApproval]],
            'tutor-reviewer' => ['Tutor review', VerificationPolicy::QUEUES['tutor'], [
                ReviewPermission::TutorCredentials, ReviewPermission::Evidence, ReviewPermission::Revoke,
            ]],
            'other-reviewer' => ['Queue A', 'A', [ReviewPermission::Review]],
            'revoked-staff' => ['Former reviewer', 'B', []],
            default => throw new \DomainException('Unknown review scenario.'),
        };
        $role = $this->roles->create($owner, 'Demo '.$name, 'Fictional assignments in the test database',
            [ReviewPermission::View->value, ...array_column($abilities, 'value')], 'team');
        $queueId = DB::table('review_queues')->where('name', $queue)->firstOrFail()->id;
        $grant = $this->grants->assign($owner, $staff->id, 0, $role, $queueId, null, 'team', 0);
        $staff->refresh();
        if ($key === 'revoked-staff') {
            $this->grants->revoke($owner, $staff->id, $staff->access_version, $grant, 'security');
        }
    }
}
