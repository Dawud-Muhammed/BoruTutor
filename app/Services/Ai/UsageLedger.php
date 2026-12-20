<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiFailure;
use Illuminate\Support\Facades\DB;

final class UsageLedger
{
    private function estimate(int $input, int $output): int
    {
        return config('ai.fake') ? 0 : (int) ceil($input * config('ai.input_rate') + $output * config('ai.output_rate'));
    }

    public function reserve(string $feature, string $owner, string $requestId, string $model): int
    {
        $operation = hash('sha256', $feature."\0".$owner."\0".$requestId);
        $reserve = $this->estimate(config('ai.max_input_tokens'), config('ai.max_output_tokens'));

        return DB::transaction(function () use ($feature, $owner, $model, $operation, $reserve): int {
            // Only the short accounting section is serialized. Never hold this lock during I/O.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('borututor.ai.usage'))");
            if (DB::table('ai_usage')->where('operation', $operation)->exists()) {
                throw new AiFailure('duplicate');
            }
            $actor = DB::table('ai_usage')->where(compact('feature', 'owner'));
            if ((clone $actor)->where('status', 'reserved')->where('created_at', '>', now()->subMinutes(2))->exists()) {
                throw new AiFailure('busy');
            }
            if ($owner === config('ai.probe_owner')
                && DB::table('ai_usage')->where('owner', $owner)->sum('cost_micros') + $reserve > config('ai.live_test_cents') * 10000) {
                throw new AiFailure('limit');
            }
            $day = now()->startOfDay();
            $daily = DB::table('ai_usage')->where('created_at', '>=', $day);
            $limit = config("ai.limits.$feature");
            if (str_starts_with($owner, '0')) {
                $limit = min($limit, config("ai.guest_limit.$feature"));
            }
            if ($actor->where('created_at', '>=', $day)->count() >= $limit
                || (clone $daily)->count() >= config('ai.application_limit')
                || $daily->where('feature', $feature)->sum('cost_micros') + $reserve > config("ai.budget.$feature") * 10000) {
                throw new AiFailure('limit');
            }

            return DB::table('ai_usage')->insertGetId([
                ...compact('feature', 'owner', 'operation', 'model'), 'created_at' => now(), 'status' => 'reserved', 'cost_micros' => $reserve,
            ]);
        });
    }

    /** @param array<string,mixed> $usage */
    public function finish(int $id, string $status, array $usage): void
    {
        $values = ['status' => $status];
        $input = $usage['input_tokens'] ?? null;
        $output = $usage['output_tokens'] ?? null;
        // Keep the full reservation when the provider did not report the cost.
        if (is_int($input) && is_int($output) && min($input, $output) >= 0 && max($input, $output) < 10000000) {
            $values += ['input_tokens' => $input, 'output_tokens' => $output, 'cost_micros' => $this->estimate($input, $output)];
        }
        DB::table('ai_usage')->where('id', $id)->update($values);
    }
}
