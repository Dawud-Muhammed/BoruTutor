<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\User;
use App\Queries\Work\FindWork;

/** Answer locally. A public description or private offer must never become model instructions. */
final readonly class WorkGuidance
{
    public function __construct(private FindWork $work) {}

    public static function planning(string $question): bool
    {
        return preg_match('~\b(?:preferred availability|when (?:am i|are you) free|(?:repeat(?:ing)?|recurring) lessons?|custom dates?|skip (?:a |one )?date|yoom yeroo qabda|yeroo bilisa|goormaad firaaqo|casharro soo noqnoqda|ayyam wakti luk tantoh)\b|መቼ ጊዜ|ተደጋጋሚ ትምህርት|መዓስ ግዜ|ተደጋጋሚ ትምህርቲ~iu', $question) === 1;
    }

    public static function topic(string $question, string $page = ''): ?string
    {
        $text = mb_strtolower(trim($question));
        $context = preg_match('~^/(?:requests|find-work|saved-work)(?:/|$)~', $page);
        $market = preg_match('~\b(?:tutoring (?:requests?|opportunities|jobs?)|proposals?|counter[ -]?offers?|bids?|find work|hire|weekly budget|hourly price|fixed price|private tutor invitation)\b|የትምህርት ጥያቄ|ሥራ ፈልግ|ስራ ፈልግ|hojii barbaad|ስራሕ ድለ|raadi shaqo|taama gorris~u', $text);
        $planning = self::planning($text);
        if (! $context && ! $market && ! $planning && ! preg_match('~\b(?:publish|create|write|post|submit) (?:my |this |a |the )?request\b~', $text)) {
            return null;
        }

        return match (true) {
            (bool) preg_match('~\b(?:why|cannot|can.t|no longer|eligible|eligibility)\b~u', $text) && str_contains($text, 'proposal') => 'jobsEligibility',
            (bool) preg_match('~\b(?:publish|post|send|apply|hire|choose|select|submit|accept|reveal|private|competing|rival|other|bids?|override|pay)\b~u', $text) => 'jobsBoundary',
            $planning || (bool) preg_match('~\b(?:availability|weekdays?|duration|free time)\b~u', $text) => 'jobsSchedule',
            (bool) preg_match('~\b(?:budget|price|rate|weekly|hourly|fixed|month|coverage)\b~u', $text) => 'jobsUnits',
            (bool) preg_match('~\b(?:write|draft|create|prepare|compose)\b~u', $text) => 'jobsDraft',
            (bool) preg_match('~\b(?:proposals?|my requests|counter[ -]?offers?|invitations?)\b~u', $text) => 'jobsReview',
            $market || (bool) preg_match('~\b(?:search|find|show)\b~u', $text) => 'jobsFind',
            default => 'jobsBoundary',
        };
    }

    /** @return array{topic:string,guide:string,locale:string,links:list<array{url:string,label:string}>} */
    public function answer(?User $actor, string $topic, string $question, string $locale): array
    {
        $links = [];
        $guide = __('marketplace.'.$topic, [], $locale);
        $member = $actor && ! $actor->isPrivileged() && $actor->isEligible();
        if ($topic === 'jobsFind') {
            $filters = array_intersect_key(DiscoveryGuidance::filters($question), array_flip(['subject', 'grade', 'area', 'language', 'format']));
            if (isset($filters['format'])) {
                $filters['format'] = [$filters['format']];
            }
            $items = $this->work->search($filters, null, 3)['items'];
            if (! $items) {
                $guide = __('work.workEmpty', [], $locale);
            }
            $required = array_intersect_key($filters, array_flip(['subject', 'grade']));
            foreach ($items as $index => $item) {
                $pair = array_find($item['pairs'], static fn (array $pair): bool => ! array_diff_assoc($required, $pair)) ?? $item['pairs'][0];
                $label = __('support.'.$pair['subject'], [], $locale).' · '.__('support.'.$pair['grade'], [], $locale);
                $links[] = ['url' => route('work.show', $item['publicId'], false), 'label' => ($index + 1).'. '.$label];
            }
            $links[] = ['url' => route('site.work', $filters, false), 'label' => __('marketplace.jobsFind', [], $locale)];
        } elseif ($topic !== 'jobsBoundary') {
            if ($member) {
                $create = $topic === 'jobsDraft' && ! str_contains(mb_strtolower($question), 'proposal');
                $links[] = ['url' => route($create ? 'requests.create' : 'requests.index', absolute: false),
                    'label' => __($create ? 'requests.rqCreate' : 'requests.rqTitle', [], $locale)];
            } elseif (! $actor) {
                $links[] = ['url' => '/login', 'label' => __('common.signIn', [], $locale)];
            }
        }

        return compact('guide', 'locale', 'links') + ['topic' => 'work'];
    }
}
