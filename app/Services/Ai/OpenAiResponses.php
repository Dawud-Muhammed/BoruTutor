<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Exceptions\AiFailure;
use Closure;
use Illuminate\Support\Facades\Http;
use JsonException;
use Psr\Http\Message\StreamInterface;
use Throwable;

final class OpenAiResponses implements AiProvider
{
    public function respond(array $payload, ?Closure $onDelta = null, ?ProviderTrace $trace = null): array
    {
        if (! AiGateway::patched() || ! filled(config('ai.key')) || config('ai.fake') !== false) {
            throw new AiFailure('unavailable');
        }
        $stream = $onDelta !== null;
        $deadline = microtime(true) + 28;
        try {
            // One HTTP attempt per reservation. Even a disconnected request may be billable.
            $response = Http::withToken(config('ai.key'))->withoutRedirecting()->asJson()
                ->accept($stream ? 'text/event-stream' : 'application/json')
                ->connectTimeout(5)->timeout(28)->withOptions(['stream' => true, 'read_timeout' => 15, 'verify' => true])
                ->post('https://api.openai.com/v1/responses', ['store' => false, 'stream' => $stream] + $payload);
            $trace?->headers($response->header('x-request-id'));
            $body = $response->toPsrResponse()->getBody();
            try {
                if (! $response->successful()) {
                    $error = json_decode($body->read(16384), true);
                    throw self::failure($response->status(), $error['error']['code'] ?? $error['error']['type'] ?? null);
                }

                return $this->read($body, $onDelta, $trace, $deadline);
            } finally {
                $body->close();
            }
        } catch (AiFailure $e) {
            throw $e;
        } catch (JsonException) {
            throw new AiFailure('invalid');
        } catch (Throwable $error) {
            // Do not chain exceptions containing credentials, prompts or transport details.
            $timeout = preg_match('/timed? ?out|curl error 28/i', $error->getMessage()) || microtime(true) >= $deadline;
            throw new AiFailure($timeout ? 'timeout' : 'network');
        }
    }

    private static function failure(int $status, mixed $code): AiFailure
    {
        return new AiFailure(match (true) {
            $status === 401 || $code === 'invalid_api_key' => 'credentials',
            in_array($code, ['model_not_found', 'model_not_available', 'model_access_denied', 'unsupported_model'], true) => 'model',
            $status === 403 || $code === 'insufficient_permissions' => 'permission',
            $status === 404 => 'model',
            in_array($code, ['insufficient_quota', 'credit_balance_exhausted', 'billing_hard_limit_reached',
                'organization_spend_limit_exceeded', 'project_spend_limit_exceeded', 'api_key_spend_limit_exceeded',
                'organization_usage_limit_exceeded'], true) => 'credits',
            $status === 429 || $code === 'rate_limit_exceeded' => 'rate',
            $status === 400 || $status === 422 => 'parameters',
            $status === 408 || $status === 504 => 'timeout',
            default => 'unavailable',
        });
    }

    /**
     * @param  (Closure(string):void)|null  $onDelta
     * @return array<string,mixed>
     */
    private function read(StreamInterface $body, ?Closure $onDelta, ?ProviderTrace $trace, float $deadline): array
    {
        $bytes = 0;
        $buffer = '';
        while (! $body->eof()) {
            if (connection_aborted()) {
                throw new AiFailure('stopped');
            }
            if (microtime(true) > $deadline) {
                throw new AiFailure('timeout');
            }
            $chunk = $body->read(4096);
            $bytes += strlen($chunk);
            if ($chunk === '') {
                break;
            }
            if ($bytes > 1048576) {
                throw new AiFailure('invalid');
            }
            $buffer .= $chunk;
            if (! $onDelta) {
                $trace?->received();

                continue;
            }
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
                if (! str_starts_with($line, 'data:')) {
                    continue;
                }
                $event = json_decode(substr($line, 5), true, 32, JSON_THROW_ON_ERROR);
                $type = $event['type'] ?? '';
                $trace?->received($type === 'response.output_text.delta');
                if ($type === 'response.output_text.delta' && is_string($event['delta'] ?? null)) {
                    $onDelta($event['delta']);
                } elseif (in_array($type, ['response.completed', 'response.incomplete'], true) && is_array($event['response'] ?? null)) {
                    return $event['response'];
                } elseif ($type === 'error' || $type === 'response.failed') {
                    throw self::failure(500, $event['response']['error']['code'] ?? $event['code'] ?? null);
                }
            }
        }
        if ($onDelta) {
            throw new AiFailure('interrupted');
        }
        $data = json_decode($buffer, true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new AiFailure('invalid');
        }

        return $data;
    }
}
