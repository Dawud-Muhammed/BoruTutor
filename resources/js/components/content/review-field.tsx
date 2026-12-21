import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { Locale } from '@/lib/translations';
import { languages } from '@/lib/translations';
import { review } from '@/routes/owner/content';
import { labels, stateLabels } from './reviews';
import type { Suggestion, Target, TranslationPage } from './reviews';

type Props = {
    target: Target;
    locale: Locale;
    page: TranslationPage;
    source: TranslationPage;
    field: string;
    max: number;
    suggestion?: Suggestion;
    disabled: boolean;
    onDirty: (value: boolean) => void;
};

export default function ReviewField({
    target,
    locale,
    page,
    source,
    field,
    max,
    suggestion,
    disabled,
    onDirty,
}: Props) {
    const { t, format } = useLanguage();
    const [edit, setEdit] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const value = page.fields[field];
    const modified = edit !== null && edit !== value;
    const status = useRef<HTMLParagraphElement>(null);
    useEffect(() => {
        if (!modified) return;
        const warn = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener('beforeunload', warn);
        const stop = router.on('before', (e) => {
            if (
                e.detail.visit.method === 'get' &&
                !e.detail.visit.only?.includes('suggestions') &&
                !window.confirm(t('contentLeave'))
            )
                return false;
        });
        return () => {
            window.removeEventListener('beforeunload', warn);
            stop();
        };
    }, [modified, t]);
    function write(operation: 'apply' | 'edit' | 'keep') {
        if (saving || disabled) return;
        setSaving(true);
        router.post(
            review.url(),
            {
                sourceVersion: source.version,
                version: page.version,
                locale: target,
                field,
                operation,
                returnTo: locale,
                ...(operation === 'apply'
                    ? { suggestion: suggestion?.id }
                    : operation === 'edit'
                      ? { text: edit }
                      : {}),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setEdit(null);
                    onDirty(false);
                    requestAnimationFrame(() =>
                        status.current?.focus({ preventScroll: true }),
                    );
                },
                onFinish: () => setSaving(false),
            },
        );
    }
    const failure = suggestion?.failure;
    return (
        <section
            data-test="translation-review"
            className="min-w-0 space-y-3"
            aria-busy={saving}
        >
            <p
                role="status"
                ref={status}
                tabIndex={-1}
                className="flex flex-wrap items-center gap-2 text-sm"
            >
                <strong lang={target}>{languages[target].native}</strong> ·{' '}
                {t('revision')} {format.number(page.version)}
                <span
                    className="rounded-lg bg-muted px-3 py-1 font-semibold"
                    data-test="translation-state"
                >
                    {t(stateLabels[page.states[field]])}
                </span>
                {suggestion && <span>{t(labels[suggestion.status])}</span>}
            </p>
            <div className="grid min-w-0 gap-3 lg:grid-cols-2">
                <div className="min-w-0 space-y-4 rounded-xl border bg-muted/40 p-4">
                    <div>
                        <h4 className="mb-1 text-sm font-semibold text-muted-foreground">
                            {t('cmsSource')} · {format.number(source.version)}
                        </h4>
                        <p lang="en">{source.fields[field] || '—'}</p>
                    </div>
                    <div>
                        <h4 className="mb-1 text-sm font-semibold text-muted-foreground">
                            {t('cmsLive')}
                        </h4>
                        <p lang={target}>{page.live?.fields[field] || '—'}</p>
                    </div>
                    {page.draft && (
                        <div>
                            <h4 className="mb-1 text-sm font-semibold text-muted-foreground">
                                {t('cmsDraft')}
                            </h4>
                            <p lang={target}>{value || '—'}</p>
                        </div>
                    )}
                </div>
                <div className="min-w-0 space-y-3 rounded-xl border p-4">
                    {suggestion?.status === 'ready' && (
                        <div className="grid gap-2">
                            <h4 className="text-sm font-semibold text-link">
                                {t('aiSiteSuggestion')}
                            </h4>
                            <p lang={target} data-test="translation-result">
                                {suggestion.text}
                            </p>
                            <Button
                                type="button"
                                disabled={saving || modified || disabled}
                                variant="outline"
                                data-test="translation-apply"
                                onClick={() => write('apply')}
                            >
                                {t('cmsApply')}
                            </Button>
                        </div>
                    )}
                    {suggestion?.status === 'failed' && (
                        <p role="alert">
                            {t(
                                failure === 'expired'
                                    ? 'contentStale'
                                    : failure === 'budget' ||
                                        failure === 'limit'
                                      ? 'aiLimit'
                                      : failure === 'unsafe'
                                        ? 'contentInvalid'
                                        : 'cmsFailed',
                            )}
                        </p>
                    )}
                    <label className="grid gap-2 text-sm font-semibold">
                        {t('cmsCompare')} ·{' '}
                        {format.number((edit ?? value).length)} /{' '}
                        {format.number(max)}
                        <textarea
                            data-test="translation-text"
                            lang={target}
                            className="workspace-input"
                            rows={max > 300 ? 5 : 2}
                            value={edit ?? value}
                            disabled={saving || disabled}
                            maxLength={max}
                            onChange={(e) => {
                                setEdit(e.target.value);
                                onDirty(e.target.value !== value);
                            }}
                        />
                    </label>
                    <div className="flex flex-wrap gap-2">
                        {modified ? (
                            <>
                                <Button
                                    type="button"
                                    data-test="translation-edit"
                                    disabled={saving || disabled}
                                    onClick={() => write('edit')}
                                >
                                    {t('cmsEdit')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={saving}
                                    onClick={() => {
                                        setEdit(null);
                                        onDirty(false);
                                    }}
                                >
                                    {t('cancel')}
                                </Button>
                            </>
                        ) : (
                            <Button
                                type="button"
                                data-test="translation-keep"
                                disabled={
                                    saving ||
                                    disabled ||
                                    (!value && !!source.fields[field])
                                }
                                onClick={() => write('keep')}
                            >
                                {t('cmsKeep')}
                            </Button>
                        )}
                    </div>
                </div>
            </div>
        </section>
    );
}
