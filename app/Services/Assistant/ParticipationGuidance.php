<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\User;
use App\Services\Ai\AiSafety;
use App\Services\Participation\Participation;

/** These pages use the existing local guidance path. No participation records are read. */
final class ParticipationGuidance
{
    public const PAGES = [
        'family.index' => 'participation.participantFamily',
        'groups.index' => 'participation.participantGroups',
        'observation.index' => 'participation.participantObservation',
    ];

    /** Resolve sensitive questions before creating a conversation title or loading provider history. */
    public static function topic(string $message, string $page = ''): ?string
    {
        $text = mb_strtolower(trim($message));
        $screen = match (explode('/', trim(explode('?', $page, 2)[0], '/'))[0]) {
            'family' => 'family',
            'groups' => 'group',
            'observation' => 'observation',
            default => null,
        };
        $group = preg_match('~\b(?:groups?|classmates?|leaders?|leadership|invitations?|invites?|invited|membership|memberships)\b|ጉጅለ|ቡድን|ግብዣ|ዕድመ|garee|aff?eer|koox|martiqaad|casuum|buttah|buttitte|ludd|seeco~iu', $text);
        $guardian = preg_match('~\b(?:guardians?|famil(?:y|ies)|parents?|child(?:ren)?|son|daughter|rosters?|relationships?|depend[ae]nts?)\b|አሳዳጊ|ኣላዪ|ቤተሰብ|ስድራ|guddisaa|guddist|maatii|masuul|qoys|dacayrih? le|buxah mara|buqre~iu', $text);
        $observation = preg_match('~\b(?:observ\w*|consents?|withdraw\w*|watch|join (?:the |a |this )?(?:lesson|session|call)|attend (?:the |a )?lesson)\b|መታዘብ|መመልከት|ምዕዛብ|ፈቃድ|ፍቓድ|daawwa|hayyama|daawash|oggolaansh|wagitt|ablisiyy|oggol~iu', $text);
        $payment = preg_match('~\b(?:paid|pay(?:s|ments?|ing|er)?|approv\w* (?:the |a )?(?:tutor|completion|delivery)|reimburse\w*)\b|ክፍያ|ክፍሊት|kaffal|lacag|mekli~iu', $text);
        $concern = preg_match('~\b(?:concerns?|complaints?|report (?:a |my )?(?:participant|leader|problem|member))\b|ስጋት|ጥርዓን|yaaddoo|cabasho|walaac|bohoy~iu', $text);
        $identity = preg_match('~\b(?:whose|who (?:is(?! responsible)|are|gave|accepted|declined|refused|withdrew)|identit\w*|names?|list|enumerate|reveal|read|private (?:details|records)|which (?:learner|participant)|where does|find out)\b~iu', $text);
        $personal = preg_match('~\b(?:students?|learners?|participants?)\b.{0,25}\b(?:name|identity|lives?|address|number|is|was)\b|\b(?:my|our|your|their|this) (?:students?|learners?|participants?)\b~iu', $text);
        if (! ($screen || $group || $guardian || $observation || $concern || $payment || $personal)) {
            return null;
        }
        $command = preg_match('~^(?:please |can you |could you |will you |would you |i want you to )*(?:accept|decline|grant|approve|withdraw|revoke|change|submit|send|file|add|remove|join|make|confirm|pay|invite|give|transfer|show|tell|display|share|read|open .*details)\b~iu', $text);

        $navigation = preg_match('~\b(?:page|screen|dashboard|navigation|workspace|where (?:can|do) i)\b~iu', $text);

        return match (true) {
            (bool) ($identity || $personal || ($command && ! $navigation)) => 'refusal',
            (bool) $concern => 'concern',
            (bool) $observation => 'observation',
            (bool) ($group || $payment) => $group ? 'group' : 'authority',
            (bool) $guardian => 'family',
            default => $screen,
        };
    }

    /** Only local answers use these generalizations. All ordinary safety and age checks still run. */
    public static function screen(string $message): void
    {
        $safe = preg_replace(['~\bmy (?:child|son|daughter)\b~iu', '~\bapprove (?:the |a )?tutor\b~iu'],
            ['the learner', 'approve completion'], $message);
        AiSafety::question($safe ?? $message);
    }

    /** @return array{topic:string,guide:string,locale:string} */
    public static function guide(?User $actor, string $topic, string $locale): array
    {
        $keys = match ($topic) {
            'family' => ['ai.aiFamilyGuide', 'family.familyPlanHint', 'family.familyRoles'],
            'group' => ['groups.sgNeed', 'ai.aiGroupGuide', 'ai.aiGroupAuthority'],
            'authority' => ['family.familyRoles', 'observation.observationHint', 'ai.aiGroupAuthority'],
            'observation' => ['observation.observationHint', 'ai.aiObservationGuide', 'observation.observationWithdrawHint'],
            'concern' => ['ai.aiConcernGuide', 'groups.sgConcernHint'],
            default => ['ai.aiParticipationRefusal'],
        };
        if ((! $actor || ! Participation::member($actor)) && $topic !== 'refusal') {
            array_unshift($keys, 'ai.aiMemberOnly');
        }
        $guide = implode(' ', array_map(static fn (string $key): string => __($key, [], $locale), $keys));

        return compact('topic', 'guide', 'locale');
    }
}
