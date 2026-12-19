<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Auth\GoogleOAuth;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class GoogleRegistration
{
    public function __construct(private Session $session) {}

    public function begin(string $identity, string $name): void
    {
        $this->session->put('google.registration', [
            'hash' => $identity,
            'name' => $name,
            'ticket' => (string) Str::uuid(),
            'expires' => now()->addMinutes(10)->timestamp,
        ]);
    }

    /** @return array{name: string, ticket: string}|null */
    public function form(): ?array
    {
        $pending = $this->session->get('google.registration');
        if (! GoogleOAuth::enabled() || ! $pending || $pending['expires'] <= now()->timestamp) {
            $this->session->forget('google.registration');

            return null;
        }

        return ['name' => $pending['name'], 'ticket' => $pending['ticket']];
    }

    public function identity(?string $ticket, string $errorField = 'google'): ?string
    {
        if ($ticket === null) {
            return null;
        }

        // A stale form must never link a different account selected in another tab.
        if (($this->form()['ticket'] ?? null) !== $ticket) {
            throw ValidationException::withMessages([$errorField => __('google.expired')]);
        }

        return $this->session->get('google.registration.hash');
    }
}
