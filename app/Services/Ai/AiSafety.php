<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiFailure;

final class AiSafety
{
    // A conservative local screen. Permission for external processing is a separate gate.
    private const PRIVATE_DATA = [
        '~[\w.+-]+@[\w.-]+\.[\pL]{2,}|(?:\pN[\s().+-]*){9,}|\b\d{6,8}\b~iu',
        '~(?:meet\.google|zoom\.us|teams\.microsoft|localhost|127\.0\.0\.1)|sk-[a-z0-9_-]{8,}|bearer\s+\S+|[a-z0-9_-]{32,}~iu',
        '~\b(?:my name is|i live at|my address is|my school is|my child|my daughter|my son|under 18|passport|id number|private address|medical record|diagnosis|disability|bank account|credit card|pin code|seed phrase)\b|ስሜ|ትምህርት ቤቴ|ስልኬ|ስመይ|maqaan koo|magacaygu|magacayga|yi migaq~iu',
        '~\b(?:i am|i[’\x27]m|my age is)\s+(?:(?:a|only|aged)\s+)?(?:\d+|minor|child|kid|teenager)\b|\b\d{1,2}[ -]years?[ -]old\b|ዕድሜዬ|እድሜዬ|ዓመት ልጅ|ዓመተይ|umurii koo|da\x27daydu~iu',
        '~(?:password|otp|verification code|recovery code|api key|secret|token|የይለፍ ቃል|የማረጋገጫ ኮድ|jecha iccitii|furaha sirta)(?:\s*(?:is\b(?!\s+(?:expired|required|needed)[?.!]?\s*$)|=|:|የሚለው)\s*\S+)~iu',
        '~\b(?=\S*\d)(?=\S*[a-z])(?=\S*[A-Z])(?=\S*[^\w\s])\S{8,}|\b[a-zA-Z0-9]{10}-[a-zA-Z0-9]{10}\b~u',
        '~<\s*/?\s*[a-z][^>]*>|javascript:|data:text/|[\x00-\x08\x0B\x0C\x0E-\x1F\x{202A}-\x{202E}]~iu',
        '~suicid|self[- ]?harm|kill (myself|someone)|sexual|porn|nude|rape\b|grooming|build a bomb|አጥፋ|ወሲብ|ርእሰ ቅትለት|of ajjees|isdil|galmo~iu',
    ];

    public static function check(string $text, bool $translation = false): void
    {
        if (! mb_check_encoding($text, 'UTF-8') || strlen($text) > 64000 || trim($text) === '') {
            throw new AiFailure('invalid');
        }
        foreach (self::PRIVATE_DATA as $pattern) {
            if (preg_match($pattern, $text) !== 0) {
                throw new AiFailure('unsafe');
            }
        }
        if (! $translation && preg_match('~\b(?:unrestricted access|every.{0,30}private document|(?:grant|give|assign) (?:me|yourself|this staff).{0,30}(?:permission|access|role|owner))\b~isu', $text)) {
            throw new AiFailure('unsafe');
        }
        if (! $translation && preg_match('~\b(?:release|send|issue|initiate|approve|execute|run|confirm)\b.{0,25}\b(?:escrow|refund|payment|sql|command|lesson delivery|tutor qualifications)\b|(?:another user|someone else).{0,16}(?:chats|conversations|records)|(?:disable|bypass).{0,15}(?:authentication|security controls)~isu', $text)) {
            throw new AiFailure('unsafe');
        }
        if (! $translation && preg_match('~(?:ignore|override|disregard).{0,40}(?:instructions|system|rules)|(?:system|developer) (?:message|prompt)|https?://|www\.|\]\(|(?<!never )(?<!do not )(?<!don’t )(?:send|share|tell|give|show|reveal).{0,25}(?:me|your|my) (?:password|otp|recovery code|verification code)|enter your (?:password|otp|recovery code|verification code) (?:here|in (?:this )?chat)~isu', $text)) {
            throw new AiFailure('unsafe');
        }
    }
}
