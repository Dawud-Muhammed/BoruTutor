import type { Values } from './fields';
import type { Locale } from '@/lib/translations';

export type Target = Exclude<Locale, 'en'>;
export const stateLabels = {
    current: 'cmsCurrent',
    manual: 'cmsManual',
    reviewed: 'cmsReviewed',
    unreviewed: 'cmsMachine',
    missing: 'contentMissing',
    outdated: 'cmsOutdated',
} as const;
export const labels = {
    ready: 'cmsReady',
    pending: 'cmsPending',
    failed: 'cmsFailed',
} as const;
export type Suggestion = {
    id: string;
    status: keyof typeof labels;
    text: string | null;
    failure: string | null;
};
export type Suggestions = Partial<Record<Target, Record<string, Suggestion>>>;
export type TranslationPage = Values & {
    id: number;
    version: number;
    draft: boolean;
    live: (Values & { revision: number }) | null;
    states: Record<string, keyof typeof stateLabels>;
    changed: string[];
    complete: boolean;
};
export type Desk = {
    editions: Partial<Record<Locale, TranslationPage>>;
    translatable: Record<string, number>;
    restorable: {
        id: number;
        before: Partial<
            Record<
                Locale,
                Values & { id: number; revision: number; pending: string[] }
            >
        >;
        brand: number | null;
        priorBrand: number | null;
        actor: number;
        time: string;
    }[];
};
export type BrandDraft = {
    version: number;
    hasDraft: boolean;
    publishedId: number;
    assets: Record<string, string>;
};
export function pendingReview(page: TranslationPage) {
    return Object.keys(page.states).filter((k) =>
        ['outdated', 'unreviewed', 'missing'].includes(page.states[k]),
    );
}
export function toggle<T>(values: T[], value: T) {
    return values.includes(value)
        ? values.filter((v) => v !== value)
        : [...values, value];
}
