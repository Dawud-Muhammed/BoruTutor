<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Policies\VerificationPolicy;

final class VerificationRequest extends ProfileRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor !== null && ($this->isMethodSafe() ? app(VerificationPolicy::class)->viewAny($actor)
            : $this->header('X-Profile-Scope') === (string) $actor->id && $actor->privilegedReady());
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        if ($this->isMethodSafe()) {
            return ['kind' => 'nullable|string|in:basic,tutor', 'status' => 'nullable|string|in:pending,approved,rejected,revoked,invalidated',
                'q' => 'nullable|string|max:80', 'page' => 'integer|min:1|max:100000'];
        }

        return ['revision' => 'required|integer:strict|min:1', 'decision' => 'required|string|in:approved,rejected,revoked',
            'feedback' => ['required', 'string', 'min:5', 'max:600', self::SAFE],
            'notes' => ['nullable', 'string', 'max:800', self::SAFE]];
    }
}
