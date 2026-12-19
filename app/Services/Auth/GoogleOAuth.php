<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

final readonly class GoogleOAuth
{
    public function __construct(private Session $session) {}

    public static function enabled(): bool
    {
        $id = config('services.google.client_id');
        $secret = config('services.google.client_secret');

        return is_string($id) && trim($id) !== '' && is_string($secret) && trim($secret) !== '';
    }

    public function start(?User $actor): string
    {
        abort_unless(self::enabled(), 404);

        $verifier = Str::random(64);
        $state = Str::random(64);
        $this->session->forget(['google', 'login', 'mobile_flow.google_ticket']);
        $this->session->put('google.oauth', [
            'state' => hash('sha256', $state),
            'verifier' => Crypt::encryptString($verifier),
            'member' => $actor?->id,
            'version' => $actor?->session_version,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->callbackUrl(),
            'response_type' => 'code',
            'scope' => 'openid profile',
            'prompt' => 'select_account',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{hash: string, name: string}
     */
    public function complete(?User $actor, #[SensitiveParameter] array $query): array
    {
        $attempt = $this->session->get('google.oauth');
        if (! self::enabled() || ! $attempt || $attempt['expires'] <= now()->timestamp
            || ! is_string($query['state'] ?? null) || ! hash_equals($attempt['state'], hash('sha256', $query['state']))
            || $attempt['member'] !== $actor?->id || $attempt['version'] !== $actor?->session_version
            || ($actor && now()->timestamp - $this->session->get('auth.password_confirmed_at', 0) >= config('auth.password_timeout'))) {
            throw ValidationException::withMessages(['google' => __('google.expired')]);
        }

        $this->session->forget('google.oauth');
        if (isset($query['error']) || ! is_string($query['code'] ?? null) || ! filled($query['code']) || strlen($query['code']) > 4096) {
            $message = ($query['error'] ?? null) === 'access_denied' ? 'google.cancelled' : 'google.failed';
            throw ValidationException::withMessages(['google' => __($message)]);
        }

        try {
            $token = $this->client()->asForm()->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => $this->callbackUrl(),
                'grant_type' => 'authorization_code',
                'code' => $query['code'],
                'code_verifier' => Crypt::decryptString($attempt['verifier']),
            ]);
            $access = $token->ok() ? $token->json('access_token') : null;
            if (! is_string($access) || ! preg_match('/^[!-~]+$/D', $access)) {
                throw ValidationException::withMessages(['google' => __('google.failed')]);
            }

            // Only the provider's authenticated UserInfo endpoint supplies the identity.
            $profile = $this->client()->withToken($access)->get('https://openidconnect.googleapis.com/v1/userinfo');
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['google' => __('google.failed')]);
        }

        $subject = $profile->ok() ? $profile->json('sub') : null;
        if (! is_string($subject) || ! preg_match('/^[!-~]{1,255}$/D', $subject)) {
            throw ValidationException::withMessages(['google' => __('google.failed')]);
        }

        $name = $profile->json('name');

        return [
            'hash' => hash('sha256', $subject),
            'name' => is_string($name) ? mb_substr(trim($name), 0, 255) : '',
        ];
    }

    private function callbackUrl(): string
    {
        return rtrim(config('app.url'), '/').route('google.callback', absolute: false);
    }

    private function client(): PendingRequest
    {
        // Only retry connection establishment. A lost response could mean Google
        // already consumed the single-use code. Keep both calls within the session lock.
        return Http::acceptJson()->connectTimeout(2)->timeout(5)->withoutRedirecting()
            ->retry([150, 350], when: static fn (?Throwable $error): bool => $error instanceof ConnectionException
                && $error->getPrevious() instanceof ConnectException, throw: false);
    }
}
