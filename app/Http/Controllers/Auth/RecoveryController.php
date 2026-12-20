<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RequestPasswordRecovery;
use App\Actions\Auth\ResetPasswordWithMobileCode;
use App\Enums\ChallengePurpose;
use App\Http\Requests\Auth\MobileRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\AuthChallenge;
use App\Support\Localization\FieldMessages;
use App\Support\VerificationFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Timebox;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

final readonly class RecoveryController
{
    public function __construct(private VerificationFlow $flow) {}

    public function store(MobileRequest $request, RequestPasswordRecovery $recover, Timebox $timebox): RedirectResponse
    {
        $data = $request->validated();
        $id = $timebox->call(fn () => $recover->execute($data['mobile'], $this->flow->secret(), $data['operation_id']), 200000);
        $this->flow->begin(ChallengePurpose::Recovery, $data['mobile'], $id, $data['operation_id']);

        return to_route('verification.notice');
    }

    public function edit(): Response|RedirectResponse
    {
        if ($this->flow->grant()) {
            return Inertia::render('auth/reset-password', [
                'passwordRules' => Password::default()->toPasswordRulesString(),
                'requiresBackup' => AuthChallenge::find($this->flow->id())?->user->isPrivileged() === true,
            ]);
        }

        return $this->restart();
    }

    public function update(ResetPasswordRequest $request, ResetPasswordWithMobileCode $reset): RedirectResponse
    {
        $grant = $this->flow->grant();
        $id = $this->flow->id();
        if (! $grant || ! $id) {
            return $this->restart();
        }
        $reset->execute($id, $this->flow->secret(), $grant, $request->validated('password'), $request->validated('recovery_code'));
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('status', FieldMessages::variants('auth.reset'));
    }

    private function restart(): RedirectResponse
    {
        if (session()->has('reset_grant')) {
            $this->flow->clear();
        }

        return to_route('password.request')->withErrors(['mobile' => FieldMessages::text('mobile', 'mobile.restart')]);
    }
}
