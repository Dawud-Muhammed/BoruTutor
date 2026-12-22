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
use App\Services\Assistant\AgreementGuidance;
use App\Services\Assistant\AssistantHistory;
use App\Services\Assistant\AssistantResponder;
use App\Services\Assistant\BookingGuidance;
use App\Services\Assistant\DiscoveryGuidance;
use App\Services\Assistant\MessageGuidance;
use App\Services\Assistant\ParticipationGuidance;
use App\Services\Assistant\WorkGuidance;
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
        $communication = MessageGuidance::applies($turn['message'], $turn['page']);
        $bookings = ! $communication && BookingGuidance::applies($turn['message'], $turn['page']);
        $agreement = ! $communication && ! $bookings && AgreementGuidance::applies($turn['message'], $turn['page']);
        $work = $communication || $bookings || $agreement ? null : WorkGuidance::topic($turn['message'], $turn['page']);
        $topic = $communication || $bookings || $agreement || $work !== null ? null : ParticipationGuidance::topic($turn['message'], $turn['page']);
        if ($topic === null) {
            AiSafety::question($turn['message']);
        } else {
            ParticipationGuidance::screen($turn['message']);
        }
        $discovery = ! $communication && ! $bookings && ! $agreement && $work === null && $topic === null ? DiscoveryGuidance::topic($turn['message'], $turn['page']) : null;
        $fresh = $actor?->fresh();
        if (($actor && (! $fresh?->isEligible() || $fresh->session_version !== $actor->session_version || $fresh->access_version !== $actor->access_version || $fresh->category !== $actor->category))
            || ! hash_equals(AiScope::forActor($fresh, $this->session->getId()), $owner)
            || ($conversation && ! AssistantConversation::owned($owner, $actor)->whereKey($conversation->id)->exists())) {
            throw new AiFailure('expired');
        }
        $sessionId = $this->session->getId();
        $usage = AiScope::usage($actor, $owner);
        $provider = config('ai.fake') ? 'simulated' : 'live';
        $lock = Cache::lock('assistant:'.$usage, 300);
        if (! $lock->get()) {
            throw new AiFailure('busy');
        }
        $pending = null;
        try {
            $question = $turn['message'];
            if ($communication) {
                $turn['message'] = __('communication.msgTitle', [], $turn['locale']);
            } elseif ($bookings) {
                $turn['message'] = __('bookings.bkTitle', [], $turn['locale']);
            } elseif ($agreement) {
                $turn['message'] = __('agreements.agTitle', [], $turn['locale']);
            } elseif ($work !== null) {
                $turn['message'] = __('marketplace.jobsFind', [], $turn['locale']);
            } elseif ($discovery !== null) {
                $turn['message'] = __('ai.aiSearchQuestion', [], $turn['locale']);
            } elseif ($topic !== null) {
                // A private name or a pasted concern must never appear in titles or chat history.
                $turn['message'] = __('ai.aiParticipationQuestion', [], $turn['locale']);
            }
            if (! $conversation) {
                // A concurrent clear must invalidate even an in-flight first turn.
                $conversation = AssistantConversation::forceCreate([
                    'owner' => $owner, 'user_id' => $actor?->id, 'title' => mb_substr($turn['message'], 0, 60),
                    'expires_at' => now()->addDays(config('ai.retention_days')),
                ]);
                $pending = $conversation;
            }

            $authorizeTool = function () use ($sessionId, $actor, $owner, $conversation): void {
                $member = $actor ? User::find($actor->id) : null;
                if (! $this->session->getHandler()->read($sessionId)
                    || ($actor && (! $member?->isEligible() || ! hash_equals(AiScope::forActor($member), $owner)))
                    || ! AssistantConversation::owned($owner, $member)->whereKey($conversation->id)->exists()) {
                    throw new AiFailure('expired');
                }
            };
            if ($communication) {
                $authorizeTool();
                $response = MessageGuidance::answer($actor, $question, $turn['locale']);
            } elseif ($bookings) {
                $authorizeTool();
                $response = app(BookingGuidance::class)->answer($actor, $question, $turn['page'], $turn['locale']);
            } elseif ($agreement) {
                $authorizeTool();
                $response = app(AgreementGuidance::class)->answer($actor, $question, $turn['page'], $turn['locale']);
            } elseif ($work !== null) {
                $authorizeTool();
                $response = $this->responder->work($actor, $work, $question, $turn['locale']);
            } elseif ($discovery !== null) {
                $authorizeTool();
                $response = $this->responder->discovery($actor, $discovery, $question, $turn['locale']);
            } elseif ($topic !== null) {
                $authorizeTool();
                $response = $this->responder->participation($actor, $topic, $question, $turn['locale']);
            } else {
                $input = $pending ? [['role' => 'user', 'content' => $question]]
                    : AssistantHistory::input($conversation, $question, $provider);
                $response = $this->responder->respond($actor, $usage, $turn['requestId'], $turn['locale'], $turn['page'], $input, $heartbeat, $authorizeTool);
            }
            $heartbeat();
            // Sign-out in a second tab can destroy just this session during model I/O.
            if (! $this->session->getHandler()->read($sessionId)) {
                throw new AiFailure('expired');
            }
            if (isset($response['tools']['help']['locale'])) {
                // AssistantHistory only replays turns from the current AI provider.
                $provider = 'site';
            }
            $message = DB::transaction(static function () use ($actor, $owner, $conversation, $turn, $response, $provider): array {
                $member = $actor?->lockForAccountChange();
                if ($member && ! hash_equals(AiScope::forActor($member), $owner)) {
                    throw new AiFailure('expired');
                }
                $thread = AssistantConversation::owned($owner, $member)->lockForUpdate()->findOrFail($conversation->id);
                $base = ['conversation_id' => $thread->id, 'provider' => $provider];
                $help = $response['tools']['help']['topic'] ?? null;
                $search = in_array($help, ['discovery', 'work', 'agreement', 'bookings', 'communication'], true);
                $placeholder = match ($help) {
                    'work' => 'marketplace.jobsFind','agreement' => 'agreements.agTitle','bookings' => 'bookings.bkTitle','communication' => 'communication.msgTitle',default => 'ai.aiDiscovery'
                };
                if ($help === 'discovery') {
                    $turn['message'] = __('ai.aiSearchQuestion', [], $turn['locale']);
                }
                AssistantMessage::forceCreate($base + ['role' => 'user', 'content' => $turn['message'], 'locale' => $turn['locale']]);
                $answer = AssistantMessage::forceCreate($base + ['role' => 'assistant', 'content' => $search ? __($placeholder, [], $response['locale']) : $response['text'], 'locale' => $response['locale']]);
                $message = ['role' => 'assistant', 'text' => $answer->content, 'locale' => $answer->locale, 'provider' => $provider];
                if ($search) {
                    // A cached result could disclose a revoked profile or a private support query.
                    $message['text'] = $response['text'];
                    $message['links'] = $response['tools']['help']['links'];
                }
                foreach ($response['tools'] as $tool => $result) {
                    $record = ['message_id' => $answer->id, 'tool' => $tool];
                    if ($tool === 'prepare_appearance') {
                        if (! $result['requires_confirmation']) {
                            continue;
                        }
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
