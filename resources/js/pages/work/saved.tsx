import { Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import Bookmark from '@/components/discovery/bookmark';
import { Pagination } from '@/components/discovery/pagination';
import Card from '@/components/work/card';
import { Frame } from '@/components/workspace/presentation';
import { useResultFocus } from '@/hooks/use-result-focus';
import { useLanguage } from '@/hooks/use-language';
import { work } from '@/routes/site';
import { saved } from '@/routes/work';
import type { RequestCard } from '@/types/work';

type Props = {
    items: (RequestCard | { publicId: string })[];
    page: number;
    last: number;
};
export default function Saved({ items, page, last }: Props) {
    const { t, format } = useLanguage();
    useResultFocus();
    useEffect(() => {
        function update() {
            router.reload({ only: ['items', 'page', 'last'] });
        }
        window.addEventListener('work:saved', update);
        return () => window.removeEventListener('work:saved', update);
    }, []);
    return (
        <Frame
            title={t('jobsSaved')}
            tools={
                <Link className="action-link" href={work.url()}>
                    {t('jobsFind')}
                </Link>
            }
        >
            {!items.length && <p role="status">{t('workSavedEmpty')}</p>}
            <div className="find-grid work-grid">
                {items.map((item, i) =>
                    'title' in item ? (
                        <Card key={item.publicId} item={item} heading="h2" />
                    ) : (
                        <div
                            key={item.publicId}
                            data-test="work-unavailable"
                            className="flex items-center justify-between gap-2 rounded-xl border bg-card p-4"
                        >
                            <p>{t('workUnavailable')}</p>
                            <Bookmark
                                work
                                publicId={item.publicId}
                                name={format.number(i + 1)}
                                initial
                            />
                        </div>
                    ),
                )}
            </div>
            <Pagination
                page={page}
                last={last}
                label={t('jobsSaved')}
                go={(page) => router.get(saved.url(), { page })}
            />
        </Frame>
    );
}
