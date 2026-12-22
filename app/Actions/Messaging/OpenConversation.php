<?php

declare(strict_types=1);

namespace App\Actions\Messaging;

use App\Models\User;
use App\Queries\Messaging\ConversationContexts;
use App\Services\Messaging\ConversationLocks;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class OpenConversation
{
    public function __construct(private ConversationContexts $contexts) {}

    public function execute(User $actor, string $kind, string $context): string
    {
        return DB::transaction(function () use ($actor, $kind, $context) {
            $source = $this->contexts->available($actor, $kind)->where('src.context', $context);
            $record = $source->first();
            abort_unless($record instanceof stdClass, 404);
            ConversationLocks::hold($record);
            $record = $source->first();
            abort_unless($record instanceof stdClass, 404);

            $key = [$kind.'_id' => $record->source_id];
            $created = DB::table('conversations')->insertOrIgnore($key);
            $thread = DB::table('conversations')->where($key)->firstOrFail();
            if ($created) {
                $this->recordParticipants($thread->id, $record);
            }
            abort_unless(DB::table('conversation_participants')->where('conversation_id', $thread->id)
                ->where('user_id', $actor->id)->exists(), 404);

            return $thread->public_id;
        }, 3);
    }

    private function recordParticipants(int $conversation, stdClass $record): void
    {
        $people = [$record->tutor_id => null, $record->customer_id => null];
        if ($record->source === 'booking' && in_array($record->arrangement, ['group', 'family'], true)) {
            $learners = DB::table('request_requirements')->where('revision_id', $record->roster)->distinct()->pluck('user_id');
            $memberships = $record->study_group_id
                ? DB::table('group_memberships')->where('study_group_id', $record->study_group_id)
                    ->where('status', 'active')->whereIn('user_id', $learners)->pluck('id', 'user_id')
                : null;
            foreach ($learners as $learner) {
                $people[$learner] = $memberships[$learner] ?? null;
            }
        }
        $rows = [];
        foreach ($people as $id => $membership) {
            $rows[] = ['conversation_id' => $conversation, 'user_id' => $id, 'group_membership_id' => $membership];
        }
        DB::table('conversation_participants')->insert($rows);
    }
}
