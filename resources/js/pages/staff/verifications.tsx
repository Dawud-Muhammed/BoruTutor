import { Link } from '@inertiajs/react';
import { Timestamp } from '@/components/shared/timestamp';
import {
    kinds,
    statuses,
    VerificationStatus,
} from '@/components/profiles/history';
import {
    Filters,
    Frame,
    Pagination,
    SelectField,
    Table,
} from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { Submission } from '@/types/profiles';

type Props = {
    records: {
        data: Submission[];
        current_page: number;
        last_page: number;
        total: number;
    };
    pending: number;
    filters: { status: string; kind: string; q: string };
};

export default function Verifications({ records, pending, filters }: Props) {
    const { t, format } = useLanguage();
    return (
        <Frame
            title={t('prVerifications')}
            hint={t('reviewHint')}
            tools={
                <strong
                    role="status"
                    className="rounded-lg bg-secondary px-4 py-3 text-link"
                >
                    {t('prPending')} · {format.number(pending)}
                </strong>
            }
        >
            <Filters query={filters.q ?? ''}>
                <div className="grid min-w-0 gap-3 sm:grid-cols-2">
                    <SelectField
                        name="kind"
                        label={t('queue')}
                        defaultValue={filters.kind ?? ''}
                    >
                        <option value="">{t('all')}</option>
                        {Object.entries(kinds).map(([key, label]) => (
                            <option key={key} value={key}>
                                {t(label)}
                            </option>
                        ))}
                    </SelectField>
                    <SelectField
                        name="status"
                        label={t('status')}
                        defaultValue={filters.status ?? ''}
                    >
                        <option value="">{t('all')}</option>
                        {Object.entries(statuses).map(
                            ([key, label]) =>
                                key !== 'draft' && (
                                    <option key={key} value={key}>
                                        {t(label)}
                                    </option>
                                ),
                        )}
                    </SelectField>
                </div>
            </Filters>
            <Table
                caption={t('prVerifications')}
                rows={records.data}
                empty={t('emptyReviews')}
                columns={[
                    {
                        title: t('member'),
                        cell: (item) => (
                            <Link
                                href={'/staff/verifications/' + item.id}
                                className="action-link inline-block py-2"
                                data-test="open-verification"
                            >
                                <bdi>{item.display_name}</bdi>
                                <span className="sr-only">
                                    {' '}
                                    · {t('prOpen')}{' '}
                                    {format.number(item.revision)}
                                </span>
                            </Link>
                        ),
                    },
                    { title: t('queue'), cell: (item) => t(kinds[item.kind]) },
                    {
                        title: t('revision'),
                        cell: (item) => format.number(item.revision),
                    },
                    {
                        title: t('prSubmitted'),
                        cell: (item) => <Timestamp value={item.submitted_at} />,
                    },
                    {
                        title: t('status'),
                        cell: (item) => (
                            <VerificationStatus status={item.status} />
                        ),
                    },
                ]}
            />
            <Pagination
                items={{
                    data: records.data,
                    page: records.current_page,
                    last: records.last_page,
                    total: records.total,
                }}
            />
        </Frame>
    );
}
