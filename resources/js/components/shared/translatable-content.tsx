import { usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Languages } from 'lucide-react';
import { useContentTranslation } from '@/hooks/use-content-translation';
import type { TextSource } from '@/hooks/use-content-translation';
import { useLanguage } from '@/hooks/use-language';
import { Button } from '@/components/ui/button';

const labels = {
    openai: 'translationLive',
    simulation: 'translationSimulated',
    approved: 'humanTranslation',
    author: 'authorTranslation',
    original: 'originalText',
    pending: 'translationPending',
    failed: 'translationFailed',
    disabled: 'translationDisabled',
    missing: 'contentUnavailable',
} as const;

export default function TranslatableContent({
    source,
}: {
    source: TextSource;
}) {
    const { locale } = useLanguage();
    const { ai } = usePage().props;
    return (
        <Passage
            key={[
                ai.scope,
                ai.mode,
                ai.translation,
                source.id,
                source.revision,
                locale,
            ].join('.')}
            source={source}
        />
    );
}

function Passage({ source }: { source: TextSource }) {
    const { t, locale } = useLanguage();
    const { ref, result, request, hidden, checking } =
        useContentTranslation(source);
    const notice = useRef<HTMLParagraphElement>(null);
    const [original, setOriginal] = useState(false);
    const status =
        result?.status ??
        (source.language === locale || checking ? 'original' : 'pending');
    const translated = status === 'ready' && !original;
    const origin = result?.origin === 'ai' ? result.provider : result?.origin;
    const label =
        status === 'ready'
            ? original
                ? 'original'
                : (origin ?? 'missing')
            : status;
    return (
        <article
            ref={ref}
            data-status={status}
            data-provider={result?.provider}
            data-cached={result?.cached}
            className="grid min-w-0 content-start gap-3 rounded-2xl border bg-card p-4 sm:p-6"
        >
            <p
                ref={notice}
                role="status"
                tabIndex={-1}
                aria-atomic="true"
                className="flex items-start gap-2 text-sm font-semibold text-link"
            >
                <Languages className="size-5 shrink-0" aria-hidden />
                <span>
                    {t(labels[label])}
                    {translated && result?.cached && (
                        <span className="block font-normal text-muted-foreground">
                            {t('translationCached')}
                        </span>
                    )}
                </span>
            </p>
            {!hidden && status !== 'missing' && (
                <p
                    className="[overflow-wrap:anywhere] whitespace-pre-wrap"
                    lang={translated ? locale : (source.language ?? 'und')}
                    dir="auto"
                >
                    {translated ? result?.text : source.original}
                </p>
            )}
            {status === 'ready' && (
                <Button
                    variant="outline"
                    className="justify-self-start"
                    type="button"
                    onClick={() => setOriginal((value) => !value)}
                >
                    {t(translated ? 'showOriginal' : 'showTranslation')}
                </Button>
            )}
            {((status === 'original' && result?.canGenerate) ||
                (status === 'failed' && result?.retryable !== false)) && (
                <Button
                    variant="outline"
                    className="justify-self-start"
                    type="button"
                    onClick={() => {
                        notice.current?.focus();
                        request();
                    }}
                >
                    {t(status === 'failed' ? 'retry' : 'translationGenerate')}
                </Button>
            )}
        </article>
    );
}
