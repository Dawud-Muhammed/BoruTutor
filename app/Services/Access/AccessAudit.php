<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\ReviewPermission;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AccessAudit
{
    public const REASONS = ['team', 'coverage', 'security', 'correction', 'other'];

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    public function record(?User $actor, string $action, string $target, int|string|null $reference = null, array $before = [], array $after = [], ?string $reason = null, string $outcome = 'success', ?string $requestId = null): int
    {
        return DB::table('access_events')->insertGetId([
            'actor_id' => $actor?->id,
            'category' => $actor?->category->value,
            'action' => $action,
            'target' => $target,
            'reference' => $reference !== null && ctype_digit((string) $reference) ? (string) $reference : null,
            'before' => $this->snapshot($before),
            'after' => $this->snapshot($after),
            'reason' => in_array($reason, self::REASONS, true) ? $reason : null,
            'outcome' => $outcome,
            'request_id' => $requestId ?? request()->attributes->get('request_id') ?? Str::uuid()->toString(),
            'created_at' => now(),
        ]);
    }

    /** Preserve one Staff history entry per grant, even for a role-wide archive. */
    public function revocations(User $owner, Builder $grants, string $reason): void
    {
        $entries = (clone $grants)->selectRaw(<<<'SQL'
            ?, ?, 'grant.revoked', 'staff', staff_id::text,
            jsonb_strip_nulls(jsonb_build_object('grant_id', id, 'role_id', role_id, 'record_id', record_id, 'queue_id', queue_id)),
            '{}'::jsonb, ?, 'success', ?, ?
            SQL, [
            $owner->id, $owner->category->value,
            in_array($reason, self::REASONS, true) ? $reason : null,
            request()->attributes->get('request_id') ?? Str::uuid()->toString(), now(),
        ]);
        DB::table('access_events')->insertUsing([
            'actor_id', 'category', 'action', 'target', 'reference', 'before', 'after', 'reason', 'outcome', 'request_id', 'created_at',
        ], $entries);
    }

    /** @param array<string,mixed> $state */
    private function snapshot(array $state): string
    {
        $safe = [];
        foreach (['role_id', 'queue_id', 'record_id', 'grant_id', 'staff_id', 'version', 'request_revision'] as $key) {
            if (isset($state[$key]) && is_int($state[$key])) {
                $safe[$key] = $state[$key];
            }
        }
        if (isset($state['archived']) && is_bool($state['archived'])) {
            $safe['archived'] = $state['archived'];
        }
        if (in_array($state['status'] ?? null, ['pending', 'active', 'suspended', 'enrolling', 'cancelled', 'reserved', 'confirmed', 'voluntary', 'expired', 'replaced', 'review'], true)) {
            $safe['status'] = $state['status'];
        }
        if (in_array($state['side'] ?? null, ['tutor', 'customer', 'system'], true)) {
            $safe['side'] = $state['side'];
        }
        if (is_array($state['abilities'] ?? null)) {
            $safe['abilities'] = [];
            foreach (ReviewPermission::cases() as $permission) {
                if (in_array($permission->value, $state['abilities'], true)) {
                    $safe['abilities'][] = $permission->value;
                }
            }
        }

        return json_encode((object) $safe, JSON_THROW_ON_ERROR);
    }
}
