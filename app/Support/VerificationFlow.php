<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ChallengePurpose;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class VerificationFlow
{
    public function __construct(private Session $session) {}

    public function secret(): string
    {
        if (! $this->session->has('flow_key')) {
            $this->session->put('flow_key', Str::random(64));
        }

        return $this->session->get('flow_key');
    }

    public function begin(ChallengePurpose $purpose, string $mobile, ?int $challengeId, string $operationId, ?string $googleTicket = null): void
    {
        if ($this->session->get('mobile_flow.operation') === $operationId) {
            return;
        }
        $this->session->forget(['reset_grant', 'reset_until', 'login']);
        $this->session->put('mobile_flow', [
            'purpose' => $purpose->value,
            'mobile' => Crypt::encryptString($mobile),
            'id' => $challengeId,
            'operation' => $operationId,
            'google_ticket' => $googleTicket,
            'resends' => [],
            'started_at' => now()->timestamp,
            'resend_at' => now()->addSeconds(config('mobile.resend_seconds'))->timestamp,
        ]);
    }

    public function purpose(): ?ChallengePurpose
    {
        $name = $this->session->get('mobile_flow.purpose');

        return $name ? ChallengePurpose::from($name) : null;
    }

    public function mobile(): string
    {
        return Crypt::decryptString($this->session->get('mobile_flow.mobile'));
    }

    public function id(): ?int
    {
        return $this->session->get('mobile_flow.id');
    }

    public function googleTicket(): ?string
    {
        return $this->purpose() === ChallengePurpose::Registration ? $this->session->get('mobile_flow.google_ticket') : null;
    }

    public function delay(): int
    {
        return max(0, $this->session->get('mobile_flow.resend_at') - now()->timestamp);
    }

    public function recentlyConfirmed(): bool
    {
        return now()->timestamp - $this->session->get('mobile_flow.started_at', 0) < config('auth.password_timeout');
    }

    public function canResend(string $operationId): bool
    {
        if ($operationId === $this->session->get('mobile_flow.operation')) {
            throw ValidationException::withMessages(['operation_id' => __('mobile.conflict')]);
        }
        $resends = $this->session->get('mobile_flow.resends');
        if (in_array($operationId, $resends, true)) {
            return false;
        }
        if ($this->delay() > 0) {
            throw ValidationException::withMessages(['code' => __('mobile.cooldown', ['seconds' => $this->delay()])]);
        }
        if (count($resends) >= config('mobile.resend_limit')) {
            throw ValidationException::withMessages(['code' => __('mobile.limit')]);
        }

        return true;
    }

    public function resent(?int $id, string $operationId): void
    {
        $this->session->put([
            'mobile_flow.id' => $id,
            'mobile_flow.resends' => [...$this->session->get('mobile_flow.resends'), $operationId],
            'mobile_flow.resend_at' => now()->addSeconds(config('mobile.resend_seconds'))->timestamp,
        ]);
    }

    public function authorizeReset(#[\SensitiveParameter] string $grant): void
    {
        $this->session->put('reset_grant', Crypt::encryptString($grant));
        $this->session->put('reset_until', now()->addMinutes(config('mobile.grant_minutes'))->timestamp);
    }

    public function grant(): ?string
    {
        return $this->purpose() === ChallengePurpose::Recovery && $this->id() && $this->session->has('reset_grant')
            && $this->session->get('reset_until') > now()->timestamp
            ? Crypt::decryptString($this->session->get('reset_grant')) : null;
    }

    public function clear(): void
    {
        $this->session->forget(['mobile_flow', 'flow_key', 'reset_grant', 'reset_until', 'login']);
    }
}
