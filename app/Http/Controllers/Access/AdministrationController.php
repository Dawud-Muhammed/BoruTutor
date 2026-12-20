<?php

declare(strict_types=1);

namespace App\Http\Controllers\Access;

use App\Http\Requests\Access\AccessRequest;
use App\Queries\Access\AccessDirectory;
use App\Queries\Access\AuditHistory;
use App\Queries\Access\StaffDirectory;
use Inertia\Inertia;
use Inertia\Response;

final readonly class AdministrationController
{
    public function __construct(private StaffDirectory $staff, private AccessDirectory $directory, private AuditHistory $history) {}

    public function staff(AccessRequest $request): Response
    {
        $actor = $request->user();
        $q = (string) $request->input('q');
        $status = (string) $request->input('status');

        return Inertia::render('owner/staff', ['staff' => $this->staff->listing($actor, $q, $status),
            'filters' => compact('q', 'status')] + $this->directory->options($actor));
    }

    public function person(AccessRequest $request, int $person): Response
    {
        $actor = $request->user();

        return Inertia::render('owner/person', ['person' => $this->staff->detail($actor, $person),
            'grants' => $this->directory->grants($actor, $person), 'events' => $this->history->latest($actor, $person)] + $this->directory->options($actor));
    }

    public function roles(AccessRequest $request): Response
    {
        $actor = $request->user();
        $q = (string) $request->input('q');

        return Inertia::render('owner/roles', ['roles' => $this->directory->roles($actor, $q), 'filters' => compact('q'),
            'permissions' => $this->directory->permissions($actor)]);
    }

    public function role(AccessRequest $request, int $role): Response
    {
        $actor = $request->user();

        return Inertia::render('owner/role', ['role' => $this->directory->detail($actor, $role), 'permissions' => $this->directory->permissions($actor)]);
    }

    public function permissions(AccessRequest $request): Response
    {
        return Inertia::render('owner/permissions', ['permissions' => $this->directory->permissions($request->user())]);
    }

    public function queues(AccessRequest $request): Response
    {
        $actor = $request->user();

        return Inertia::render('owner/queues', ['grants' => $this->directory->grants($actor),
            'events' => $this->history->latest($actor, assignments: true)] + $this->staff->assignments($actor));
    }

    public function audit(AccessRequest $request): Response
    {
        $q = (string) $request->input('q');
        $outcome = (string) $request->input('outcome');

        return Inertia::render('owner/audit', ['events' => $this->history->listing($request->user(), $q, $outcome), 'filters' => compact('q', 'outcome')]);
    }
}
