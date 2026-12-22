<?php

declare(strict_types=1);

namespace App\Queries\Messaging;

use App\Models\User;
use App\Queries\ParticipantAuthority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class ConversationContexts
{
    public function __construct(private ConversationSources $sources, private ParticipantAuthority $members) {}

    public function available(User $actor, ?string $source = null): Builder
    {
        $member = $this->members->eligibleMembers()->where('id', $actor->id)->where('session_version', $actor->session_version);
        $roster = DB::table('request_requirements as participant')
            ->whereColumn('participant.revision_id', 'v.id')->where('participant.user_id', $actor->id);

        return $this->sources->eligible($source)
            ->whereExists($member)
            ->where(fn (Builder $q) => $q->where('src.tutor_id', $actor->id)->orWhere('r.customer_id', $actor->id)
                ->orWhere(fn (Builder $q) => $q->where('src.source', 'booking')->whereIn('v.kind', ['family', 'group'])->whereExists($roster)));
    }

    /** @return array{items:array<int,array<string,mixed>>,page:int,last:int} */
    public function page(User $actor, int $page = 1): array
    {
        $choices = ConversationSources::link($this->available($actor))
            ->whereNull('src.conversation_id')->orderByDesc('src.request_id')->orderBy('src.source')->orderByDesc('src.source_id')
            ->paginate(20, page: $page);
        $items = [];
        foreach ($choices as $row) {
            $items[] = ['kind' => $row->source, 'context' => $row->context, 'title' => $row->title,
                'name' => $row->tutor_id === $actor->id ? null : $row->display_name, 'link' => $row->link];
        }

        return ['items' => $items, 'page' => $choices->currentPage(), 'last' => $choices->lastPage()];
    }

    /** @param array<int,int> $ids
     * @return array<int,array{kind:string,context:string}> */
    public function actions(User $actor, string $kind, array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $contexts = $this->available($actor, $kind)->whereIn('src.source_id', $ids)
            ->select('src.source_id', 'src.context')->get();
        $actions = [];
        foreach ($contexts as $row) {
            $actions[$row->source_id] = ['kind' => $kind, 'context' => $row->context];
        }

        return $actions;
    }
}
