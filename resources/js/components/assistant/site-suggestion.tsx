import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';
import { languages } from '@/lib/translations';
import type { Locale } from '@/lib/translations';

type Suggestion = {
    edition: number;
    original: string;
    language: Locale;
    target: Locale;
    status: 'original' | 'pending' | 'ready' | 'disabled' | 'failed';
    text?: string;
    retryable?: boolean;
    origin?: 'ai' | 'human' | 'author';
    provider?: 'simulation' | 'openai';
};

const fields = {
    description: 'edit_description',
    about: 'edit_about',
    help: 'edit_help',
} as const;

export default function SiteSuggestion({ target }: { target: Locale }) {
    const { t } = useLanguage();
    const { ai } = usePage().props;
    const [open, setOpen] = useState(false);
    const [field, setField] = useState('description');
    if (!ai.siteTranslation || !ai.scope || target === 'en') return null;

    return (
        <details
            className="rounded-xl border bg-card p-4"
            onToggle={(e) => setOpen(e.currentTarget.open)}
        >
            <summary className="cursor-pointer font-semibold">
                {t('aiSiteSuggestion')}
            </summary>
            {open && (
                <div className="mt-3 space-y-4 text-sm">
                    <p>{t('aiReviewSuggestion')}</p>
                    <label className="grid gap-2 font-medium">
                        {t('originalText')} · <span lang="en">English</span>
                        <select
                            className="workspace-input"
                            value={field}
                            onChange={(e) => setField(e.target.value)}
                        >
                            {Object.entries(fields).map(([field, label]) => (
                                <option key={field} value={field}>
                                    {t(label)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Passage
                        key={[field, target, ai.scope, ai.mode].join(':')}
                        field={field}
                        target={target}
                    />
                </div>
            )}
        </details>
    );
}

function Passage({ field, target }: { field: string; target: Locale }) {
    const { t, format } = useLanguage();
    const { ai } = usePage().props;
    const [value, setValue] = useState<Suggestion>();
    const [error, setError] = useState(false);
    const [busy, setBusy] = useState(false);
    const [copied, copy] = useClipboard();
    const [copyFailed, setCopyFailed] = useState(false);
    const status = useRef<HTMLDivElement>(null);
    const controller = useRef<AbortController | null>(null);
    const timer = useRef<number | undefined>(undefined);
    const { scope } = ai;
    const load = useCallback(
        async function load(
            generate?: Suggestion,
            attempt = 0,
            edition = generate?.edition,
        ): Promise<void> {
            controller.current?.abort();
            const request = new AbortController();
            controller.current = request;
            clearTimeout(timer.current);
            if (generate) status.current?.focus();
            setBusy(true);
            setError(false);
            try {
                const args = { locale: target, field };
                const response = await fetch(
                    '/owner/content/translation' +
                        (generate ? '' : '?' + new URLSearchParams(args)),
                    {
                        credentials: 'same-origin',
                        redirect: 'error',
                        cache: 'no-store',
                        method: generate ? 'POST' : 'GET',
                        headers: { ...requestHeaders(), 'X-AI-Scope': scope },
                        body: generate
                            ? JSON.stringify({
                                  ...args,
                                  edition,
                                  retry: generate.retryable === true,
                              })
                            : undefined,
                        signal: request.signal,
                    },
                );
                if (!response.ok) throw new Error();
                const data: Suggestion = await response.json();
                if (request.signal.aborted) return;
                if (
                    data.target !== target ||
                    data.language !== 'en' ||
                    (edition !== undefined && edition !== data.edition) ||
                    attempt >= 30
                )
                    throw new Error();
                setValue(data);
                if (data.status === 'pending')
                    timer.current = window.setTimeout(
                        () => void load(undefined, attempt + 1, data.edition),
                        2000,
                    );
            } catch {
                if (!request.signal.aborted) setError(true);
            } finally {
                if (!request.signal.aborted) setBusy(false);
            }
        },
        [field, target, scope],
    );

    useEffect(() => {
        void load();
        return () => {
            controller.current?.abort();
            clearTimeout(timer.current);
        };
    }, [load]);

    if (error)
        return (
            <div role="alert">
                <p>{t('contentUnavailable')}</p>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => void load()}
                >
                    {t('retry')}
                </Button>
            </div>
        );
    if (!value) return <p role="status">{t('loading')}</p>;
    const ready = value.status === 'ready' && value.text;
    return (
        <>
            <div>
                <strong>
                    {t('revision')} {format.number(value.edition)} ·{' '}
                    <span lang="en">English</span>
                </strong>
                <p lang="en">{value.original}</p>
            </div>
            <div role="status" aria-atomic="true" ref={status} tabIndex={-1}>
                {(value.status === 'pending' ||
                    (busy && value.status === 'original')) &&
                    t('translationPending')}
                {value.status === 'disabled' && t('translationDisabled')}
                {value.status === 'failed' && t('translationFailed')}
                {ready && (
                    <>
                        <strong>
                            {t(
                                value.origin === 'author'
                                    ? 'authorTranslation'
                                    : value.origin !== 'ai'
                                      ? 'humanTranslation'
                                      : value.provider === 'simulation'
                                        ? 'translationSimulated'
                                        : 'translationLive',
                            )}{' '}
                            ·{' '}
                            <span lang={target}>
                                {languages[target].native}
                            </span>
                        </strong>
                        <p lang={target}>{ready}</p>
                    </>
                )}
            </div>
            {(value.status === 'original' || value.retryable) && (
                <>
                    {!ai.fake && <p>{t('aiTerms')}</p>}
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={() => void load(value)}
                    >
                        {t(
                            ai.fake
                                ? 'translationSimulated'
                                : 'translationGenerate',
                        )}{' '}
                        · <span lang={target}>{languages[target].native}</span>
                    </Button>
                </>
            )}
            {ready && (
                <Button
                    variant="outline"
                    type="button"
                    onClick={async () => setCopyFailed(!(await copy(ready)))}
                >
                    {t(copied ? 'copied' : 'aiCopySuggestion')}
                </Button>
            )}
            {copyFailed && <p role="alert">{t('aiCopyFailed')}</p>}
        </>
    );
}
