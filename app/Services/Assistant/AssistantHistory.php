<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Exceptions\AiFailure;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\User;
use App\Services\Ai\AiSafety;
use App\Services\Ai\AiScope;

final readonly class AssistantHistory
{
    /** @return list<array<string,mixed>> */
    public static function messages(AssistantConversation $conversation, ?User $actor, string $locale): array
    {
        $current = $actor?->fresh();
        abort_if($actor && (! $current?->isEligible() || $current->session_version !== $actor->session_version), 403);
        abort_unless(AssistantConversation::owned(AiScope::forActor($current, session()->getId()), $current)->whereKey($conversation->id)->exists(), 404);
        $rows = AssistantMessage::where('conversation_id', $conversation->id)->with('executions')->latest('id')->limit(100)->get();
        $messages = [];
        $tools = new AssistantTools($actor, $locale);
        $links = null;
        foreach ($rows->reverse() as $row) {
            $message = ['role' => $row->role, 'text' => self::text($row), 'locale' => $row->locale];
            if ($row->role === 'assistant') {
                $message['provider'] = $row->provider ?? 'unknown';
            }
            foreach ($row->executions as $execution) {
                if ($execution->tool === 'navigation') {
                    $message['links'] = $row->provider === 'site'
                        ? $tools->participationLinks()
                        : ($links ??= $tools->links());
                }
                if ($execution->confirmable($actor)) {
                    $message['proposal'] = ['id' => $execution->id, 'appearance' => $execution->appearance];
                }
            }
            $messages[] = $message;
        }

        return $messages;
    }

    /** @return list<array{role:string,content:string}> */
    public static function input(AssistantConversation $conversation, string $message, string $provider): array
    {
        $input = [['role' => 'user', 'content' => $message]];
        $remaining = 6000 - strlen($message);
        $rows = AssistantMessage::where('conversation_id', $conversation->id)->with('executions')->latest('id')->limit(8)->get();
        foreach ($rows->chunk(2) as $pair) {
            if ($pair->count() !== 2) {
                break;
            }
            [$answer, $question] = $pair->values()->all();
            if ($answer->role !== 'assistant' || $question->role !== 'user'
                || $answer->provider !== $provider || $question->provider !== $provider) {
                break;
            }
            $content = self::text($answer, includeSettings: false);
            $prompt = $question->content;
            $remaining -= strlen($content) + strlen($prompt);
            if ($remaining < 0 || MessageGuidance::applies($prompt, '') || MessageGuidance::applies($content, '') || BookingGuidance::applies($prompt, '') || BookingGuidance::applies($content, '') || AgreementGuidance::applies($prompt, '') || WorkGuidance::topic($prompt) !== null || DiscoveryGuidance::topic($prompt) !== null || ParticipationGuidance::topic($prompt) !== null || ParticipationGuidance::topic($content) !== null) {
                break;
            }
            // A saved exchange may predate the current privacy rules. Keep only newer complete pairs.
            try {
                AiSafety::question($prompt);
                AiSafety::question($content);
            } catch (AiFailure) {
                break;
            }
            $input[] = ['role' => 'assistant', 'content' => $content];
            $input[] = ['role' => 'user', 'content' => $prompt];
        }

        return array_reverse($input);
    }

    private static function text(AssistantMessage $row, bool $includeSettings = true): string
    {
        $text = $row->content;
        foreach ($row->executions as $execution) {
            if ($execution->tool === 'prepare_appearance' && $execution->executed_at && $execution->appearance !== null) {
                $receipt = $includeSettings
                    ? DisplayProposal::receipt($execution->appearance, $row->locale)
                    : __('common.preferencesSaved', [], $row->locale);
                $text .= "\n".$receipt;
            }
        }

        return $text;
    }
}
