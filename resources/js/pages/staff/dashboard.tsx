import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, Folder } from 'lucide-react';
import Grants from '@/components/workspace/grants';
import {
    Empty,
    Frame,
    queueName,
    Status,
} from '@/components/workspace/presentation';
import Reviews from '@/components/workspace/reviews';
import type { ReviewList } from '@/components/workspace/reviews';
import { useLanguage } from '@/hooks/use-language';
import { reviews } from '@/routes/staff';

function queueUrl({ id, name }: ReviewList['queues'][number]) {
    if (name === 'queueProfileApproval')
        return '/staff/verifications?kind=basic';
    if (name === 'queueTutorCredentials')
        return '/staff/verifications?kind=tutor';
    return reviews({ query: { queue: id } });
}

export default function StaffDashboard({
    queues,
    grants,
    records,
    profilePending,
}: ReviewList & { profilePending: number | null }) {
    const { t, format } = useLanguage();
    const { auth, workspace } = usePage().props;
    return (
        <Frame
            title={auth.user?.name ?? t('staff')}
            pageTitle={t('overview')}
            hint={t('reviewHint')}
            tools={<Status value="active" />}
        >
            {workspace?.canVerify && (
                <Link
                    href="/staff/verifications"
                    className="flex min-h-12 flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-5 font-semibold text-link hover:underline"
                >
                    {t('prVerifications')}
                    {profilePending != null && (
                        <span className="rounded-md bg-secondary px-3 py-2 text-sm">
                            {t('prPending')} · {format.number(profilePending)}
                        </span>
                    )}
                </Link>
            )}
            {queues.length > 0 && (
                <section className="space-y-3">
                    <h2 className="workspace-heading">{t('queues')}</h2>
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {queues.map((item) => (
                            <li key={item.id}>
                                <Link
                                    href={queueUrl(item)}
                                    className="flex h-full items-center gap-3 rounded-xl border bg-card p-4 shadow-xs transition-colors hover:border-link"
                                >
                                    <Folder className="size-5 shrink-0 text-link" />
                                    <bdi className="flex-1 font-semibold">
                                        {queueName(t, item.name)}
                                    </bdi>
                                    <span className="rounded-md bg-secondary px-2 py-1 font-bold text-link">
                                        {format.number(item.count)}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {workspace?.canReview ? (
                <section className="space-y-3">
                    <h2 className="workspace-heading">
                        <Link
                            href={reviews()}
                            className="inline-flex items-center gap-2 hover:underline"
                        >
                            {t('reviews')}
                            <ArrowRight className="size-4 shrink-0 text-link" />
                        </Link>
                    </h2>
                    <Reviews records={records} />
                </section>
            ) : (
                <Empty message={t('emptyReviews')} />
            )}
            {!!grants.length && (
                <section className="space-y-3">
                    <h2 className="workspace-heading">{t('assignments')}</h2>
                    <Grants grants={grants} />
                </section>
            )}
        </Frame>
    );
}
