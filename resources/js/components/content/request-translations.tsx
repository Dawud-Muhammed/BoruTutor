import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { requestHeaders } from '@/lib/http';
import { useLanguage } from '@/hooks/use-language';
import { languages } from '@/lib/translations';
import { translations } from '@/routes/owner/content';
import type { LabelKey } from '@/types/workspace';
import { useFieldLabel } from './fields';
import type { Sections } from './fields';
import { toggle } from './reviews';
import type { Desk, Suggestions, Target, TranslationPage } from './reviews';

const modes = {
    changed: 'cmsChanged',
    outdated: 'cmsOutdated',
    missing: 'contentMissing',
    failed: 'cmsFailed',
    choose: 'cmsSelect',
} as const;
type Mode = keyof typeof modes;
type Props = {
    source: TranslationPage;
    desk: Desk;
    targets: Target[];
    suggestions: Suggestions;
    sections: Sections;
    disabled: boolean;
};

export default function RequestTranslations({
    source,
    desk,
    targets,
    suggestions,
    sections,
    disabled,
}: Props) {
    const { ai } = usePage().props;
    const { t, format } = useLanguage();
    const label = useFieldLabel(sections);
    const [selected, setSelected] = useState(targets);
    const [mode, setMode] = useState<Mode>('changed');
    const [fields, choose] = useState<string[]>([]);
    const [terms, setTerms] = useState('');
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<LabelKey>();
    const keys = Object.keys(desk.translatable).filter((k) => source.fields[k]);
    const items = Object.values(suggestions).flatMap((x) => Object.values(x));
    const pending = items.filter((x) => x.status === 'pending').length;
    const waiting = items.filter((x) => x.status === 'ready').length;
    useEffect(() => {
        if (!pending || disabled || busy || !ai.siteTranslation) return;
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible')
                router.reload({ only: ['suggestions'], preserveErrors: true });
        }, 2200);
        return () => clearInterval(timer);
    }, [pending, disabled, busy, ai.siteTranslation]);
    if (!ai.siteTranslation)
        return <p className="rounded-lg bg-muted p-3">{t('cmsManualOnly')}</p>;
    const entries = selected.flatMap((locale) => {
        const page = desk.editions[locale];
        if (!page) return [];
        const list = keys.filter((key) => {
            const status = page.states[key];
            switch (mode) {
                case 'choose':
                    return fields.includes(key);
                case 'failed':
                    return suggestions[locale]?.[key]?.status === 'failed';
                case 'changed':
                    return status === 'missing' || status === 'outdated';
                default:
                    return status === mode;
            }
        });
        return list.length ? [{ locale, list, version: page.version }] : [];
    });
    async function send() {
        if (!entries.length || busy || disabled) return;
        setBusy(true);
        setError(undefined);
        try {
            const response = await fetch(translations.url(), {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                headers: { ...requestHeaders(), 'X-AI-Scope': ai.scope },
                body: JSON.stringify({
                    sourceVersion: source.version,
                    confirmed: true,
                    retry: mode === 'failed',
                    targets: Object.fromEntries(
                        entries.map((x) => [x.locale, x.version]),
                    ),
                    fields: Object.fromEntries(
                        entries.map((x) => [x.locale, x.list]),
                    ),
                    terms: terms
                        .split('\n')
                        .map((term) => term.trim())
                        .filter(Boolean),
                }),
            });
            if (!response.ok) {
                setError(
                    response.status === 429
                        ? 'aiLimit'
                        : response.status === 409
                          ? 'contentStale'
                          : response.status === 422
                            ? 'contentInvalid'
                            : 'aiUnavailable',
                );
            } else {
                await response.json();
                router.reload({ only: ['suggestions'], preserveErrors: true });
            }
        } catch {
            setError('aiUnavailable');
        } finally {
            setOpen(false);
            setBusy(false);
        }
    }
    const disclosure = t(ai.fake ? 'translationSimulated' : 'cmsConsent');
    return (
        <section className="min-w-0 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="font-semibold">{t('cmsGenerate')}</h3>
                <span className="rounded-md bg-muted px-2 py-1 text-sm">
                    {t(ai.fake ? 'translationSimulated' : 'translationLive')}
                </span>
            </div>
            <fieldset disabled={busy || disabled} className="min-w-0 space-y-3">
                <legend className="text-sm font-medium">
                    {t('cmsRegion')}
                </legend>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            setSelected(
                                selected.length === targets.length
                                    ? []
                                    : targets,
                            )
                        }
                        aria-pressed={selected.length === targets.length}
                    >
                        {t('all')}
                    </Button>
                    {targets.map((locale) => (
                        <label
                            key={locale}
                            className="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm has-checked:border-link has-checked:bg-muted"
                        >
                            <input
                                type="checkbox"
                                checked={selected.includes(locale)}
                                onChange={() =>
                                    setSelected(toggle(selected, locale))
                                }
                            />
                            <span lang={locale}>
                                {languages[locale].native}
                            </span>
                        </label>
                    ))}
                </div>
                <div className="grid items-end gap-3 md:grid-cols-2">
                    <label className="grid min-w-0 gap-1 text-sm">
                        {t('cmsSelect')}
                        <select
                            className="workspace-input"
                            data-test="translation-filter"
                            value={mode}
                            onChange={(e) => setMode(e.target.value as Mode)}
                        >
                            {(Object.keys(modes) as Mode[]).map((k) => (
                                <option key={k} value={k}>
                                    {t(modes[k])}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Button
                        type="button"
                        disabled={!entries.length}
                        data-test="translation-request"
                        onClick={() => setOpen(true)}
                    >
                        {t(mode === 'failed' ? 'retry' : 'cmsGenerate')} ·{' '}
                        {format.number(
                            entries.reduce((n, e) => n + e.list.length, 0),
                        )}
                    </Button>
                </div>
                {mode === 'choose' && (
                    <div className="grid max-h-72 gap-1 overflow-y-auto p-1 sm:grid-cols-2">
                        {keys.map((key) => (
                            <label
                                key={key}
                                className="flex min-h-11 items-center gap-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    checked={fields.includes(key)}
                                    onChange={() => choose(toggle(fields, key))}
                                />
                                {label(key)}
                            </label>
                        ))}
                    </div>
                )}
                <details>
                    <summary className="cursor-pointer py-2 text-sm">
                        {t('cmsTerms')}
                    </summary>
                    <textarea
                        className="workspace-input"
                        aria-label={t('cmsTerms')}
                        rows={2}
                        value={terms}
                        maxLength={780}
                        onChange={(e) => setTerms(e.target.value)}
                    />
                </details>
            </fieldset>
            <p
                role="status"
                className="text-sm"
                data-test="translation-progress"
            >
                {t('cmsPending')} · {format.number(pending)}　{t('cmsReady')} ·{' '}
                {format.number(waiting)}　{t('cmsFailed')} ·{' '}
                {format.number(items.length - pending - waiting)}
            </p>
            {error && <p role="alert">{t(error)}</p>}
            <Dialog
                open={open}
                onOpenChange={(x) => {
                    if (!busy) setOpen(x);
                }}
            >
                <DialogContent
                    onCloseAutoFocus={(e) => {
                        e.preventDefault();
                        document
                            .querySelector<HTMLButtonElement>(
                                '[data-test=translation-request]',
                            )
                            ?.focus();
                    }}
                >
                    <DialogTitle>{t('cmsSend')}</DialogTitle>
                    <DialogDescription>{disclosure}</DialogDescription>
                    <p>
                        {t('cmsSource')} · {format.number(source.version)}
                    </p>
                    {entries.map((e) => (
                        <div key={e.locale}>
                            <strong lang={e.locale}>
                                {languages[e.locale].native}
                            </strong>
                            <p className="text-sm">
                                {e.list.map((k) => label(k)).join(' · ')}
                            </p>
                        </div>
                    ))}
                    <details>
                        <summary className="cursor-pointer py-2">
                            {t('originalText')}
                        </summary>
                        {[...new Set(entries.flatMap((e) => e.list))].map(
                            (k) => (
                                <p key={k} lang="en" className="py-1">
                                    {source.fields[k]}
                                </p>
                            ),
                        )}
                    </details>
                    {terms && <p>{terms}</p>}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="outline" disabled={busy}>
                                {t('cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            data-test="translation-confirm"
                            onClick={send}
                            disabled={busy || disabled}
                        >
                            {t(busy ? 'loading' : 'cmsSend')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
