<?php

declare(strict_types=1);

namespace App\Queries\Messaging;

use App\Models\User;
use App\Policies\ConversationPolicy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ConversationInbox
{
    private const WINDOW = 30;

    public function __construct(private ConversationPolicy $policy) {}

    private function threads(User $actor): Builder
    {
        // Count the member’s incoming messages together, then expose counts only
        // for currently visible threads. A correlated count rescans the history per row.
        $counts = DB::table('conversation_participants as reader')
            ->join('messages as m', 'm.conversation_id', 'reader.conversation_id')
            ->where('reader.user_id', $actor->id)->where('m.sender_id', '<>', $actor->id)
            ->whereRaw('m.id > coalesce(reader.read_message_id,0)')
            ->groupBy('reader.conversation_id')->selectRaw('reader.conversation_id, count(*) AS unread');

        return $this->policy->visible($actor)->leftJoinSub($counts, 'counts', 'counts.conversation_id', 't.id')
            ->select('t.*')->selectRaw('coalesce(counts.unread,0) AS unread');
    }

    public function unread(User $actor): int
    {
        return (int) DB::query()->fromSub($this->threads($actor), 'threads')->sum('unread');
    }

    /** @return array<string,mixed> */
    public function listing(User $actor, int $page = 1): array
    {
        $rows = $this->threads($actor)->orderByDesc('t.updated_at')->orderByDesc('t.id')->paginate(20, page: $page);

        return ['items' => array_map(self::thread(...), $rows->items()), 'page' => $page, 'last' => $rows->lastPage()];
    }

    /** @return array<string,mixed> */
    private static function thread(stdClass $row): array
    {
        return ['publicId' => $row->public_id, 'kind' => $row->kind, 'name' => $row->name, 'title' => $row->title,
            'group' => $row->kind === 'group' && $row->name !== null ? (string) $row->study_group_id : null, 'context' => $row->link, 'lastAt' => Date::parse($row->updated_at)->toISOString(), 'unread' => (int) $row->unread, 'canSend' => (bool) $row->can_send];
    }

    /** @return array<string,mixed> */
    public function history(User $actor, string $publicId, ?string $before = null, ?string $after = null): array
    {
        $thread = $this->threads($actor)->where('t.public_id', $publicId)->firstOrFail();
        $base = DB::table('messages as m')->where('m.conversation_id', $thread->id);
        $cursor = $before ?? $after;
        if ($cursor !== null) {
            abort_unless((clone $base)->where('m.id', $cursor)->exists(), 422);
        }
        $rows = $base->leftJoin('member_profiles as profile', 'profile.user_id', 'm.sender_id')
            ->when($before, fn ($q) => $q->where('m.id', '<', $before))
            ->when($after, fn ($q) => $q->where('m.id', '>', $after))
            ->orderBy('m.id', $after ? 'asc' : 'desc')->limit(self::WINDOW + 1)
            ->get(['m.id', 'm.body', 'm.sender_id', 'm.created_at', 'profile.display_name']);
        $more = $rows->count() > self::WINDOW;
        $rows = $rows->take(self::WINDOW)->sortBy('id');
        $files = Attachments::files($thread->id, array_values($rows->pluck('id')->all()));
        $items = [];
        foreach ($rows as $row) {
            $items[] = ['id' => (string) $row->id, 'mine' => $actor->id === $row->sender_id,
                'sender' => $row->display_name ?? '', 'body' => Crypt::decryptString($row->body),
                'time' => Date::parse($row->created_at)->toISOString(), 'attachments' => $files[$row->id] ?? []];
        }

        $this->policy->lookup($actor, $publicId);

        return ['thread' => self::thread($thread), 'items' => $items, 'older' => $after !== null || $more,
            'newer' => $before !== null || ($after !== null && $more),
            'readThrough' => $thread->read_message_id === null ? null : (string) $thread->read_message_id];
    }
}
