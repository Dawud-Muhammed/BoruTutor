<?php

declare(strict_types=1);

namespace App\Http\Controllers\Access;

use App\Actions\Access\ManageRoles;
use App\Http\Requests\Access\AccessRequest;
use Illuminate\Http\RedirectResponse;

final readonly class RoleController
{
    public function __construct(private ManageRoles $roles) {}

    public function create(AccessRequest $request): RedirectResponse
    {
        $role = $this->roles->create($request->user(), $request->validated('name'), $request->validated('description'), $request->validated('abilities'), $request->validated('reason'));

        return to_route('owner.role', $role)->with('workspace_notice', 'eventRoleCreated');
    }

    public function update(AccessRequest $request, int $role): RedirectResponse
    {
        $this->roles->update($request->user(), $role, $request->integer('version'), $request->validated('name'), $request->validated('description'), $request->validated('abilities'), $request->validated('reason'));

        return to_route('owner.role', $role)->with('workspace_notice', 'eventRoleUpdated');
    }

    public function archive(AccessRequest $request, int $role): RedirectResponse
    {
        $archive = $request->boolean('archive');
        $this->roles->archive($request->user(), $role, $request->integer('version'), $archive, $request->validated('reason'));

        return to_route('owner.role', $role)->with('workspace_notice', $archive ? 'eventRoleArchived' : 'eventRoleRestored');
    }
}
