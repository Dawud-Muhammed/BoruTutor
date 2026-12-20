<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Contracts\AiProvider;
use App\Services\Ai\ProviderTrace;
use Closure;
use RuntimeException;

final class ScriptedProvider implements AiProvider
{
    public array $requests = [];

    public function __construct(private array $steps) {}

    public function respond(array $payload, ?Closure $onDelta = null, ?ProviderTrace $trace = null): array
    {
        $this->requests[] = $payload;
        $step = array_shift($this->steps);
        if ($step instanceof Closure) {
            $step = $step();
        }
        if ($step === null) {
            throw new RuntimeException('Provider failed with a private diagnostic');
        }
        if (is_string($step)) {
            foreach (mb_str_split($step, 7) as $part) {
                $onDelta?->__invoke($part);
            }
            $step = ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $step]]];
        }

        return ['output' => array_is_list($step) ? $step : [$step], 'usage' => ['input_tokens' => 12, 'output_tokens' => 8]];
    }

    public static function call(string $name, string $arguments = '{}'): array
    {
        return ['type' => 'function_call', 'name' => $name, 'call_id' => 'fixture_call', 'arguments' => $arguments];
    }
}
