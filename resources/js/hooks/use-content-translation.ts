import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { Locale } from '@/lib/translations';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';

export type TextSource = {
    id: string;
    language: Locale | null;
    original: string;
    revision: string;
};
type Result = TextSource & {
    target: Locale;
    canGenerate?: boolean;
    provider?: 'simulation' | 'openai';
    cached?: boolean;
    readFailed?: boolean;
    retryable?: boolean;
    status:
        | 'original'
        | 'pending'
        | 'failed'
        | 'ready'
        | 'disabled'
        | 'missing';
    origin: 'author' | 'approved' | 'ai' | null;
    text: string | null;
};

export function useContentTranslation(source: TextSource) {
    const { locale } = useLanguage();
    const { ai } = usePage().props;
    const { id, revision, language } = source;
    const ref = useRef<HTMLElement>(null);
    const [result, setResult] = useState<Result | null>(null);
    const [attempt, setAttempt] = useState(0);
    const intent = useRef<'generate' | 'retry' | null>(null);
    const [active, setActive] = useState(false);
    const [hidden, setHidden] = useState(
        () => typeof document !== 'undefined' && document.hidden,
    );

    useEffect(() => {
        const node = ref.current;
        if (!node) return;
        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setActive(true);
                    observer.disconnect();
                }
            },
            { rootMargin: '80px' },
        );
        observer.observe(node);
        const visibility = () => {
            setHidden(document.hidden);
            if (document.hidden) {
                intent.current = null;
                setAttempt(0);
                setResult(null);
            }
        };
        document.addEventListener('visibilitychange', visibility);
        return () => {
            observer.disconnect();
            document.removeEventListener('visibilitychange', visibility);
        };
    }, []);

    useEffect(() => {
        if (hidden || language === locale || !active) return;
        const controller = new AbortController();
        const { signal } = controller;
        let timer: number;
        const url = '/translations/' + encodeURIComponent(id);
        const fallback = (status: 'missing' | 'failed') => {
            if (!signal.aborted)
                setResult({
                    id,
                    revision,
                    language,
                    target: locale,
                    original: '',
                    status,
                    readFailed: true,
                    origin: null,
                    text: null,
                });
        };
        async function load(count = 0): Promise<void> {
            try {
                const action = intent.current;
                intent.current = null;
                const submit = count === 0 && (ai.fake || action !== null);
                const response = await fetch(
                    submit
                        ? url
                        : url + '?' + new URLSearchParams({ locale, revision }),
                    {
                        method: submit ? 'POST' : 'GET',
                        signal,
                        redirect: 'error',
                        cache: 'no-store',
                        headers: {
                            ...requestHeaders(),
                            'X-AI-Scope': ai.scope,
                        },
                        body: submit
                            ? JSON.stringify({
                                  locale,
                                  revision,
                                  ...(action === 'retry'
                                      ? { retry: true }
                                      : {}),
                              })
                            : undefined,
                    },
                );
                if ([401, 403, 404, 409, 419].includes(response.status))
                    return fallback('missing');
                if (!response.ok) return fallback('failed');
                const next: Result = await response.json();
                if (signal.aborted) return;
                if (
                    next.id !== id ||
                    next.revision !== revision ||
                    next.target !== locale
                )
                    return fallback('missing');
                if (
                    next.status === 'ready' &&
                    (typeof next.text !== 'string' ||
                        !next.text ||
                        !next.origin ||
                        (next.origin === 'ai' &&
                            next.provider !==
                                (ai.fake ? 'simulation' : 'openai')))
                )
                    return fallback('failed');
                setResult({
                    ...next,
                    cached: next.status === 'ready' && count === 0,
                });
                if (next.status === 'pending') {
                    if (count >= 15) return fallback('failed');
                    timer = window.setTimeout(
                        () => void load(count + 1),
                        Math.min(5000, 800 * 1.55 ** count),
                    );
                }
            } catch {
                fallback('failed');
            }
        }
        // Coalesce rapid language changes before requesting work for visible items.
        timer = window.setTimeout(() => void load(), 150);
        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [
        active,
        hidden,
        ai.fake,
        ai.scope,
        attempt,
        id,
        language,
        locale,
        revision,
    ]);

    return {
        ref,
        hidden,
        checking: !ai.fake && attempt === 0 && !result,
        result:
            result?.target === locale &&
            result.revision === revision &&
            result.id === id
                ? result
                : null,
        request: () => {
            intent.current = result?.readFailed
                ? null
                : result?.status === 'failed'
                  ? 'retry'
                  : 'generate';
            setResult(null);
            setAttempt((n) => n + 1);
        },
    };
}
