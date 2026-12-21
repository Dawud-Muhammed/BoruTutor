import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { Timestamp } from '@/components/shared/timestamp';
import {
    Pagination,
    queueName,
    Table,
} from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { record } from '@/routes/staff';
import type { Grant, Page, Ref, Review } from '@/types/workspace';

export type ReviewList = {
    grants: Grant[];
    records: Page<Review>;
    queues: (Ref & { count: number })[];
};

export default function Reviews({ records }: { records: Page<Review> }) {
    const { t } = useLanguage();
    return (
        <>
            <Table
                caption={t('records')}
                rows={records.data}
                columns={[
                    {
                        title: t('record'),
                        cell: (item) => (
                            <Link
                                href={record(item.id)}
                                className="action-link inline-flex min-h-7 items-center gap-2"
                            >
                                <bdi>{item.name}</bdi>
                                <ArrowRight className="size-4 shrink-0" />
                            </Link>
                        ),
                    },
                    {
                        title: t('queue'),
                        cell: (item) => (
                            <bdi>{queueName(t, item.queue.name)}</bdi>
                        ),
                    },
                    {
                        title: t('eventReviewChecked'),
                        cell: (item) =>
                            item.checked ? (
                                <Timestamp value={item.checked} />
                            ) : (
                                t('none')
                            ),
                    },
                ]}
            />
            <Pagination items={records} />
        </>
    );
}
