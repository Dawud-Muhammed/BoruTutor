import { Link } from '@inertiajs/react';
import { ArrowUpRight, Eye, HeartHandshake, Users } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import { index as family } from '@/routes/family';
import { index as groups } from '@/routes/groups';
import { index as observation } from '@/routes/observation';

export type ParticipationSummary = {
    learners: number;
    requests: number;
    groups: number;
    invitations: number;
    eligible: boolean;
    decisions: number;
};

export default function ParticipationOverview({
    summary: s,
}: {
    summary: ParticipationSummary;
}) {
    const { t } = useLanguage();
    const cards = [
        {
            icon: HeartHandshake,
            title: t('participantFamily'),
            url: family.url(),
            hint: s.learners
                ? t('participantLearners', { count: s.learners })
                : t('participantStart'),
            pending: s.requests
                ? t('participantRequests', { count: s.requests })
                : null,
        },
        {
            icon: Users,
            title: t('participantGroups'),
            url: groups.url(),
            hint: !s.eligible
                ? t('participantProfile')
                : s.groups
                  ? t('participantActive', { count: s.groups })
                  : t('participantJoin'),
            pending: s.invitations
                ? t('participantInvites', { count: s.invitations })
                : null,
        },
        {
            icon: Eye,
            title: t('participantObservation'),
            url: observation.url(),
            hint: t('participantChoose'),
            pending: s.decisions
                ? t('participantRequests', { count: s.decisions })
                : null,
        },
    ];
    return (
        <div
            className="workspace-surface grid divide-y xl:grid-cols-3 xl:divide-x xl:divide-y-0"
            data-test="participation-overview"
        >
            {cards.map(({ icon: Icon, title, url, hint, pending }) => (
                <div
                    key={url}
                    className="min-w-0 space-y-1 p-[var(--surface-gap)]"
                >
                    <Link
                        href={url}
                        className="action-link flex min-h-11 items-center gap-2 font-semibold"
                    >
                        <Icon aria-hidden className="size-5 shrink-0" />
                        {title}
                        <ArrowUpRight
                            aria-hidden
                            className="ms-auto size-4 shrink-0"
                        />
                    </Link>
                    <p className="text-sm text-muted-foreground">{hint}</p>
                    {pending && (
                        <p className="text-sm font-semibold text-destructive-foreground">
                            {pending}
                        </p>
                    )}
                    {url === groups.url() && !s.eligible && (
                        <Link
                            href="/profile"
                            className="action-link inline-block py-2"
                        >
                            {t('prBasic')}
                        </Link>
                    )}
                </div>
            ))}
        </div>
    );
}
