<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Queries\Messaging\ConversationSources;
use App\Queries\ParticipantAuthority;
use App\Services\Messaging\ConversationLocks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final readonly class ConversationPolicy
{
    public function __construct(private ConversationSources $sources, private ParticipantAuthority $members) {}

    /** Apply this scope before counting, paginating, reading history or serving media. */
    public function visible(User $actor): Builder
    {
        $rows = ConversationSources::link($this->sources->members())
            ->join('conversations as thread', 'thread.id', 'cp.conversation_id')
            ->where('cp.user_id', $actor->id)
            ->whereIn('cp.user_id', $this->members->eligibleMembers()->where('session_version', $actor->session_version))
            ->addSelect('thread.*', 'cp.read_message_id')
            ->selectRaw('CASE WHEN src.tutor_id<>? THEN teacher.display_name END AS name', [$actor->id]);

        return DB::query()->fromSub($rows, 't');
    }

    public function lookup(User $actor, string $publicId, bool $write = false): stdClass
    {
        abort_unless(Str::isUuid($publicId), 404);
        $row = $this->visible($actor)->where('t.public_id', $publicId)
            ->when($write, fn (Builder $q) => $q->where('t.can_send', true))->first();
        abort_unless($row instanceof stdClass, 404);

        return $row;
    }

    public function lock(User $actor, string $publicId, bool $write = true): stdClass
    {
        $thread = $this->lookup($actor, $publicId, $write);
        ConversationLocks::hold($thread);
        DB::table('conversations')->where('id', $thread->id)->lockForUpdate()->firstOrFail();

        return $this->lookup($actor, $publicId, $write);
    }

    /** @return list<int> Current audience, including the sender. */
    public function recipients(stdClass $thread): array
    {
        $ids = $this->sources->members()->where('cp.conversation_id', $thread->id)
            ->whereIn('cp.user_id', $this->members->eligibleMembers())
            ->select('cp.user_id')->orderBy('cp.user_id')->pluck('cp.user_id');

        return array_values($ids->all());
    }
}
