<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Exceptions\AiFailure;
use Closure;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use Throwable;

final class OpenAiResponses implements AiProvider
{
    public function respond(array $payload, ?Closure $onDelta = null): array
    {
        if (! AiGateway::patched() || ! filled(config('ai.key')) || config('ai.fake')) {
            throw new AiFailure('unavailable');
        }
        $stream = $onDelta !== null;
        try {
            $client = Http::withToken(config('ai.key'))->withoutRedirecting()->asJson()
                ->accept($stream ? 'text/event-stream' : 'application/json')
                ->connectTimeout(4)->timeout(28)->withOptions(['stream' => true, 'read_timeout' => 10, 'verify' => true]);
            $attempt = 0;
            while (true) {
                $response = $client->post('https://api.openai.com/v1/responses', ['store' => false, 'stream' => $stream] + $payload);
                $body = $response->toPsrResponse()->getBody();
                try {
                    if ($response->successful()) {
                        return $this->read($body, $onDelta);
                    }
                    // Only retry an explicit rejection. Ambiguous disconnects might already have been billed.
                    if ($response->status() !== 429 || $attempt++ > 0 || (int) $response->header('Retry-After') > 1) {
                        throw new AiFailure($response->status() === 429 ? 'limit' : 'unavailable');
                    }
                } finally {
                    $body->close();
                }
                usleep(1000000 + random_int(0, 100000));
            }
        } catch (AiFailure $e) {
            throw $e;
        } catch (Throwable) {
            // Transport exceptions can contain request and response bodies.
            throw new AiFailure('unavailable');
        }
    }

    /**
     * @param  (Closure(string):void)|null  $onDelta
     * @return array<string,mixed>
     */
    private function read(StreamInterface $body, ?Closure $onDelta): array
    {
        $deadline = microtime(true) + 28;
        $bytes = 0;
        $buffer = '';
        while (! $body->eof()) {
            if (connection_aborted() || microtime(true) > $deadline) {
                throw new AiFailure('stopped');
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
                if ($type === 'response.output_text.delta' && is_string($event['delta'] ?? null)) {
                    $onDelta($event['delta']);
                } elseif ($type === 'response.completed' && is_array($event['response'] ?? null)) {
                    return $event['response'];
                } elseif (in_array($type, ['error', 'response.incomplete', 'response.failed'], true)) {
                    throw new AiFailure('unavailable');
                }
            }
        }
        $data = ! $onDelta ? json_decode($buffer, true, 32, JSON_THROW_ON_ERROR) : null;
        if (! is_array($data)) {
            throw new AiFailure('invalid');
        }

        return $data;
    }
}
