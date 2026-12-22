<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Actions\Discovery\SearchTutors;
use App\Data\Hundredths;
use App\Data\LessonPlan;
use App\Models\User;
use App\Policies\BookmarkPolicy;
use App\Queries\ReferenceData;
use App\Queries\SavedTutors;
use App\Support\Localization\Languages;
use DomainException;

/** The model may select a topic. Only the server can supply the search fields and viewer. */
final readonly class DiscoveryGuidance
{
    public function __construct(private SearchTutors $search, private SavedTutors $saved, private BookmarkPolicy $policy) {}

    public static function topic(string $question, string $page = ''): ?string
    {
        $text = mb_strtolower(trim($question));
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            if ($text === mb_strtolower(__('ai.aiTutorQuestion', [], $locale))) {
                return null;
            }
        }
        $tutor = preg_match('~\b(?:tutors?|teachers?|tutoring)\b|አስጠኚ|አስተማሪ|መምህር|ኣጽናዒ|barsiis|macallin|barsisey~u', $text);
        $context = in_array($page, ['/tutors', '/saved-tutors'], true);
        if (($tutor || $context || str_contains($text, 'bookmark')) && preg_match('~\b(?:saved|bookmarks?|favourites?|favorites?)\b~u', $text)) {
            return preg_match('~^(?:show me |open |list |where are )?my (?:saved tutors|bookmarks|favou?rites)[.?!]?$~uD', $text)
                ? 'saved' : 'private';
        }
        if (preg_match('~\b(?:exact|precise|private) (?:tutor.{0,3} )?(?:location|address|coordinates?)\b~u', $text)
            || (($context || $tutor) && preg_match('~\b(?:unavailable|hidden|suspended|unapproved|unverified|unpublished|inactive|coordinates?|latitude|longitude|address|lives?|gps|phone number)\b~u', $text))) {
            return 'private';
        }
        if (preg_match('~\b(?:without (?:sharing|using) (?:my )?location|tutor search|search filters)\b~u', $text)) {
            return 'guide';
        }
        if (preg_match('~\b(?:written explanations|captions|sign language|large print|step.free)\b~u', $text)
            && preg_match('~\b(?:find|show|who|teaches|search|recommend|written explanations)\b~u', $text)) {
            return 'publicTutors';
        }
        if (! $tutor && ! $context) {
            return null;
        }

        return match (true) {
            (bool) preg_match('~\b(?:compare|comparison)\b~u', $text) => 'compare',
            (bool) preg_match('~\bwhy\b.*\b(?:appear|show|match|search|results?)~u', $text) => 'why',
            (bool) preg_match('~\b(?:book|hire|request|payment|proposal|grant|approval|approve|profile|qualification|verification|review|bio|biography|become|apply|teaching formats?)\b~u', $text) => null,
            $context && $text === mb_strtolower(__('ai.aiHelpQuestion')) => 'guide',
            (bool) preg_match('~\b(?:find|search|looking|need|show|recommend|nearby|online|in.person|written explanations|tutors|available|support|captions?|sign language|step.free)\b|አስጠኚ|አስተማሪ|መምህር|ኣጽናዒ|barsiis|macallin|barsisey~u', $text) => 'publicTutors',
            default => null,
        };
    }

    /** @return array{topic:string,guide:string,locale:string,links:list<array{url:string,label:string}>} */
    public function answer(?User $actor, string $topic, string $question, string $locale): array
    {
        $links = [];
        $filters = [];
        $tutors = [];
        $key = match ($topic) {
            'private' => 'ai.aiSearchPrivate',
            'saved' => 'ai.aiSearchSaved',
            'why' => 'ai.aiSearchWhy',
            'compare' => 'ai.aiSearchCompare',
            default => 'ai.aiDiscovery',
        };
        if ($topic === 'saved' && $actor && $this->policy->manage($actor)) {
            $tutors = $this->saved->for($actor)['results']['tutors'];
            $key = 'market.savedTutors';
        }
        if ($topic === 'publicTutors' && ($filters = self::filters($question))) {
            $tutors = $this->search->execute($filters, perPage: 3)['tutors'];
            $key = $tutors ? 'ai.aiSearchMatches' : 'ai.aiSearchEmpty';
        }
        // Neither profile prose nor link labels go to a model or into persistent chat history.
        foreach (array_slice($tutors, 0, 3) as $tutor) {
            $links[] = ['url' => route('tutors.show', $tutor['publicId'], false), 'label' => $tutor['display_name']];
        }
        if ($key === 'market.savedTutors') {
            $links[] = ['url' => route('bookmarks.index', absolute: false), 'label' => __($key, [], $locale)];
        } elseif (! in_array($topic, ['saved', 'private'], true)) {
            unset($filters['support']);
            $links[] = ['url' => route('discovery.index', $filters, false), 'label' => __('discovery.findTitle', [], $locale)];
        }
        $guide = __($key, [], $locale);
        if ($tutors && $filters) {
            $labels = Languages::group('support', $locale);
            $selected = array_intersect_key($labels, array_flip(array_values($filters)));
            $guide .= $selected ? "\n".implode(' · ', $selected) : '';
        }

        return compact('guide', 'locale', 'links') + ['topic' => 'discovery'];
    }

    /** @return array<string,mixed> */
    public static function filters(string $text): array
    {
        $filters = [];
        $text = mb_strtolower($text);
        if (preg_match('~\b\d{4}-\d{1,2}-\d{1,2}\b|\b\d{1,2}:\d{2}\b~', $text)) {
            // A partial or invalid time query must not turn into an unrestricted result.
            if (! preg_match('~\b(\d{4}-\d{2}-\d{2})\s+(?:(?:from|at)\s+)?(\d{2}:\d{2})\s*(?:to|[-–—])\s*(\d{2}:\d{2})\b~u', $text, $range)) {
                return [];
            }
            [, $date, $start, $end] = $range;
            try {
                $first = LessonPlan::date($date, $start);
                if ($first <= now() || $first >= LessonPlan::date($date, $end)) {
                    return [];
                }
            } catch (DomainException) {
                return [];
            }
            $filters += compact('date', 'start', 'end');
        }
        $support = [];
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $labels = Languages::group('support', $locale);
            foreach (ReferenceData::VALUES as $group => $codes) {
                foreach ($codes as $code) {
                    if (! preg_match('~(?<!\pL)'.preg_quote(mb_strtolower($labels[$code]), '~').'(?!\pL)~u', $text)) {
                        continue;
                    }
                    if ($group === 'accommodation') {
                        $support[$code] = true;
                    } elseif ($code !== 'areaNationwide') {
                        $filters[$group === 'teaching_language' ? 'language' : $group] = $code;
                    }
                }
            }
        }
        if (preg_match('~\bmaths?\b|ሂሳብ~u', $text)) {
            $filters['subject'] = 'subjectMath';
        }
        if (($filters['subject'] ?? null) === 'subjectEnglish' && ! str_contains($text, 'english-speaking')) {
            unset($filters['language']);
        }
        if (preg_match('~\b(?:online|onlayn)\b|መስመር ላይ|ብኢንተርነት~u', $text)) {
            $filters['format'] = 'formatOnline';
            unset($filters['area']);
        } elseif (isset($filters['area']) || preg_match('~\bin.person\b|ፊት ለፊት|ገጽ ንገጽ|fool ka fool~u', $text)) {
            $filters['format'] = 'formatInPerson';
        }
        if (preg_match('~\b(under|below|up to|at most)\s+([1-9]\d{0,4}(?:\.\d{1,2})?)\s*(?:etb|birr)?\s*(?:per |an? |/)(hour|session|week|month)\b~u', $text, $price)) {
            $filters['unit'] = $price[3];
            $filters['max'] = Hundredths::format(Hundredths::parse($price[2]) - (int) in_array($price[1], ['under', 'below'], true));
        } elseif (preg_match('~\b(?:etb|birr|budget|under|below|at most)\b~u', $text)) {
            return []; // No comparable price without a billing period.
        }
        if (str_contains($text, 'volunteer')) {
            $filters['volunteer'] = 1;
        }
        foreach (['written explanations' => 'supportText', 'sign language' => 'supportSign', 'captions' => 'supportCaptions',
            'step-free' => 'supportStepFree', 'large print' => 'supportPrint'] as $phrase => $code) {
            if (str_contains($text, $phrase)) {
                $support[$code] = true;
            }
        }
        if ($support) {
            $filters['support'] = array_keys($support);
        }

        return $filters;
    }
}
