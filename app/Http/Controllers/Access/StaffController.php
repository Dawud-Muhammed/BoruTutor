<?php

declare(strict_types=1);

namespace App\Http\Controllers\Access;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageStaff;
use App\Http\Requests\Access\AccessRequest;
use App\Models\User;
use App\Services\Access\Authority;
use Illuminate\Http\RedirectResponse;

final readonly class StaffController
{
    public function __construct(private ManageStaff $staff, private ManageGrants $grants) {}

    public function invite(AccessRequest $request, Authority $authority): RedirectResponse
    {
        $id = $authority->admin($request->user(), function (User $owner) use ($request): int {
            $person = $this->staff->invite($owner, $request->validated('name'), $request->validated('mobile'), $request->validated('reason'));
            if ($request->filled('role_id')) {
                $this->grant($request, $person->id, $person->refresh()->access_version);
            }

            return $person->id;
        });

        return to_route('owner.person', $id)->with('workspace_notice', 'eventStaffInvite');
    }

    public function status(AccessRequest $request, int $person): RedirectResponse
    {
        $operation = $request->validated('operation');
        $this->staff->change($request->user(), $person, $request->integer('version'), $operation, $request->validated('reason'));

        return to_route('owner.person', $person)->with('workspace_notice', 'eventStaff'.ucfirst($operation));
    }

    private function grant(AccessRequest $request, int $person, int $version): void
    {
        $this->grants->assign($request->user(), $person, $version, $request->integer('role_id'),
            $request->optionalId('queue_id'), $request->optionalId('record_id'), $request->validated('reason'), $request->integer('role_version'));
    }

    public function assign(AccessRequest $request, int $person): RedirectResponse
    {
        $this->grant($request, $person, $request->integer('version'));

        return to_route('owner.person', $person)->with('workspace_notice', 'eventGrantAssigned');
    }

    public function revoke(AccessRequest $request, int $person): RedirectResponse
    {
        $this->grants->revoke($request->user(), $person, $request->integer('version'), $request->integer('grant_id'), $request->validated('reason'));

        return to_route('owner.person', $person)->with('workspace_notice', 'eventGrantRevoked');
    }

    public function reassign(AccessRequest $request, int $record): RedirectResponse
    {
        $this->grants->reassign($request->user(), $record, $request->integer('version'), $request->optionalId('staff_id'), $request->validated('reason'));

        return to_route('owner.queues')->with('workspace_notice', 'eventReviewAssigned');
    }
}
