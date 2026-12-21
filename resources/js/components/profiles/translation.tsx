import { usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';

type Props = {
    profile?: string | null;
    revision: number;
    field: 'bio' | 'headline' | 'brief';
    text: string;
};

type Result = {
    status:
        | 'ready'
        | 'original'
        | 'failed'
        | 'disabled'
        | 'pending'
        | 'missing';
    text?: string;
    retryable?: boolean;
    field?: string;
    version?: number;
    target?: string;
    provider?: string;
};

export default function Translation(props: Props) {
    const { ai } = usePage().props;
    const { locale } = useLanguage();
    if (!ai.profileTranslation || !ai.scope || !props.profile || !props.text)
        return props.text;
    return (
        <Passage
            key={[
                props.profile,
                props.revision,
                props.field,
                ai.mode,
                ai.scope,
                locale,
            ].join(':')}
            {...props}
        />
    );
}

function Passage({ profile, revision, field, text }: Props) {
    const { t, locale } = useLanguage();
    const { ai } = usePage().props;
    const [result, setResult] = useState<Result>();
    const [original, setOriginal] = useState(false);
    const active = useRef<AbortController | null>(null);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => {
        function stop() {
            clearTimeout(timer.current);
            active.current?.abort();
            active.current = null;
        }
        function reset() {
            if (document.hidden) {
                stop();
                setResult(undefined);
                setOriginal(false);
            }
        }
        document.addEventListener('visibilitychange', reset);
        return () => {
            document.removeEventListener('visibilitychange', reset);
            stop();
        };
    }, []);

    async function load(poll = 0) {
        if (active.current && poll === 0) return;
        const controller = new AbortController();
        active.current = controller;
        setResult({ status: 'pending' });
        const params = { locale, field, version: String(revision) };
        const path =
            (field === 'brief' ? '/find-work/' : '/tutors/') +
            encodeURIComponent(profile ?? '') +
            '/translation';
        try {
            const response = await fetch(
                poll ? path + '?' + new URLSearchParams(params) : path,
                {
                    method: poll ? 'GET' : 'POST',
                    redirect: 'error',
                    cache: 'no-store',
                    signal: controller.signal,
                    headers: { ...requestHeaders(), 'X-AI-Scope': ai.scope },
                    body: poll
                        ? undefined
                        : JSON.stringify({
                              ...params,
                              version: revision,
                              retry: result?.status === 'failed',
                          }),
                },
            );
            if (controller.signal.aborted) return;
            if ([401, 403, 404, 409, 419, 422].includes(response.status)) {
                setResult({ status: 'missing' });
                return;
            }
            if (!response.ok) throw new Error();
            const next: Result = await response.json();
            if (controller.signal.aborted) return;
            if (
                next.target !== locale ||
                next.field !== field ||
                next.version !== revision
            ) {
                setResult({ status: 'missing' });
                return;
            }
            if (next.status === 'pending') {
                if (poll >= 22) throw new Error();
                timer.current = window.setTimeout(
                    () => void load(poll + 1),
                    Math.min(4000, 900 * 1.5 ** poll),
                );
                return;
            }
            if (
                next.status === 'ready' &&
                (next.provider !== (ai.fake ? 'simulation' : 'openai') ||
                    !next.text)
            )
                throw new Error();
            setResult(next);
        } catch {
            if (!controller.signal.aborted)
                setResult({ status: 'failed', retryable: true });
        } finally {
            if (active.current === controller) active.current = null;
        }
    }

    const status = result?.status;
    const ready = status === 'ready';
    const showing = ready && !original;
    const busy = status === 'pending';
    const note = {
        original: 'aiTranslationSame',
        failed: 'translationFailed',
        disabled: 'translationDisabled',
        pending: 'translationPending',
        missing: 'contentUnavailable',
        ready: showing
            ? ai.fake
                ? 'translationSimulated'
                : 'translationLive'
            : 'originalText',
    } as const;
    const action = ready
        ? showing
            ? 'showOriginal'
            : 'showTranslation'
        : status === 'failed'
          ? 'retry'
          : ai.fake
            ? 'showTranslation'
            : 'translationGenerate';
    const unavailable =
        status === 'disabled' ||
        status === 'original' ||
        status === 'missing' ||
        (status === 'failed' && !result?.retryable);

    return (
        <>
            <span lang={showing ? locale : undefined} dir="auto">
                {showing ? result?.text : text}
            </span>
            <span className="mt-1 flex flex-wrap items-center gap-x-3 text-sm leading-snug font-medium">
                <button
                    type="button"
                    className="action-link inline-flex min-h-11 items-center gap-1 text-start"
                    data-test={'translate-' + field}
                    aria-disabled={busy || unavailable}
                    onClick={() => {
                        if (busy || unavailable) return;
                        if (ready) setOriginal(!original);
                        else void load();
                    }}
                >
                    <Languages aria-hidden className="size-4 shrink-0" />
                    {t(action)}
                </button>
                <span role="status">{status && t(note[status])}</span>
            </span>
        </>
    );
}
