<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Access\StaffInvitation;
use App\Http\Requests\Auth\StaffInvitationRequest;
use App\Support\Localization\FieldMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

final class StaffInvitationController
{
    public function show(): Response
    {
        return Inertia::render('auth/staff-invitation', [
            'passwordRules' => Password::default()->toPasswordRulesString(),
        ]);
    }

    public function accept(StaffInvitationRequest $request, StaffInvitation $invitation): RedirectResponse
    {
        $data = $request->validated();
        $invitation->accept($data['mobile'], $data['code'], $data['password'], $data['password_confirmation']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('status', FieldMessages::variants('privilege.staffAccepted'));
    }
}
