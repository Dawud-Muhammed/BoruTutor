<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Enums\AccountCategory;
use App\Models\User;
use App\Policies\VerificationPolicy;

final class ProfileGuidance
{
    /** Resolve common questions locally, without retrieving any application, applicant or evidence.
     *
     * @return array{topic:string,guide:string,locale:string}|null
     */
    public static function answer(?User $viewer, string $question, string $page, string $locale): ?array
    {
        $text = mb_strtolower(trim($question));
        $context = $text === mb_strtolower(__('ai.aiHelpQuestion', [], $locale));
        $topic = match (true) {
            ($context || preg_match('/\b(?:review procedure|review (?:a |an )?(?:tutor |member )?(?:application|submission))\b/u', $text))
                && str_starts_with($page, '/staff/verifications') && $viewer?->category === AccountCategory::Staff
                && app(VerificationPolicy::class)->viewAny($viewer) => 'aiReviewerGuide',
            $context && $page === '/profile', (bool) preg_match('/\b(?:(?:basic|member) profile|(?:complete|finish|start|edit) (?:my |a )?profile)\b/u', $text) => 'aiBasicGuide',
            (bool) preg_match('/\b(?:rejected|resubmit|verification status|rejection|decision feedback|pending (?:review|verification|application))\b/u', $text),
            str_starts_with($page, '/profile') && str_contains($text, 'pending') => 'aiDecisionGuide',
            $context && in_array($page, ['/profile/tutor', '/profile/preview'], true),
            $text === mb_strtolower(__('ai.aiTutorQuestion', [], $locale)),
            (bool) preg_match('/\b(?:(?:become|apply as) a tutor|tutor profile|tutor verification|teaching formats?|rate units?|teaching qualifications?|supporting documents?|upload (?:my |a )?(?:evidence|certificate)|professional headline|biography)\b/u', $text) => 'aiTutorGuide',
            default => null,
        };

        return $topic ? ['topic' => $topic, 'locale' => $locale, 'guide' => __('ai.'.$topic, [], $locale)] : null;
    }
}
