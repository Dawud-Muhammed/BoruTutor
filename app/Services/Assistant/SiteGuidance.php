<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Enums\AccountCategory;
use App\Exceptions\AiFailure;
use App\Models\User;
use App\Queries\PublishedContent;
use App\Services\Access\Authority;

final class SiteGuidance
{
    private const PUBLIC_FIELDS = [
        'about' => 'about',
        'help' => 'help',
        'methods' => 'online',
        'volunteer' => 'volunteerBody',
        'work' => 'workBody',
        'courses' => 'coursesBody',
        'faqAccount' => 'faqAccountA',
        'faqEligibility' => 'faqEligibilityA',
        'faqOnline' => 'faqOnlineA',
        'faqInPerson' => 'faqInPersonA',
        'faqGuardian' => 'faqGuardianA',
        'faqLanguages' => 'faqLanguagesA',
        'faqAccess' => 'faqAccessA',
        'faqPhoto' => 'faqPhotoA',
        'faqCalendar' => 'faqCalendarA',
        'faqAvailability' => 'faqAvailabilityA',
    ];

    private const OWNER_GUIDES = [
        'ownerContent' => 'ai.aiPublishingGuide',
        'ownerCommission' => 'ai.aiCommissionGuide',
    ];

    /** @return list<string> */
    public static function topics(?User $actor): array
    {
        $topics = array_keys(self::PUBLIC_FIELDS);
        if ($actor?->category === AccountCategory::Owner && $actor->privilegedReady()) {
            return [...$topics, ...array_keys(self::OWNER_GUIDES)];
        }

        return $topics;
    }

    /**
     * An exact FAQ question can be answered locally. Match and read the same
     * published edition, even during an edit or a language-specific release.
     *
     * @return array{topic:string,guide:string,locale:string}|null
     */
    public static function faq(string $question, string $locale): ?array
    {
        $published = app(PublishedContent::class)->forLocale($locale);
        $message = mb_strtolower(trim($question));
        foreach (self::PUBLIC_FIELDS as $topic => $field) {
            if (str_starts_with($topic, 'faq') && $message === mb_strtolower($published['fields'][$topic.'Q'])) {
                return $topic === 'faqAvailability'
                    ? self::availability($locale) : self::passage($published, $topic, $field);
            }
        }
        if ($message === mb_strtolower(__('ai.aiStartQuestion', [], $locale))) {
            return self::passage($published, 'faqAccount', 'faqAccountA');
        }

        return null;
    }

    /**
     * Resolve only an approved topic. Never send the resulting passage to the
     * model, even as a tool result or in the next turn's conversation context.
     *
     * @return array{topic:string,guide:string,locale:string}
     */
    public static function resolve(?User $actor, string $topic, string $locale): array
    {
        if (isset(self::OWNER_GUIDES[$topic])) {
            if (! $actor || ! in_array($topic, self::topics($actor), true)) {
                throw new AiFailure('restricted');
            }
            app(Authority::class)->owner($actor);

            return ['topic' => $topic, 'guide' => __(self::OWNER_GUIDES[$topic], [], $locale), 'locale' => $locale];
        }
        if ($topic === 'faqAvailability') {
            return self::availability($locale);
        }
        $field = self::PUBLIC_FIELDS[$topic] ?? throw new AiFailure('invalid');

        return self::passage(app(PublishedContent::class)->forLocale($locale), $topic, $field);
    }

    /** Product capabilities are independent of editable promotional copy.
     * @return array{topic:string,guide:string,locale:string}
     */
    private static function availability(string $locale): array
    {
        return ['topic' => 'faqAvailability', 'guide' => __('ai.aiDiscovery', [], $locale), 'locale' => $locale];
    }

    /**
     * @param  array{fields:array<string,string>,locale:string}  $published
     * @return array{topic:string,guide:string,locale:string}
     */
    private static function passage(array $published, string $topic, string $field): array
    {
        $locale = $published['locale'];
        $guide = $published['fields'][$field];
        if ($topic === 'methods') {
            $guide .= "\n".$published['fields']['inPerson'];
        }

        return compact('topic', 'guide', 'locale');
    }
}
