import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, FileText } from 'lucide-react';
import { useState } from 'react';
import { kinds, states } from '@/components/agreements/types';
import type { Listing } from '@/components/agreements/types';
import { useRead } from '@/components/agreements/transport';
import { Pagination } from '@/components/discovery/pagination';
import { Button } from '@/components/ui/button';
import { Empty, Frame, Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { listing, show } from '@/routes/agreements';

export default function Index() {
    const { t } = useLanguage();
    const [page, go] = useState(1);
    const id = usePage().props.auth.user?.id;
    return (
        <Frame title={t('agTitle')} hint={t('agBoundary')}>
            <Agreements key={id + '-' + page} page={page} go={go} />
        </Frame>
    );
}

function Agreements({ page, go }: { page: number; go: (n: number) => void }) {
    const { t, format } = useLanguage();
    const { result, reload } = useRead<Listing>(listing.url(), page);
    if (!result) return <p role="status">{t('loading')}</p>;
    if (result.fault)
        return (
            <div role="alert">
                {t(result.fault.error)}{' '}
                <Button onClick={reload}>{t('retry')}</Button>
            </div>
        );
    const { items, last } = result.data;
    if (!items.length) return <Empty message={t('rqEmpty')} />;
    return (
        <>
            <ul className="grid gap-3">
                {items.map((item) => (
                    <li key={item.publicId}>
                        <Link
                            data-test="agreement-link"
                            href={show.url(item.publicId)}
                            className="flex flex-wrap items-center gap-4 rounded-xl border bg-card p-4 shadow-xs hover:border-link"
                        >
                            <FileText className="text-link" aria-hidden />
                            <div className="min-w-0 flex-1 basis-56">
                                <h2 className="text-lg font-bold">
                                    <bdi>{item.title}</bdi>
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t(kinds[item.kind])} ·{' '}
                                    {t(
                                        item.side === 'tutor'
                                            ? 'tutor'
                                            : 'familyCustomer',
                                    )}
                                    {item.revision > 0 && (
                                        <>
                                            {' '}
                                            · {t('rqRevision')}{' '}
                                            {format.number(item.revision)}
                                        </>
                                    )}
                                </p>
                            </div>
                            <Status value={states[item.status]} />
                            {item.total !== null && (
                                <bdi className="font-semibold">
                                    {format.etb(item.total)}
                                </bdi>
                            )}
                            <span className="inline-flex items-center gap-1 font-semibold text-link">
                                {t('agOpen')}{' '}
                                <ArrowRight
                                    className="size-4 shrink-0"
                                    aria-hidden
                                />
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
            <Pagination page={page} last={last} go={go} label={t('agTitle')} />
        </>
    );
}
