<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Exceptions\AiFailure;
use Closure;
use Composer\InstalledVersions;
use Throwable;

final readonly class AiGateway
{
    public function __construct(private AiProvider $provider, private UsageLedger $ledger) {}

    public function available(string $feature): bool
    {
        if (! in_array($feature, ['assistant', 'translation'], true) || config("ai.$feature") !== true) {
            return false;
        }
        if (config('ai.fake')) {
            return app()->environment('testing') || (app()->isLocal() && config('ai.demo') === true);
        }

        return ! app()->environment('testing') && config("ai.privacy.$feature") === true
            && self::patched() && filled(config('ai.key')) && preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/D', $this->model($feature)) === 1
            && config('ai.input_rate') > 0 && config('ai.output_rate') > 0;
    }

    public static function patched(): bool
    {
        $version = InstalledVersions::getVersion('guzzlehttp/guzzle');

        return $version && version_compare($version, '8.8.1', '>=');
    }

    public function model(string $feature): string
    {
        return config('ai.fake') ? 'simulation' : (string) config("ai.models.$feature");
    }

    /**
     * @param  array<string,mixed>  $payload
     * @param  (Closure(string):void)|null  $onDelta
     * @return array<string,mixed>
     */
    public function generate(string $feature, string $owner, string $requestId, array $payload, ?Closure $onDelta = null, ?Closure $heartbeat = null): array
    {
        if (! $this->available($feature)) {
            throw new AiFailure('unavailable');
        }
        $model = $this->model($feature);
        $allowed = ['input', 'instructions', 'text', 'tools', 'tool_choice', 'parallel_tool_calls', 'include'];
        if ($requestId === '' || strlen($requestId) > 160 || array_diff(array_keys($payload), $allowed)
            || ($feature === 'translation' && isset($payload['tools'])) || empty($payload['input'])) {
            throw new AiFailure('invalid');
        }
        // A byte bound is conservative for UTF-8 BPE. Reserve framing overhead too.
        $bytes = strlen(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($bytes + 512 > config('ai.max_input_tokens') || config('ai.max_output_tokens') < 1) {
            throw new AiFailure('limit');
        }
        $id = $this->ledger->reserve($feature, $owner, $requestId, $model);
        $usage = [];
        $status = 'unavailable';
        try {
            $parts = [];
            $buffer = $onDelta ? static function (string $part) use (&$parts, $heartbeat): void {
                $heartbeat?->__invoke();
                $parts[] = $part;
            } : null;
            $response = $this->provider->respond($payload + [
                'model' => $model, 'store' => false, 'max_output_tokens' => config('ai.max_output_tokens'),
                'stream' => $onDelta !== null,
            ], $buffer);
            $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];
            if (($response['status'] ?? 'completed') !== 'completed' || ! is_array($response['output'] ?? null) || ! $response['output']) {
                throw new AiFailure('invalid');
            }
            if ($feature === 'assistant') {
                $this->publish($response['output'], $parts, $onDelta);
            }
            $status = 'succeeded';

            return $response;
        } catch (AiFailure $e) {
            $status = $e->reason;
            throw $e;
        } catch (Throwable) {
            throw new AiFailure('unavailable');
        } finally {
            $this->ledger->finish($id, $status, $usage);
        }
    }

    /**
     * Model text stays private until the final event agrees with the stream.
     *
     * @param  array<array-key,mixed>  $output
     * @param  list<string>  $parts
     * @param  (Closure(string):void)|null  $onDelta
     */
    private function publish(array $output, array $parts, ?Closure $onDelta): void
    {
        $text = '';
        foreach ($output as $item) {
            if (($item['type'] ?? '') === 'function_call') {
                return;
            }
            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? '') !== 'output_text' || ! is_string($part['text'] ?? null)) {
                    throw new AiFailure('invalid');
                }
                $text .= $part['text'];
            }
        }
        AiSafety::check($text);
        if (! $onDelta) {
            return;
        }
        if ($parts && implode('', $parts) !== $text) {
            throw new AiFailure('invalid');
        }
        foreach ($parts ?: [$text] as $delta) {
            $onDelta($delta);
        }
    }
}
