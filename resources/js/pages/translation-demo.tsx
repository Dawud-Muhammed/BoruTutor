import { Head, usePage } from '@inertiajs/react';
import TranslatableContent from '@/components/shared/translatable-content';
import type { TextSource } from '@/hooks/use-content-translation';
import { useLanguage } from '@/hooks/use-language';

export default function TranslationDemo({ items }: { items: TextSource[] }) {
    const { t } = useLanguage();
    const { ai } = usePage().props;
    return (
        <div className="page-width my-10 space-y-6">
            <Head title={t('translationDemo')} />
            <h1 className="text-xl font-bold sm:text-3xl">
                {t('translationDemo')}
            </h1>
            <p>{t('translationHint')}</p>
            {ai.fake && (
                <p className="text-sm font-medium text-muted-foreground">
                    {t('aiMock')}
                </p>
            )}
            {items.length === 0 && (
                <p role="status">{t('contentUnavailable')}</p>
            )}
            <div
                className={
                    items.length > 1
                        ? 'grid gap-5 md:grid-cols-2'
                        : 'max-w-prose'
                }
            >
                {items.map((source) => (
                    <TranslatableContent key={source.id} source={source} />
                ))}
            </div>
        </div>
    );
}
