import owner from '@/routes/owner';
import { Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    FolderCheck,
    Calculator,
    FilePenLine,
    FileSignature,
    ShieldCheck,
    UserPlus,
    Users,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import History from '@/components/workspace/history';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { AuditEvent } from '@/types/workspace';

type Counts = Record<
    'staff' | 'active' | 'suspended' | 'pending' | 'roles' | 'grants',
    number
>;
export default function OwnerDashboard({
    counts,
    events,
}: {
    counts: Counts;
    events: AuditEvent[];
}) {
    const { t, format } = useLanguage();
    const metrics = [
        {
            title: t('staffAccounts'),
            value: counts.staff,
            url: owner.staff.url(),
            icon: Users,
        },
        {
            title: t('roles'),
            value: counts.roles,
            url: owner.roles.url(),
            icon: ShieldCheck,
        },
        {
            title: t('assignments'),
            value: counts.grants,
            url: owner.queues.url(),
            icon: FolderCheck,
        },
    ];
    return (
        <Frame
            title={t('overview')}
            hint={t('ownerHint')}
            tools={
                <Button asChild>
                    <Link href={owner.staff({ query: { invite: 1 } })}>
                        <UserPlus />
                        {t('inviteStaff')}
                    </Link>
                </Button>
            }
        >
            <div className="workspace-surface">
                <div className="grid grid-cols-1 divide-y sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                    {metrics.map(({ title, value, url, icon: Icon }) => (
                        <Link
                            key={url}
                            className="motion-select group p-5 first:rounded-tl-xl hover:bg-secondary focus-visible:bg-secondary max-sm:first:rounded-tr-xl sm:p-6 sm:last:rounded-tr-xl"
                            href={url}
                        >
                            <div className="mb-4 flex items-center justify-between gap-2">
                                <span className="rounded-lg bg-secondary p-2 text-link">
                                    <Icon className="size-5" />
                                </span>
                                <ArrowUpRight className="size-5 shrink-0 text-muted-foreground group-hover:text-link" />
                            </div>
                            <div className="text-3xl font-bold tabular-nums">
                                {format.number(value)}
                            </div>
                            <div className="mt-1 text-sm font-medium text-muted-foreground">
                                {title}
                            </div>
                        </Link>
                    ))}
                </div>
                <div className="flex flex-wrap gap-x-6 gap-y-2 border-t px-5 py-3 sm:px-6">
                    {(['active', 'pending', 'suspended'] as const).map(
                        (status) => (
                            <Link
                                key={status}
                                className="inline-flex min-h-11 items-center gap-2 text-sm font-medium hover:underline"
                                href={owner.staff({ query: { status } })}
                            >
                                {t(status)}{' '}
                                <strong className="rounded-md bg-secondary px-2 py-1 text-link">
                                    {format.number(counts[status])}
                                </strong>
                            </Link>
                        ),
                    )}
                </div>
            </div>
            <ul className="workspace-surface flex flex-wrap gap-x-5 gap-y-1 px-[var(--surface-gap)] py-2">
                {(
                    [
                        ['publicContent', '/owner/content', FilePenLine],
                        ['commission', '/owner/commission', Calculator],
                        ['comConditions', '/owner/conditions', FileSignature],
                    ] as const
                ).map(([key, url, Icon]) => (
                    <li key={key}>
                        <Link
                            className="action-link inline-flex min-h-11 items-center gap-2"
                            href={url}
                        >
                            <Icon aria-hidden className="size-5 shrink-0" />
                            {t(key)}
                        </Link>
                    </li>
                ))}
            </ul>
            <History events={events} />
        </Frame>
    );
}
