<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Groups\ReportParticipantConcern;
use App\Http\Requests\StudyGroupRequest;
use App\Queries\StudyGroupWorkspace;
use App\Services\Participation\Participation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class StudyGroupController
{
    public function index(Request $request, StudyGroupWorkspace $workspace): Response
    {
        abort_unless(Participation::member($request->user()), 403);
        Inertia::encryptHistory();

        return Inertia::render('groups/index', $workspace->index($request->user()));
    }

    public function show(Request $request, int $group, StudyGroupWorkspace $workspace): Response
    {
        abort_unless(Participation::member($request->user()), 403);
        Inertia::encryptHistory();

        return Inertia::render('groups/show', $workspace->show($request->user(), $group));
    }

    public function store(StudyGroupRequest $request, CreateStudyGroup $create): RedirectResponse
    {
        $group = $create->execute($request->user(), $request->validated());

        return to_route('groups.show', $group->id)->with('workspace_notice', 'sgCreated');
    }

    public function invite(StudyGroupRequest $request, int $group, InviteGroupMember $invite): RedirectResponse
    {
        $invite->execute($request->user(), $group, $request->validated('mobile'));

        return to_route('groups.show', $group)->with('workspace_notice', 'sgSent');
    }

    public function decision(StudyGroupRequest $request, int $invitation, DecideGroupInvitation $decide): RedirectResponse
    {
        $result = $decide->execute($request->user(), $invitation, $request->validated('operation'));

        return match ($result->status) {
            'accepted' => to_route('groups.show', $result->study_group_id)->with('workspace_notice', 'sgAccepted'),
            'cancelled' => to_route('groups.show', $result->study_group_id)->with('workspace_notice', 'sgCancelled'),
            default => to_route('groups.index')->with('workspace_notice', 'sgDeclined'),
        };
    }

    public function members(StudyGroupRequest $request, int $group, ChangeGroupMembership $change): RedirectResponse
    {
        $action = $request->validated('operation');
        $change->execute($request->user(), $group, $action, $request->integer('version'), $request->validated('membership_id'));

        return match ($action) {
            'remove' => to_route('groups.show', $group)->with('workspace_notice', 'sgRemoved'),
            'archive' => to_route('groups.index')->with('workspace_notice', 'sgArchived'),
            default => to_route('groups.index')->with('workspace_notice', 'sgLeft'),
        };
    }

    public function concerns(StudyGroupRequest $request, int $group, ReportParticipantConcern $report): RedirectResponse
    {
        $report->execute($request->user(), $group, $request->validated('issue'), $request->validated('description'),
            $request->validated('submission'), $request->integer('membership_id'));

        return to_route('groups.show', $group)->with('workspace_notice', 'sgSubmitted');
    }
}
