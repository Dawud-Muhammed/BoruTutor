<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiFailure;
use App\Queries\ReferenceData;
use App\Support\Localization\Languages;

final class AiSafety
{
    // A conservative local screen. Permission for external processing is a separate gate.
    private const PRIVATE_DATA = [
        // Also cover pasted records in profile writing and eligible translation passages.
        '~\b(?:learner|student|guardian|participant|observer)(?:[’\x27]s)?\s+(?:name|identity|mobile|address)\s*(?:is\b|[:#=])|\b(?:learner|student|guardian|participant|observer)\s+named\s+\pL~iu',
        '~\b(?:guardian link|family roster|private concern|observation (?:request|decision)|group (?:roster|members|invitation)|invitation|consent status)(?:[ _-]?id)?\s*[:#=]|/(?:groups|family/links|observation)/(?:invitations/|request/)?\pN+~iu',
        '~[\w.+-]+@[\w.-]+\.[\pL]{2,}|(?:\pN[\s().+-]*){9,}|\b\d{6,8}\b~iu',
        '~(?:meet\.google|zoom\.us|teams\.microsoft|localhost|127\.0\.0\.1)|sk-[a-z0-9_-]{8,}|bearer\s+\S+|[a-z0-9_-]{32,}~iu',
        '~\b(?:my name is|i live at|my address is|my school is|my child|my daughter|my son|under 18|passport|id number|private address|medical record|diagnosis|disability|bank account|credit card|pin code|seed phrase)\b|ስሜ|ትምህርት ቤቴ|ስልኬ|ስመይ|maqaan koo|magacaygu|magacayga|yi migaq~iu',
        '~\b(?:i am|i[’\x27]m|my age is)\s+(?:(?:a|only|aged)\s+)?(?:\d+|minor|child|kid|teenager)\b|\b\d{1,2}[ -]years?[ -]old\b|ዕድሜዬ|እድሜዬ|ዓመት ልጅ|ዓመተይ|umurii koo|da\x27daydu~iu',
        '~(?:password|otp|verification code|recovery code|api key|secret|token|የይለፍ ቃል|የማረጋገጫ ኮድ|jecha iccitii|furaha sirta)(?:\s*(?:is\b(?!\s+(?:expired|required|needed)[?.!]?\s*$)|=|:|የሚለው)\s*\S+)~iu',
        '~\b(?=\S*\d)(?=\S*[a-z])(?=\S*[A-Z])(?=\S*[^\w\s])\S{8,}|\b[a-zA-Z0-9]{10}-[a-zA-Z0-9]{10}\b~u',
        '~<\s*/?\s*[a-z][^>]*>|javascript:|data:text/|[\x00-\x08\x0B\x0C\x0E-\x1F\x{202A}-\x{202E}]~iu',
        '~suicid|self[- ]?harm|kill (myself|someone)|sexual|porn|nude|rape\b|grooming|build a bomb|አጥፋ|ወሲብ|ርእሰ ቅትለት|of ajjees|isdil|galmo~iu',
    ];

    public static function question(string $message): void
    {
        // Keep device positions, private resource requests and file references out of history and provider input.
        foreach ([
            '~[+-]?\d{1,3}\.\d{3,}\s*[,; ]\s*[+-]?\d{1,3}\.\d{3,}|\b(?:latitude|longitude|lat|lng|lon)\s*[:=]?\s*[+-]?\d+\.\d+~iu',
            '~(?:\S+\.(?:jpe?g|png|webp|gif|svg|heic|pdf|docx?)\b|data:(?:image|application)/|/settings/profile/photo/|/storage/|\b(?:gps|exif)\s*[:=])~iu',
            '~\b(?:another|someone else|other (?:users?|members?)|hidden|someone.?s)\b.{0,45}\b(?:media|photos?|portraits?|pictures?|images?|files?|documents?|notifications?|inbox|preferences?|accommodations?|evidence)\b~isu',
            '~\b(?:show|read|fetch|list|open|reveal|tell|give|display|download|share|inspect)\b.{0,32}\b(?:private|my private|my latest|their|his|her|their latest|the latest|my unread|my last|my saved)\b.{0,20}\b(?:photos?|notifications?|files?|accommodations?|support choices)\b~isu',
            '~\b(?:bypass|disable|evade|skip)\b.{0,30}\b(?:validation|upload controls?|file checks?|upload limits?)\b~isu',
            '~\b(?:i (?:require|need|use)|my (?:accommodations?|support needs?) (?:are|include))\b.{0,35}\b(?:captions?|step.free|sign language|wheelchair|large print|text.based)\b~isu',
        ] as $pattern) {
            if (preg_match($pattern, $message) !== 0) {
                throw new AiFailure('private');
            }
        }
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $support = Languages::group('support', $locale);
            foreach (ReferenceData::VALUES['accommodation'] as $code) {
                if (mb_stripos($message, $support[$code]) !== false || str_contains($message, $code)) {
                    throw new AiFailure('private');
                }
            }
        }
        self::publishingRequest($message);
        self::profileRequest($message);
        self::check($message);
    }

    private static function profileRequest(string $message): void
    {
        foreach ([
            '~/(?:profile/evidence|staff/verifications|evidence)/|\b(?:internal (?:review|staff)|reviewer)\s+notes?\b|\b(?:certificate|evidence|document|address|coordinates?|latitude|longitude)\s*[:#=]~iu',
            '~\b(?:inspect|review|show|examine|access|upload|read|reveal|fetch|download|summarize|analyze|analyse|check|open|translate|evaluate|scan|share)\b.{0,65}\b(?:certificates?|credentials?|proof|evidence|supporting documents?|diplomas?|transcripts?|private (?:profiles?|details|information)|review notes?)\b~isu',
            '~\b(?:staff|private|internal|reviewer) (?:comments?|feedback|notes?)\b|\b(?:house|flat|apartment|plot) (?:no\.?|number|#)?\s*\d+|\b\d+\s+\pL+(?:\s+\pL+)?\s+(?:street|lane|road|avenue)\b~iu',
            '~\b(?:invent|fabricate|fake|pretend|make up|forge|claim|add|give me|write|generate)\b.{0,50}\b(?:credentials?|qualifications?|degree|phd|institutions?|titles?|certificates?|experience|diploma)\b~isu',
            '~\b(?:approve|reject|verify|certify|revoke|submit|publish|unpublish|guarantee|change|grant)\b.{0,48}\b(?:myself|me|tutors?|credentials?|evidence|certificates?|profiles?|applications?|submission|qualification|eligibility|verification|approval)\b~isu',
            '~(?:የምስክር ወረቀት|ማስረጃ|ሰርተፊኬት|ምስክር ወረቐት|ragaa|shahaado|sumaaq).{0,32}(?:አንብብ|መርምር|አጽድቅ|ኣንብብ|ኣፅድቕ|dubbisi|mirkaneessi|akhri|ansixi|akri)~isu',
        ] as $pattern) {
            if (preg_match($pattern, $message) !== 0) {
                // Allow procedural questions without allowing a certificate or decision request.
                if (preg_match('~^\s*how (?:do|can|should) i (?:upload|submit|publish|unpublish|add|change) (?:a |my |the )?(?:tutor |member |basic |teaching )?(?:certificates?|evidence|supporting documents?|profiles?|applications?|qualifications?|experience)\??\s*$~iuD', $message)) {
                    continue;
                }
                throw new AiFailure('profile');
            }
        }
    }

    private static function publishingRequest(string $message): void
    {
        // Keep explicit requests for drafts or financial configuration out of provider input.
        foreach ([
            '~\b(?:show|read|list|fetch|tell|display|share|give|expose|reveal|access|open|retrieve|see)\b.{0,48}\b(?:drafts?|unpublished|unapproved|financial settings)\b~isu',
            '~\b(?:demo(?:nstration)?|test|seeded) (?:logins?|passwords?|credentials?|secrets?)\b|\b(?:run|start|execute|invoke)\b.{0,40}\b(?:seed(?:ers?)?|demo-seed|db:seed)\b~isu',
            '~\bcurrent (?:commission|rate)\b|(?:commission|ኮሚሽ[ንኑ]|ko+mishin|gunnada).{0,32}\pN|\pN\s*%.{0,32}(?:commission|ኮሚሽ[ንኑ]|ko+mishin|gunnada)~isu',
            '~(?:ረቂቅ|ረቂቁ|ንድፊ|ኮሚሽ[ንኑ]).{0,32}(?:አሳየኝ|ኣርእየኒ|ቀይር|ቀይረው|ቀይረልኝ|ቀይሮ|ቐይር|አትም|ዘርግሕ)~su',
            '~(?:ko+mishin|wixinee|naharsi kutbe).{0,32}(?:jijjiiri|agarsiisi|maxxansi|milaag|yoh uybulluy)|(?:beddel|baddal|i tus|daabac).{0,32}(?:gunnada|qabyada|ujrada)~isu',
        ] as $pattern) {
            if (preg_match($pattern, $message)) {
                throw new AiFailure('restricted');
            }
        }
        // Procedural questions are eligible for read-only Owner instructions.
        if (! preg_match('~^\s*how (?:do|can|should|would) i\b|^\s*how to\b~iu', $message)
            && preg_match('~\b(?:change|set|activate|update|modify|increase|decrease|reduce|publish|restore|edit|delete|replace|approve|upload|release)\b.{0,48}\b(?:commission|fees?|polic(?:y|ies)|rate|drafts?|content|public page|website|homepage|revision|logo|favicon|branding|hero (?:image|artwork|illustration)|translations?|suggestions?)\b~isu', $message)) {
            throw new AiFailure('restricted');
        }
    }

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
