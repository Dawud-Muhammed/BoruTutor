import { usePage } from '@inertiajs/react';
import { index } from '@/routes/discovery';
import type { Locale } from '@/lib/translations';
import type { LabelKey } from '@/types/workspace';

const topics = [
    'Account',
    'Eligibility',
    'Online',
    'InPerson',
    'Guardian',
    'Languages',
    'Access',
    'Photo',
    'Calendar',
    'Availability',
] as const;
type Field =
    | 'name'
    | 'searchLabel'
    | 'signupLabel'
    | 'logoAlt'
    | 'heroAlt'
    | 'eyebrow'
    | 'headline'
    | 'emphasis'
    | 'description'
    | 'findTutor'
    | 'findWork'
    | 'courses'
    | 'volunteer'
    | 'online'
    | 'inPerson'
    | 'inclusion'
    | 'volunteerBody'
    | 'workBody'
    | 'coursesBody'
    | 'howAccount'
    | 'howChoose'
    | 'howAgree'
    | 'howComplete'
    | 'about'
    | 'help'
    | 'footer'
    | 'email'
    | 'phone'
    | `faq${(typeof topics)[number]}${'Q' | 'A'}`;
export type Site = {
    locale: Locale;
    revision: number;
    fields: Record<Field, string>;
    popular: LabelKey[];
};
export type Section =
    | 'home'
    | 'how-it-works'
    | 'faq'
    | 'contact'
    | 'about'
    | 'volunteer'
    | 'find-work'
    | 'courses-books';
export { topics };

export function useSite() {
    const {
        props: { site, preview, section },
        url,
    } = usePage<{
        site?: Site;
        preview?: boolean;
        section?: Section | 'tutors';
    }>();
    const href = (page: Section | 'tutors') => {
        if (page === 'tutors') return index.url();
        if (!preview) return page === 'home' ? '/' : '/' + page;
        const target = new URL(url, 'https://localhost');
        target.searchParams.set('page', page);
        return target.pathname + target.search;
    };
    return { site, section, preview, href };
}
