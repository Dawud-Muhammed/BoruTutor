<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\CancelChallenge;
use App\Actions\Auth\ConfirmMobileChange;
use App\Actions\Auth\ResendChallenge;
use App\Actions\Auth\VerifyMobileNumber;
use App\Actions\Auth\VerifyPasswordRecoveryCode;
use App\Enums\ChallengePurpose;
use App\Http\Requests\Auth\ChallengeRequest;
use App\Models\SmsOutbox;
use App\Support\GoogleRegistration;
use App\Support\MobileNumber;
use App\Support\VerificationFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class VerificationController
{
    public function __construct(private VerificationFlow $flow, private GoogleRegistration $google) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $purpose = $this->flow->purpose();
        if (! $purpose || ($purpose === ChallengePurpose::Change) !== (bool) $request->user()) {
            return to_route($request->user() ? 'profile.edit' : 'login');
        }
        if ($request->session()->has('reset_grant')) {
            return to_route('password.reset');
        }

        return Inertia::render('auth/verify-mobile', [
            'purpose' => $purpose->value,
            'mobile' => MobileNumber::mask($this->flow->mobile()),
            'resendAfter' => $this->flow->delay(),
            'deliveryFailed' => $purpose !== ChallengePurpose::Recovery && SmsOutbox::where('challenge_id', $this->flow->id())
                ->whereIn('status', ['failed', 'uncertain'])->exists(),
        ]);
    }

    public function resend(ChallengeRequest $request, ResendChallenge $resend): RedirectResponse
    {
        $purpose = $this->purposeFor($request);
        $operation = $request->validated('operation_id');
        if ($this->flow->canResend($operation)) {
            $id = $resend->execute($this->flow->id(), $purpose, $this->flow->mobile(), $this->flow->secret(), $operation);
            $this->flow->resent($id, $operation);
        }

        return to_route('verification.notice');
    }

    public function verify(ChallengeRequest $request, VerifyMobileNumber $verify, VerifyPasswordRecoveryCode $recover, ConfirmMobileChange $change): RedirectResponse
    {
        $purpose = $this->purposeFor($request);
        $id = $this->flow->id();
        $secret = $this->flow->secret();
        $code = $request->validated('code');

        if ($purpose === ChallengePurpose::Recovery) {
            $this->flow->authorizeReset($recover->execute($id, $secret, $code));
            $request->session()->regenerate(true);

            return to_route('password.reset');
        }

        abort_if(! $id, 403);
        if ($purpose === ChallengePurpose::Change) {
            $user = $change->execute($request->user(), $id, $secret, $code, $request->session()->getId());
            $request->session()->put('member_version', $user->session_version);
            $this->flow->clear();
            $request->session()->regenerate(true);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('auth.changed')]);

            return to_route('profile.edit');
        }

        $user = $verify->execute($id, $secret, $code, $this->google->identity($this->flow->googleTicket(), 'code'));
        $this->flow->clear();
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function cancel(Request $request, CancelChallenge $cancel): RedirectResponse
    {
        $target = $request->user() ? 'profile.edit' : 'login';
        if ($request->boolean('restart')) {
            $target = match ($this->flow->purpose()) {
                ChallengePurpose::Registration => 'register',
                ChallengePurpose::Legacy => 'legacy.create',
                ChallengePurpose::Recovery => 'password.request',
                default => $target,
            };
        }
        $cancel->execute($this->flow->id(), $this->flow->secret());
        $this->flow->clear();
        $request->session()->regenerate(true);

        return to_route($target);
    }

    private function purposeFor(Request $request): ChallengePurpose
    {
        $purpose = $this->flow->purpose();
        abort_unless($purpose && ($purpose === ChallengePurpose::Change) === (bool) $request->user()
            && ! $request->session()->has('reset_grant'), 403);
        if ($purpose === ChallengePurpose::Change && ! $this->flow->recentlyConfirmed()) {
            throw ValidationException::withMessages(['code' => __('mobile.restart')]);
        }

        return $purpose;
    }
}
