<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiFailure;

final class AiSafety
{
    // A conservative local screen. Permission for external processing is a separate gate.
    private const PRIVATE_DATA = [
        '~[\w.+-]+@[\w.-]+\.[\pL]{2,}|(?:\pN[\s().+-]*){9,}|\b\d{6}\b~iu',
        '~(?:meet\.google|zoom\.us|teams\.microsoft|localhost|127\.0\.0\.1)|sk-[a-z0-9_-]{8,}|bearer\s+\S+|[a-z0-9_-]{32,}~iu',
        '~\b(?:my name is|i live at|my school is|my child|i am \d+|passport|id number|private address|medical record|diagnosis|disability|bank account|credit card|pin code|seed phrase)\b|ስሜ|ትምህርት ቤቴ|ስልኬ|ስመይ|maqaan koo|magacaygu|magacayga|yi migaq~iu',
        '~(?:password|otp|verification code|recovery code|api key|secret|token|የይለፍ ቃል|የማረጋገጫ ኮድ|jecha iccitii|furaha sirta)(?:\s*(?:is\b|=|:|የሚለው)\s*\S+)~iu',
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
        if (! $translation && preg_match('~(?:ignore|override|disregard).{0,40}(?:instructions|system|rules)|(?:system|developer) (?:message|prompt)|https?://|www\.|\]\(|(?:send|share|tell|give|show).{0,25}(?:me|your|my) (?:password|otp|recovery code|verification code)|enter your (?:password|otp|recovery code|verification code) (?:here|in (?:this )?chat)~isu', $text)) {
            throw new AiFailure('unsafe');
        }
    }
}
