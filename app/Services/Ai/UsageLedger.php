<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiFailure;
use Illuminate\Support\Facades\DB;

final class UsageLedger
{
    public function __construct(private readonly AiAccess $access) {}

    public static function verificationCap(): int
    {
        return min(10, max(0, config('ai.live_test_cents'))) * 10000;
    }

    public function reserve(string $feature, string $owner, string $requestId, string $model): int
    {
        $operation = hash('sha256', $feature."\0".$owner."\0".$requestId);
        $reserve = AiPricing::reserve();
        $mode = $this->access->mode();

        return DB::transaction(function () use ($feature, $owner, $model, $operation, $reserve, $mode): int {
            // Only the short accounting section is serialized. Never hold this lock during I/O.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('borututor.ai.usage'))");
            if (DB::table('ai_usage')->where('operation', $operation)->exists()) {
                throw new AiFailure('duplicate');
            }
            $actor = DB::table('ai_usage')->where(compact('feature', 'owner'));
            if ((clone $actor)->where('status', 'reserved')->where('created_at', '>', now()->subMinutes(2))->exists()) {
                throw new AiFailure('busy');
            }
            if ($mode === 'verification'
                && DB::table('ai_usage')->where('mode', $mode)->sum('cost_micros') + $reserve > self::verificationCap()) {
                throw new AiFailure('limit');
            }
            $day = now()->startOfDay();
            $daily = DB::table('ai_usage')->where('created_at', '>=', $day);
            if (in_array($mode, ['verification', 'developer'], true)) {
                $actor->where('mode', $mode);
                $daily->where('mode', $mode);
            }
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
                ...compact('feature', 'owner', 'operation', 'model', 'mode'), 'created_at' => now(), 'status' => 'reserved', 'cost_micros' => $reserve,
            ]);
        });
    }

    /** @param array<string,mixed> $usage */
    public function finish(int $id, string $status, array $usage, ?ProviderTrace $trace = null): void
    {
        $known = ['succeeded', 'unavailable', 'invalid', 'unsafe', 'stopped', 'limit', 'busy', 'duplicate'];
        $values = [
            'status' => in_array($status, $known, true) ? $status : 'unavailable',
            'failure' => $status === 'succeeded' ? null : $status,
        ];
        // Unknown usage keeps the original reservation, including on disconnect.
        $values += AiPricing::charge($usage) + ($trace?->metrics() ?? []);
        DB::table('ai_usage')->where('id', $id)->where('status', 'reserved')->update($values);
    }
}
