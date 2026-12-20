<?php

declare(strict_types=1);

namespace App\Queries\Access;

use App\Enums\AccountCategory;
use App\Enums\ReviewPermission;
use App\Models\User;
use App\Services\Access\Authority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class StaffReviews
{
    public function __construct(private Authority $authority, private AccessDirectory $directory) {}

    /** @return array<string,mixed> */
    public function listing(User $actor, string $q = '', string $queue = ''): array
    {
        abort_unless($actor->category === AccountCategory::Staff && $actor->privilegedReady(), 403);
        $counts = $this->authority->reviews($actor)->select('queue_id')->selectRaw('count(*) AS total')->groupBy('queue_id')->pluck('total', 'queue_id');
        $queues = $this->authority->queues($actor)->get()->map(static fn ($item) => [
            'id' => $item->id, 'name' => $item->name, 'count' => $counts->get($item->id, 0),
        ]);
        $records = $this->records($actor);
        if ($q !== '') {
            $records->where('r.title', 'ilike', Pages::search($q));
        }
        if ($queue !== '') {
            abort_unless($queues->contains('id', (int) $queue), 404);
            $records->where('r.queue_id', (int) $queue);
        }

        return ['queues' => $queues, 'records' => Pages::present($records->orderBy('r.id')->paginate(12), self::item(...)),
            'grants' => $this->directory->grants($actor)];
    }

    /** @return array<string,mixed> */
    public function detail(User $actor, int $id): array
    {
        $this->authority->record($actor, $id);

        return self::item($this->records($actor)->where('r.id', $id)->firstOrFail());
    }

    private function records(User $actor): Builder
    {
        return DB::query()->fromSub($this->authority->reviews($actor), 'r')->join('review_queues as q', 'q.id', '=', 'r.queue_id')
            ->select(['r.id', 'r.title', 'r.queue_id', 'r.checked_at', 'q.name as queue'])
            ->selectSub($this->authority->reviews($actor, ReviewPermission::Review->value)
                ->whereColumn('review_records.id', 'r.id')->selectRaw('true')->limit(1), 'can_check');
    }

    /** @return array<string,mixed> */
    private static function item(stdClass $row): array
    {
        return ['id' => $row->id, 'name' => $row->title, 'queue' => ['id' => $row->queue_id, 'name' => $row->queue],
            'checked' => $row->checked_at ? Date::parse($row->checked_at)->toISOString() : null, 'canCheck' => (bool) $row->can_check];
    }
}
