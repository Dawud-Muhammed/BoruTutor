<?php

declare(strict_types=1);

namespace App\Support\Localization;

use App\Enums\AccountCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpFoundation\AcceptHeader;

final class Languages
{
    public const DEFAULT = 'en';

    public const ZONE = 'Africa/Addis_Ababa';

    public const SUPPORTED = [
        'en' => ['name' => 'English', 'native' => 'English', 'region' => 'en-ET', 'dir' => 'ltr'],
        'am' => ['name' => 'Amharic', 'native' => 'አማርኛ', 'region' => 'am-ET', 'dir' => 'ltr'],
        'om' => ['name' => 'Afaan Oromo', 'native' => 'Afaan Oromoo', 'region' => 'om-ET', 'dir' => 'ltr'],
        'ti' => ['name' => 'Tigrinya', 'native' => 'ትግርኛ', 'region' => 'ti-ET', 'dir' => 'ltr'],
        'so' => ['name' => 'Somali', 'native' => 'Soomaali', 'region' => 'so-ET', 'dir' => 'ltr'],
        'aa' => ['name' => 'Afar', 'native' => 'Qafar af', 'region' => 'aa-ET', 'dir' => 'ltr'],
    ];

    public const UI = ['common', 'access', 'account', 'ai', 'workspace', 'governance', 'privilege', 'calendar', 'notifications', 'support', 'photo', 'site', 'publishing', 'commission', 'profiles', 'verification', 'cms', 'branding', 'family', 'groups', 'observation', 'participation', 'discovery', 'search', 'market', 'work', 'requests', 'offers', 'marketplace', 'agreements', 'commercial', 'bookings', 'communication'];

    // Delivered through the authenticated assistant, never bundled into language switch responses.
    public const SERVER_GUIDES = [
        'msgHelp', 'msgRefuse',
        'bkHelpBoundary', 'bkHelpReserved', 'bkHelpExpiry', 'bkHelpWindow',
        'agHelpBoundary', 'agHelpChoose', 'aiPublishingGuide', 'aiCommissionGuide', 'aiParticipationQuestion', 'aiMemberOnly',
        'aiFamilyGuide', 'aiGroupGuide', 'aiGroupAuthority', 'aiObservationGuide',
        'jobsBoundary', 'jobsUnits', 'jobsSchedule', 'jobsDraft', 'jobsReview', 'jobsEligibility',
        'aiConcernGuide', 'aiParticipationRefusal',
        'aiSearchQuestion', 'aiSearchEmpty', 'aiSearchMatches', 'aiSearchWhy', 'aiSearchCompare', 'aiSearchPrivate', 'aiSearchSaved',
    ];

    public const GROUPS = [...self::UI, 'auth', 'mobile', 'google', 'validation', 'sms', 'errors'];

    public static function valid(mixed $code): ?string
    {
        return is_string($code) && isset(self::SUPPORTED[$code]) ? $code : null;
    }

    public static function guest(Request $request): string
    {
        if ($locale = self::valid($request->cookie('locale'))) {
            return $locale;
        }
        foreach (AcceptHeader::fromString($request->header('Accept-Language'))->all() as $item) {
            if ($item->getQuality() > 0 && preg_match('/^([a-z]{2})(?:-[a-z0-9]{1,8})*$/iD', $item->getValue(), $parts)
                && ($locale = self::valid(strtolower($parts[1])))) {
                return $locale;
            }
        }

        return self::DEFAULT;
    }

    /** @return array<string, string> */
    public static function group(string $group, string $locale): array
    {
        $locale = self::valid($locale) ?? self::DEFAULT;
        $messages = Lang::get($group, [], $locale);
        $fallback = $locale === self::DEFAULT ? [] : Lang::get($group, [], self::DEFAULT);

        return (is_array($messages) ? $messages : []) + (is_array($fallback) ? $fallback : []);
    }

    /** @return array<string, string> */
    public static function messages(string $locale, ?Request $page = null): array
    {
        $messages = [];
        $groups = match (true) {
            $page === null => self::UI,
            $page->routeIs('home', 'site.*', 'owner.content.preview') => ['common', 'site', 'support'],
            $page->is('owner/*', 'staff/*', 'dashboard') => ['common', 'access', 'account', 'workspace', 'governance'],
            $page->is('settings/*') => ['common', 'access', 'account', 'workspace', 'privilege'],
            $page->routeIs('invitation.*') => ['common', 'access', 'privilege'],
            default => ['common', 'access'],
        };
        if ($page) {
            $groups[] = 'marketplace';
            if ($page->is('find-work*', 'saved-work*', 'requests*') || $page->routeIs('home', 'owner.content.preview')) {
                array_push($groups, 'work', 'site', 'support', 'profiles', 'workspace', 'discovery', 'market', 'search', 'family', 'governance', 'requests');
            }
            if ($page->is('requests*')) {
                array_push($groups, 'offers', 'groups', 'account', 'photo', 'publishing', 'commission');
            }
            if ($page->is('tutors/*')) {
                $groups[] = 'requests';
            }
            $groups[] = 'calendar';
            if ($page->routeIs('home', 'discovery.*', 'owner.content.preview', 'bookmarks.index')) {
                array_push($groups, 'site', 'support', 'profiles', 'workspace', 'discovery', 'market', 'search', 'access');
                $messages['familyGrade'] = self::group('family', $locale)['familyGrade'];
                $messages['qualifications'] = self::group('governance', $locale)['qualifications'];
            }
            if ($page->is('profile/*', 'tutors/*')) {
                array_push($groups, 'discovery', 'market', 'search');
            }
        }
        if ($page?->user()) {
            $groups[] = 'notifications';
            $messages += array_intersect_key(self::group('communication', $locale), array_flip(['msgTitle', 'msgUnread', 'msgReload']));
            if ($page->is('messages*', 'bookings*', 'requests*')) {
                $groups[] = 'communication';
            }
            if ($page->is('dashboard')) {
                $messages['familyDeclined'] = self::group('family', $locale)['familyDeclined'];
            }
            if ($page->is('messages*')) {
                $messages['sgConcern'] = self::group('groups', $locale)['sgConcern'];
            }
            $messages['bkTitle'] = self::group('bookings', $locale)['bkTitle'];
            if ($page->is('bookings*', 'agreements*', 'dashboard')) {
                $groups[] = 'bookings';
            }
            if ($page->is('bookings*')) {
                array_push($groups, 'agreements', 'commercial', 'requests', 'family', 'groups', 'offers', 'work', 'support', 'account', 'governance');
            }
            $messages += array_intersect_key(self::group('agreements', $locale), array_flip(['agTitle', 'agOpen', 'agAccepted']));
            $messages += array_intersect_key(self::group('commercial', $locale), array_flip(['comPayout', 'comConditions', 'eventConditionsPublished']));
            if ($page->is('agreements*', 'dashboard', 'requests*')) {
                $groups[] = 'agreements';
            }
            if ($page->is('agreements*', 'owner/conditions', 'tutor/payout')) {
                array_push($groups, 'commercial', 'commission', 'account', 'governance', 'publishing', 'photo');
            }
            if ($page->is('agreements*')) {
                array_push($groups, 'site', 'work', 'support', 'requests', 'offers', 'groups', 'family', 'discovery', 'market', 'search', 'observation');
            }
            $messages += array_intersect_key(self::group('requests', $locale), array_flip(['rqTitle', 'rqCreate', 'rqOpen', 'rqInbox']));
            $groups[] = 'participation';
            $messages['savedTutors'] = self::group('market', $locale)['savedTutors'];
            $messages['findTitle'] = self::group('discovery', $locale)['findTitle'];
            if ($page->is('family*', 'groups*', 'observation*')) {
                array_push($groups, 'family', 'groups', 'observation', 'support', 'account', 'governance');
            }
            if (! in_array('workspace', $groups, true)) {
                $groups[] = 'workspace';
            }
        }
        if ($page?->user() || $page?->is('tutors/*')) {
            $groups[] = 'profiles';
            $groups[] = 'verification';
        }
        if ($page?->is('profile', 'profile/*', 'tutors/*', 'staff/verifications*')) {
            $groups[] = 'support';
            $groups[] = 'site';
            $groups[] = 'photo';
            $groups[] = 'account';
            $groups[] = 'workspace';
            $groups[] = 'governance';
            if ($page->is('profile', 'profile/*')) {
                $messages += array_intersect_key(self::group('publishing', $locale), array_flip(['contentUnsaved', 'contentLeave', 'contentStale', 'edit_description']));
                $messages['feeFormat'] = self::group('commission', $locale)['feeFormat'];
            }
        }
        if ($page?->is('settings/profile')) {
            $groups[] = 'photo';
        }
        if ($page?->is('settings/support', 'owner/content')) {
            $groups[] = 'support';
        }
        if ($page && (config('ai.assistant') || config('ai.translation') || $page->routeIs('translations.demo'))) {
            $groups[] = 'ai';
        }
        if ($page?->user()?->category === AccountCategory::Owner) {
            $groups[] = 'publishing';
            $groups[] = 'branding';
            if ($page->is('owner/content')) {
                $groups[] = 'cms';
                $groups[] = 'photo';
            }
            $groups[] = 'commission';
            $messages['aiSiteSuggestion'] = self::group('ai', $locale)['aiSiteSuggestion'];
        }
        foreach ($groups as $group) {
            $messages += self::group($group, $locale);
        }

        return array_diff_key($messages, array_flip(self::SERVER_GUIDES));
    }
}
