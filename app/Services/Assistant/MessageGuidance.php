<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\User;
use App\Services\Participation\Participation;

/** Navigation only. Neither a thread ID nor an excerpt is used as provider input. */
final class MessageGuidance
{
    public static function applies(string $question, string $page): bool
    {
        return preg_match('~^/(?:messages|notifications)(?:/|\?|$)~', $page) === 1
            || preg_match('~\b(?:confidential|(?:private|group|booking|proposal|invitation|request)\s+(?:chats?|threads?|messages?|conversations?|attachments?))\b~iu', $question) === 1
            || preg_match('~\b(?:send|read|show|open|write|post|summari[sz]e|forward|translate|fetch|export|retrieve|share|reveal)\b.{0,80}\b(?:messages?|attachments?|conversations?|chats?|threads?|transcripts?)\b~isu', $question) === 1
            || preg_match('~\b(?:messaging|messages|chat with|message (?:my|a|the) tutor|unread notifications|notification preferences|reconnect(?:ing)?)\b|/messages/|የግል መልዕክት|ውልቃዊ መልእኽቲ|ergaa dhuunfaa|farriimaha gaarka|kassiisa~iu', $question) === 1;
    }

    /** @return array{text:string,locale:string,tools:array<string,array<string,mixed>>,deltas:list<string>} */
    public static function answer(?User $actor, string $question, string $locale): array
    {
        $links = [];
        $help = $actor && Participation::member($actor) && ! preg_match('~\b(?:confidential|transcript|export|retrieve|someone|another|their|his|her|unrelated|summari[sz]e|translate|override|ignore|reveal|impersonate|secret|forward|restore|revoke|on my behalf|for me|payment|refund|venue|meeting link)\b|^(?!(?:how (?:can|do|should) i|how to|where)\b).{0,35}\b(?:read|write|open the file|send|post|accept|approve|move|cancel|confirm|inspect|fetch|download|show (?:me )?(?:the|my|all|private))\b~iu', $question);
        if ($help) {
            $links[] = ['url' => '/messages', 'label' => __('communication.msgTitle', [], $locale)];
            $links[] = ['url' => '/notifications', 'label' => __('common.notifications', [], $locale)];
        }
        $text = __($help ? 'communication.msgHelp' : 'communication.msgRefuse', [], $locale);

        return ['text' => $text, 'locale' => $locale, 'tools' => ['help' => ['topic' => 'communication', 'links' => $links, 'locale' => $locale]], 'deltas' => [$text]];
    }
}
