<?php

declare(strict_types=1);

namespace App\Queries\Access;

use App\Models\User;
use App\Services\Access\Authority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class AuditHistory
{
    public function __construct(private Authority $authority) {}

    private const FIELDS = ['role_id' => 'role', 'queue_id' => 'queue', 'grant_id' => 'assignments', 'record_id' => 'record', 'staff_id' => 'staff',
        'version' => 'revision', 'abilities' => 'permissions', 'archived' => 'archived', 'status' => 'status'];

    private static function key(string $action): string
    {
        if ($action === 'content.suggestion') {
            return 'aiSiteSuggestion';
        }

        return 'event'.str_replace('.', '', ucwords($action, '.'));
    }

    /** @return array<string,array<string>> */
    private static function changes(string $json): array
    {
        $out = [];
        foreach (json_decode($json, true, flags: JSON_THROW_ON_ERROR) as $field => $value) {
            if (! isset(self::FIELDS[$field])) {
                continue;
            }
            $out[self::FIELDS[$field]] = match ($field) {
                'abilities' => array_map(AccessDirectory::label(...), $value),
                'archived' => [$value ? 'archived' : 'active'],
                default => [$value === null ? 'none' : (string) $value],
            };
        }

        return $out;
    }

    /** @return array<string,mixed> */
    private static function event(stdClass $event): array
    {
        return ['id' => $event->id, 'actor' => $event->category ?? 'systemActor', 'actorId' => $event->actor_id,
            'action' => self::key($event->action), 'target' => match ($event->target) {
                'basic' => 'prBasic','tutor' => 'prTutor','evidence' => 'prEvidence','content' => 'publicContent','conditions' => 'comConditions', 'review' => 'record','access' => 'permissions',default => $event->target
            },
            'reference' => $event->reference, 'reason' => $event->reason, 'outcome' => $event->outcome === 'failed' ? 'operationFailed' : $event->outcome,
            'before' => self::changes($event->before), 'after' => self::changes($event->after), 'time' => Date::parse($event->created_at)->toISOString()];
    }

    /** @return array<string,mixed> */
    public function listing(User $actor, string $term, string $outcome): array
    {
        $this->authority->owner($actor);
        $query = DB::table('access_events')->whereNotIn('target', ['participation', 'marketplace'])->orderByDesc('id');
        if ($outcome !== '') {
            $query->where('outcome', $outcome);
        }
        if ($term !== '') {
            $pattern = Pages::search($term);
            $localized = DB::table('access_events')->whereNotIn('target', ['participation', 'marketplace'])->distinct()->pluck('action')->filter(
                static function (string $action) use ($term): bool {
                    $group = match (strstr($action, '.', true)) {
                        'verification','profile','evidence' => 'verification','content' => 'publishing', 'commission' => 'commission', 'conditions' => 'commercial', 'branding' => 'branding', default => 'governance',
                    };

                    if ($action === 'content.suggestion') {
                        $group = 'ai';
                    }

                    return mb_stripos(__($group.'.'.self::key($action)), $term) !== false;
                }
            );
            $query->where(static fn (Builder $b) => $b->where('action', 'ilike', $pattern)->orWhereIn('action', $localized)
                ->orWhere('target', 'ilike', $pattern)->orWhere('reference', $term)->orWhereRaw('actor_id::text = ?', [$term]));
        }

        return Pages::present($query->paginate(15), self::event(...));
    }

    /** @return array<int,array<string,mixed>> */
    public function latest(User $actor, ?int $staff = null, bool $assignments = false): array
    {
        $this->authority->owner($actor);
        $query = DB::table('access_events')->whereNotIn('target', ['participation', 'marketplace'])->orderByDesc('id');
        if ($staff !== null) {
            $query->where(static fn (Builder $b) => $b->where('target', 'staff')->where('reference', (string) $staff))
                ->orWhere('actor_id', $staff)->orWhere('after->staff_id', $staff)->orWhere('before->staff_id', $staff);
        }
        if ($assignments) {
            $query->whereIn('action', ['grant.assigned', 'grant.revoked', 'review.assigned']);
        }

        return $query->limit(6)->get()->map(self::event(...))->values()->all();
    }
}
