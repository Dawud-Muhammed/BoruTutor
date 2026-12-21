<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class AiAccess
{
    private bool $jobAuthorized = false;

    private bool $probe = false;

    public function mode(): string
    {
        if (config('ai.fake') === true) {
            return match (true) {
                app()->environment('testing') => 'test',
                app()->isLocal() && config('ai.demo') === true && ! config('ai.live_tests') => 'demo',
                default => 'disabled',
            };
        }
        if (config('ai.fake') !== false || app()->environment('testing')) {
            return 'disabled';
        }
        if (app()->isLocal() && config('ai.developer') === true && ! config('app.debug') && ! app()->configurationIsCached()) {
            return config('ai.live_tests') === true ? 'verification' : 'developer';
        }

        // Production needs an independent age and data eligibility policy before any dispatch.
        return app()->isProduction() && (config('ai.privacy.assistant') === true || config('ai.privacy.translation') === true) ? 'production' : 'disabled';
    }

    public function available(string $feature): bool
    {
        if (! in_array($feature, ['assistant', 'translation'], true) || config("ai.$feature") !== true) {
            return false;
        }

        return match ($this->mode()) {
            'demo', 'test' => true,
            'verification', 'developer' => $this->ready($feature) && (
                $this->consented(request()) || ($feature === 'translation' && $this->jobAuthorized)
                || ($feature === 'assistant' && $this->probe && $this->mode() === 'verification')
            ),
            default => false,
        };
    }

    private function ready(string $feature): bool
    {
        return AiGateway::patched() && filled(config('ai.key')) && AiPricing::configured($feature)
            && ($this->mode() !== 'verification' || config('ai.live_test_cents') > 0);
    }

    public function siteTranslation(Request $request): bool
    {
        return in_array($this->mode(), ['demo', 'test', 'developer'], true)
            && self::loopback($request) && $this->available('translation');
    }

    public static function loopback(Request $request): bool
    {
        return in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            && ! $request->headers->has('Forwarded') && ! $request->headers->has('X-Forwarded-For')
            && ! $request->headers->has('X-Forwarded-Host');
    }

    public function canActivate(Request $request): bool
    {
        return in_array($this->mode(), ['developer', 'verification'], true)
            && $request->hasSession() && config('session.driver') === 'database'
            && config('cache.default') === 'database'
            && self::loopback($request) && $request->getSchemeAndHttpHost() === config('app.url')
            && ((config('ai.assistant') && $this->ready('assistant')) || (config('ai.translation') && $this->ready('translation')));
    }

    public function consented(Request $request): bool
    {
        return $this->canActivate($request)
            && $request->session()->get('ai.scope') === AiScope::owner($request)
            && $request->session()->get('ai.mode') === $this->mode()
            && $request->session()->get('ai.until', 0) > time()
            && Cache::get('ai-consent:'.$request->session()->get('ai.id')) === hash('sha256', $request->session()->getId());
    }

    public function changeConsent(Request $request, bool $activate): void
    {
        abort_unless($this->canActivate($request), 404);
        $session = $request->session();
        if ($old = $session->pull('ai')) {
            Cache::forget('ai-consent:'.$old['id']);
        }
        if ($activate) {
            $id = bin2hex(random_bytes(20));
            $session->put('ai', ['scope' => AiScope::owner($request), 'mode' => $this->mode(), 'until' => time() + 3600, 'id' => $id]);
            Cache::put('ai-consent:'.$id, hash('sha256', $session->getId()), 3600);
        }
    }

    public function startProbe(): bool
    {
        return $this->probe = app()->runningInConsole() && $this->mode() === 'verification'
            && $this->ready('assistant') && $this->ready('translation');
    }

    public function jobGrant(): ?string
    {
        if (! $this->consented(request()) || ! $this->available('translation')) {
            return null;
        }
        $expires = min(time() + 180, request()->session()->get('ai.until'));

        $subject = $expires.'.'.request()->session()->get('ai.id').'.'.request()->session()->getId();

        return $subject.'.'.$this->signature($subject);
    }

    public function acceptsGrant(?string $grant): bool
    {
        $this->jobAuthorized = false;
        if (in_array($this->mode(), ['test', 'demo'], true)) {
            return $grant === null;
        }
        [$expires, $id, $session, $signature] = array_pad(explode('.', (string) $grant, 4), 4, '');

        return $this->jobAuthorized = app()->runningInConsole() && in_array($this->mode(), ['developer', 'verification'], true)
            && ctype_digit($expires) && (int) $expires > time() && hash_equals($this->signature($expires.'.'.$id.'.'.$session), $signature)
            && Cache::get('ai-consent:'.$id) === hash('sha256', $session)
            && DB::table('sessions')->where('id', $session)->exists();
    }

    private function signature(string $subject): string
    {
        return hash_hmac('sha256', implode('|', [
            $this->mode(), config('ai.models.translation'), config('ai.key'), $subject,
        ]), config('app.key'));
    }
}
