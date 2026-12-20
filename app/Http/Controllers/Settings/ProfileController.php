<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\DeleteMemberAccount;
use App\Actions\Auth\RequestMobileChange;
use App\Actions\Auth\UpdateAccountProfile;
use App\Enums\ChallengePurpose;
use App\Http\Requests\Auth\MobileRequest;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\Localization\FieldMessages;
use App\Support\VerificationFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class ProfileController
{
    public function edit(): Response
    {
        return Inertia::render('settings/profile');
    }

    public function update(ProfileUpdateRequest $request, UpdateAccountProfile $update): RedirectResponse
    {
        $update->execute($request->user(), $request->validated('name'), $request->validated('email'));
        Inertia::flash('toast', ['type' => 'success', 'message' => FieldMessages::variants('auth.updated')]);

        return to_route('profile.edit');
    }

    public function mobile(MobileRequest $request, RequestMobileChange $change, VerificationFlow $flow): RedirectResponse
    {
        $data = $request->validated();
        $id = $change->execute($request->user(), $data['mobile'], $flow->secret(), $data['operation_id']);
        $flow->begin(ChallengePurpose::Change, $data['mobile'], $id, $data['operation_id']);

        return to_route('verification.notice');
    }

    public function destroy(ProfileDeleteRequest $request, DeleteMemberAccount $delete): RedirectResponse
    {
        $delete->execute($request->user());
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }
}
