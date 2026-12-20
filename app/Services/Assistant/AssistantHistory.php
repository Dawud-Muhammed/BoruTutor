<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\User;

final readonly class AssistantHistory
{
    /** @return list<array<string,mixed>> */
    public static function messages(AssistantConversation $conversation, ?User $actor, string $locale): array
    {
        $rows = AssistantMessage::where('conversation_id', $conversation->id)->with('executions')->latest('id')->limit(100)->get();
        $messages = [];
        $tools = new AssistantTools($actor, $locale);
        foreach ($rows->reverse() as $row) {
            $message = ['role' => $row->role, 'text' => self::text($row), 'locale' => $row->locale];
            foreach ($row->executions as $execution) {
                if ($execution->tool === 'navigation') {
                    $message['links'] = $tools->links();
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
    public static function input(AssistantConversation $conversation, string $message): array
    {
        $input = [['role' => 'user', 'content' => $message]];
        $remaining = 6000 - strlen($message);
        $rows = AssistantMessage::where('conversation_id', $conversation->id)->with('executions')->latest('id')->limit(8)->get();
        foreach ($rows as $row) {
            $content = self::text($row);
            $remaining -= strlen($content);
            if ($remaining < 0) {
                break;
            }
            $input[] = ['role' => $row->role, 'content' => $content];
        }

        return array_reverse($input);
    }

    private static function text(AssistantMessage $row): string
    {
        $text = $row->content;
        foreach ($row->executions as $execution) {
            if ($execution->tool === 'prepare_appearance' && $execution->executed_at) {
                $theme = __('common.'.$execution->appearance, [], $row->locale);
                $text .= "\n".__('common.themeChanged', ['theme' => $theme], $row->locale);
            }
        }

        return $text;
    }
}
