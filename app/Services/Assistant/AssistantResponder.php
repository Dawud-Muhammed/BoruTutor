<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Exceptions\AiFailure;
use App\Models\User;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiSafety;
use Closure;

final readonly class AssistantResponder
{
    public function __construct(private AiGateway $gateway) {}

    /**
     * @param  list<array{role:string,content:string}>  $input
     * @param  (Closure():void)|null  $heartbeat
     * @return array{text:string,tools:array<string,array<string,mixed>>,deltas:list<string>}
     */
    public function respond(?User $actor, string $owner, string $requestId, string $locale, string $page, array $input, ?Closure $heartbeat = null): array
    {
        foreach ($input as $turn) {
            AiSafety::check($turn['content']);
            if (! in_array($turn['role'], ['user', 'assistant'], true)) {
                throw new AiFailure('invalid');
            }
        }
        $tools = new AssistantTools($actor, $locale);
        $payload = [
            'instructions' => AssistantKnowledge::instructions($actor, $locale, $page),
            'input' => $input,
            'tools' => $tools->definitions(),
            'parallel_tool_calls' => false,
            'include' => ['reasoning.encrypted_content'],
        ];
        $results = [];
        $limit = min(3, max(0, (int) config('ai.max_tool_calls')));
        for ($round = 0; $round <= $limit; $round++) {
            if ($round === $limit) {
                $payload['tool_choice'] = 'none';
            }
            $heartbeat?->__invoke();
            $chunks = [];
            $response = $this->gateway->generate('assistant', $owner, $requestId.':'.$round, $payload, static function (string $delta) use (&$chunks): void {
                $chunks[] = $delta;
            }, $heartbeat);
            $text = '';
            $call = null;
            foreach ($response['output'] as $item) {
                switch ($item['type'] ?? null) {
                    case 'message':
                        $text .= self::messageText($item);
                        break;
                    case 'reasoning':
                        // Stateless reasoning models may require the opaque item on the next tool turn.
                        if (is_string($item['encrypted_content'] ?? null)) {
                            $payload['input'][] = ['type' => 'reasoning', 'summary' => [], 'encrypted_content' => $item['encrypted_content']];
                        }
                        break;
                    case 'function_call':
                        if ($call !== null || $round >= $limit || ! is_string($item['name'] ?? null)
                            || ! is_string($item['arguments'] ?? null) || ! is_string($item['call_id'] ?? null)
                            || ! preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $item['call_id']) || isset($results[$item['name']])) {
                            throw new AiFailure('invalid');
                        }
                        $call = ['type' => 'function_call', 'name' => $item['name'], 'arguments' => $item['arguments'], 'call_id' => $item['call_id']];
                        break;
                    default:
                        throw new AiFailure('invalid');
                }
            }

            if ($call === null) {
                AiSafety::check($text);
                if (mb_strlen($text) > 4000 || preg_match('~(?:^|\s)/[a-z]|\b[\w-]+\.(?:com|net|org|io|et)\b|\b(?:i have|i.ve|successfully) (?:changed|saved|updated|paid|booked|approved|transferred|refunded)|(?:booking|tutor|transaction) (?:id|#)\s*\d~iu', $text)) {
                    throw new AiFailure('unsafe');
                }

                return ['text' => $text, 'tools' => $results, 'deltas' => implode('', $chunks) === $text ? $chunks : [$text]];
            }
            $result = $tools->execute($call['name'], $call['arguments']);
            $results[$call['name']] = $result;
            $payload['input'][] = $call;
            $payload['input'][] = ['type' => 'function_call_output', 'call_id' => $call['call_id'], 'output' => json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
        }

        throw new AiFailure('invalid');
    }

    /** @param array<string,mixed> $item */
    private static function messageText(array $item): string
    {
        if (($item['role'] ?? 'assistant') !== 'assistant' || ! is_array($item['content'] ?? null)) {
            throw new AiFailure('invalid');
        }
        $text = '';
        foreach ($item['content'] as $block) {
            if (($block['type'] ?? null) !== 'output_text' || ! is_string($block['text'] ?? null)) {
                throw new AiFailure('invalid');
            }
            $text .= $block['text'];
        }

        return $text;
    }
}
