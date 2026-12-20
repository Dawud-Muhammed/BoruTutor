<?php

declare(strict_types=1);

namespace App\Actions\Assistant;

use App\Exceptions\AiFailure;
use App\Models\AssistantConversation;
use App\Models\AssistantExecution;
use App\Models\AssistantMessage;
use App\Models\User;
use App\Services\Ai\AiSafety;
use App\Services\Ai\AiScope;
use App\Services\Assistant\AssistantHistory;
use App\Services\Assistant\AssistantResponder;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class SendAssistantMessage
{
    public function __construct(private AssistantResponder $responder, private Session $session) {}

    /**
     * @param  array{message:string,requestId:string,locale:string,page:string}  $turn
     * @param  Closure():void  $heartbeat
     * @return array{conversation:string,message:array<string,mixed>,deltas:list<string>}
     */
    public function execute(?User $actor, string $owner, ?AssistantConversation $conversation, array $turn, Closure $heartbeat): array
    {
        AiSafety::check($turn['message']);
        $sessionId = $this->session->getId();
        $usage = AiScope::usage($actor, $owner);
        $lock = Cache::lock('assistant:'.$usage, 300);
        if (! $lock->get()) {
            throw new AiFailure('busy');
        }
        $pending = null;
        try {
            if ($conversation) {
                $input = AssistantHistory::input($conversation, $turn['message']);
            } else {
                // A concurrent clear must invalidate even an in-flight first turn.
                $conversation = AssistantConversation::forceCreate([
                    'owner' => $owner, 'user_id' => $actor?->id, 'title' => mb_substr($turn['message'], 0, 60),
                    'expires_at' => now()->addDays(config('ai.retention_days')),
                ]);
                $pending = $conversation;
                $input = [['role' => 'user', 'content' => $turn['message']]];
            }

            $response = $this->responder->respond($actor, $usage, $turn['requestId'], $turn['locale'], $turn['page'], $input, $heartbeat);
            $heartbeat();
            // Sign-out in a second tab can destroy just this session during model I/O.
            if (! $this->session->getHandler()->read($sessionId)) {
                throw new AiFailure('expired');
            }
            $message = DB::transaction(static function () use ($actor, $owner, $conversation, $turn, $response): array {
                $member = $actor?->lockForAccountChange();
                $thread = AssistantConversation::owned($owner, $member)->lockForUpdate()->findOrFail($conversation->id);
                $base = ['conversation_id' => $thread->id, 'locale' => $turn['locale']];
                AssistantMessage::forceCreate($base + ['role' => 'user', 'content' => $turn['message']]);
                $answer = AssistantMessage::forceCreate($base + ['role' => 'assistant', 'content' => $response['text']]);
                $message = ['role' => 'assistant', 'text' => $answer->content, 'locale' => $answer->locale];
                foreach ($response['tools'] as $tool => $result) {
                    $record = ['message_id' => $answer->id, 'tool' => $tool];
                    if ($tool === 'prepare_appearance') {
                        if (! $member || $member->display_revision !== $actor->display_revision) {
                            throw new AiFailure('invalid');
                        }
                        $proposal = AssistantExecution::forceCreate($record + [
                            'appearance' => $result['appearance'], 'revision' => $member->display_revision, 'expires_at' => now()->addMinutes(5),
                        ]);
                        $message['proposal'] = ['id' => $proposal->id, 'appearance' => $proposal->appearance];
                    } else {
                        AssistantExecution::forceCreate($record + ['executed_at' => now()]);
                        if ($tool === 'navigation') {
                            $message['links'] = $result['links'];
                        }
                    }
                }
                $thread->touch();

                return $message;
            });
            $pending = null;

            return ['conversation' => $conversation->id, 'message' => $message, 'deltas' => $response['deltas']];
        } finally {
            $lock->release();
            $pending?->delete();
        }
    }
}
