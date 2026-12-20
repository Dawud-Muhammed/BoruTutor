import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Languages } from 'lucide-react';
import { useContentTranslation } from '@/hooks/use-content-translation';
import type { TextSource } from '@/hooks/use-content-translation';
import { useLanguage } from '@/hooks/use-language';
import { Button } from '@/components/ui/button';

export default function TranslatableContent({
    source,
}: {
    source: TextSource;
}) {
    const { locale } = useLanguage();
    const { ai } = usePage().props;
    return (
        <Passage
            key={[ai.scope, source.id, source.revision, locale].join('.')}
            source={source}
        />
    );
}

function Passage({ source }: { source: TextSource }) {
    const { t, locale } = useLanguage();
    const { ref, result, retry, hidden } = useContentTranslation(source);
    const [original, setOriginal] = useState(false);
    const status =
        result?.status ?? (source.language === locale ? 'original' : 'pending');
    const translated = status === 'ready' && !original;
    const copy = translated
        ? result?.origin === 'ai'
            ? 'machineTranslation'
            : result?.origin === 'author'
              ? 'authorTranslation'
              : 'humanTranslation'
        : status === 'pending'
          ? 'translationPending'
          : status === 'failed'
            ? 'translationFailed'
            : status === 'disabled'
              ? 'translationDisabled'
              : status === 'missing'
                ? 'contentUnavailable'
                : 'originalText';
    return (
        <article
            ref={ref}
            data-status={status}
            className="grid min-w-0 content-start gap-3 rounded-2xl border bg-card p-4 sm:p-6"
        >
            <p
                role="status"
                className="flex items-start gap-2 text-sm font-semibold text-link"
            >
                <Languages className="size-5 shrink-0" aria-hidden />
                {t(copy)}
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
            {status === 'failed' && result?.retryable !== false && (
                <Button
                    variant="outline"
                    className="justify-self-start"
                    type="button"
                    onClick={retry}
                >
                    {t('retry')}
                </Button>
            )}
        </article>
    );
}
