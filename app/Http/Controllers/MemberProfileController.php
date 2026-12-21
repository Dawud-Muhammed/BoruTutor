<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Profiles\PublishProfile;
use App\Actions\Profiles\SetPublicPortrait;
use App\Actions\Profiles\SubmitProfile;
use App\Actions\Profiles\UpdateMemberProfile;
use App\Actions\Profiles\UpdateTutorDetails;
use App\Enums\AccountCategory;
use App\Http\Requests\ProfileRequest;
use App\Http\Requests\TutorRequest;
use App\Models\MemberProfile;
use App\Queries\ProfileData;
use App\Queries\PublicTutor;
use App\Queries\TutorEligibility;
use App\Queries\VerificationQueue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MemberProfileController
{
    public function editor(Request $request, ProfileData $data, TutorEligibility $eligibility, VerificationQueue $reviews): Response
    {
        $actor = $request->user();
        abort_unless($actor->category === AccountCategory::Member && $actor->isEligible(), 403);
        Inertia::encryptHistory();
        $kind = $request->routeIs('profile.tutor') ? 'tutor' : 'basic';
        $draft = $data->editor($actor, MemberProfile::find($actor->id));

        return Inertia::render('profiles/'.$kind, [
            'profile' => $draft, 'options' => $data->options(), 'eligible' => $eligibility->professional($actor),
            'basicApproved' => $eligibility->group($actor), 'history' => $reviews->history($actor, $kind),
            'missing' => ['basic' => $data->missing($draft, 'basic'), 'tutor' => $data->missing($draft, 'tutor')],
        ]);
    }

    public function save(ProfileRequest $request, UpdateMemberProfile $update): RedirectResponse
    {
        $update->execute($request->user(), $request->integer('version'), $request->validated('display_name'), $request->validated('introduction'));

        return to_route('profile.basic')->with('workspace_notice', 'vSaved');
    }

    public function details(TutorRequest $request, UpdateTutorDetails $update): RedirectResponse
    {
        $update->execute($request->user(), $request->validated());

        return to_route('profile.tutor')->with('workspace_notice', 'vSaved');
    }

    public function submit(ProfileRequest $request, string $kind, SubmitProfile $submit): RedirectResponse
    {
        $submit->execute($request->user(), $request->integer('version'), $kind);

        return to_route('profile.'.$kind)->with('workspace_notice', 'prSubmitted');
    }

    public function publication(ProfileRequest $request, PublishProfile $publish): RedirectResponse
    {
        $publish->execute($request->user(), $request->integer('version'), $request->boolean('published'));

        return to_route('profile.tutor')->with('workspace_notice', 'vSaved');
    }

    public function portrait(ProfileRequest $request, SetPublicPortrait $set): RedirectResponse
    {
        $set->execute($request->user(), $request->integer('version'), $request->validated('revision'));
        $route = url()->previous() === route('profile.basic') ? 'profile.basic' : 'profile.tutor';

        return to_route($route)->with('workspace_notice', 'vSaved');
    }

    public function preview(Request $request, PublicTutor $projection): Response
    {
        $tutor = $projection->preview($request->user());
        abort_if($tutor === null, 404);
        Inertia::encryptHistory();

        return Inertia::render('profiles/public', ['tutor' => $tutor, 'privatePreview' => true]);
    }

    public function show(string $publicId, PublicTutor $projection): Response
    {
        $tutor = $projection->published($publicId);
        abort_if($tutor === null, 404);

        return Inertia::render('profiles/public', ['tutor' => $tutor, 'privatePreview' => false]);
    }
}
