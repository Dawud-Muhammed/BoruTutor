<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\EnrollLegacyMember;
use App\Actions\Auth\RegisterMember;
use App\Data\LegacyCredentials;
use App\Enums\ChallengePurpose;
use App\Http\Requests\Auth\MobileRequest;
use App\Services\Auth\GoogleOAuth;
use App\Support\GoogleRegistration;
use App\Support\VerificationFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

final readonly class EnrollmentController
{
    public function __construct(private VerificationFlow $flow, private GoogleRegistration $google) {}

    public function create(): Response
    {
        return Inertia::render('auth/register', [
            'passwordRules' => Password::default()->toPasswordRulesString(),
            'googleEnabled' => GoogleOAuth::enabled(),
            'googleRegistration' => $this->google->form(),
        ]);
    }

    public function store(MobileRequest $request, RegisterMember $register): RedirectResponse
    {
        $data = $request->validated();
        $identity = $this->google->identity($data['google_ticket'] ?? null);
        $id = $register->execute($data['name'], $data['mobile'], $data['password'], $this->flow->secret(), $data['operation_id'], $identity);
        $this->flow->begin(ChallengePurpose::Registration, $data['mobile'], $id, $data['operation_id'], $data['google_ticket'] ?? null);

        return to_route('verification.notice');
    }

    public function legacy(MobileRequest $request, EnrollLegacyMember $enroll): RedirectResponse
    {
        $data = $request->validated();
        $credentials = new LegacyCredentials($data['email'], $data['password'], $data['code'] ?? null, $data['recovery_code'] ?? null);
        $id = $enroll->execute($credentials, $data['mobile'], $this->flow->secret(), $data['operation_id']);
        $this->flow->begin(ChallengePurpose::Legacy, $data['mobile'], $id, $data['operation_id']);

        return to_route('verification.notice');
    }
}
