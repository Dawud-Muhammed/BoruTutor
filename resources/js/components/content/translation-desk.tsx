import { useState } from 'react';
import { Languages } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import { languages } from '@/lib/translations';
import type { Locale } from '@/lib/translations';
import type { Sections } from './fields';
import { useFieldLabel } from './fields';
import type { Desk, Suggestions, Target } from './reviews';
import { pendingReview, labels, stateLabels } from './reviews';
import RequestTranslations from './request-translations';
import ReviewField from './review-field';

type Props = {
    desk: Desk;
    locale: Locale;
    sections: Sections;
    suggestions: Suggestions;
    blocked: boolean;
    dirty: boolean;
    onDirty: (state: boolean) => void;
};

export default function TranslationDesk({
    desk,
    locale,
    sections,
    suggestions,
    blocked,
    dirty,
    onDirty,
}: Props) {
    const { t, format } = useLanguage();
    const label = useFieldLabel(sections);
    const targets = (Object.keys(languages) as Locale[]).filter(
        (l): l is Target => l !== 'en' && !!desk.editions[l],
    );
    const source = desk.editions.en;
    const [choice, choose] = useState<Target>(
        locale === 'en' ? targets[0] : locale,
    );
    const [key, select] = useState<string>();
    const target = targets.includes(choice) ? choice : targets[0];
    const page = desk.editions[target];
    if (!source || !page) return null;
    const keys = Object.keys(desk.translatable);
    const needs = targets.reduce(
        (sum, l) => sum + pendingReview(desk.editions[l]!).length,
        0,
    );
    const field =
        key ??
        source.changed.find((k) => keys.includes(k)) ??
        pendingReview(page)[0] ??
        keys[0];
    return (
        <details
            className="workspace-surface px-[var(--surface-gap)]"
            data-test="translation-panel"
        >
            <summary className="workspace-heading cursor-pointer py-4">
                <Languages className="mx-2 inline size-5" aria-hidden />
                {t('cmsDesk')}{' '}
                <span className="text-sm font-normal text-muted-foreground">
                    · {t('reviewChanges')} ({format.number(needs)})
                </span>
            </summary>
            <div className="min-w-0 space-y-5 pb-5">
                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,8rem),1fr))] gap-2">
                    {targets.map((l) => {
                        const item = desk.editions[l]!;
                        const count = Object.values(item.states).filter(
                            (s) => s === 'outdated',
                        ).length;
                        const missing = Object.values(item.states).filter(
                            (s) => s === 'missing',
                        ).length;
                        return (
                            <button
                                key={l}
                                type="button"
                                data-test={'review-' + l}
                                aria-pressed={l === target}
                                disabled={dirty}
                                onClick={() => choose(l)}
                                className="motion-select grid min-w-0 gap-1 rounded-lg border p-3 text-start text-sm hover:bg-muted aria-pressed:border-link aria-pressed:bg-secondary"
                            >
                                <strong lang={l}>{languages[l].native}</strong>
                                <span>
                                    {t('cmsOutdated')} · {format.number(count)}
                                </span>
                                {missing > 0 && (
                                    <span>
                                        {t('contentMissing')} ·{' '}
                                        {format.number(missing)}
                                    </span>
                                )}
                                <progress
                                    aria-hidden
                                    className="my-1 h-1.5 w-full accent-primary"
                                    max={keys.length || 1}
                                    value={
                                        keys.length - pendingReview(item).length
                                    }
                                />
                                <span className="text-muted-foreground">
                                    {format.number(
                                        keys.length -
                                            pendingReview(item).length,
                                    )}{' '}
                                    / {format.number(keys.length)}
                                </span>
                            </button>
                        );
                    })}
                </div>
                <RequestTranslations
                    disabled={blocked || dirty}
                    sections={sections}
                    source={source}
                    desk={desk}
                    targets={targets}
                    suggestions={suggestions}
                />
                <label className="grid min-w-0 gap-2 border-t pt-4 font-semibold">
                    {t('cmsCompare')}
                    <select
                        data-test="review-field"
                        className="workspace-input"
                        value={field}
                        disabled={dirty}
                        onChange={(e) => select(e.target.value)}
                    >
                        {keys.map((k) => {
                            const entry = suggestions[target]?.[k];
                            return (
                                <option value={k} key={k}>
                                    {label(k)} ·{' '}
                                    {t(
                                        entry
                                            ? labels[entry.status]
                                            : stateLabels[page.states[k]],
                                    )}
                                </option>
                            );
                        })}
                    </select>
                </label>
                <ReviewField
                    key={target + field}
                    page={page}
                    source={source}
                    field={field}
                    suggestion={suggestions[target]?.[field]}
                    locale={locale}
                    max={desk.translatable[field]}
                    target={target}
                    disabled={blocked}
                    onDirty={onDirty}
                />
            </div>
        </details>
    );
}
