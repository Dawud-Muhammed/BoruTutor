import {
    InviteMember,
    OutgoingInvitations,
} from '@/components/groups/invitations';
import type { Outgoing } from '@/components/groups/invitations';
import {
    EndMembership,
    PrivateConcern,
    Roster,
    UnavailableMemberships,
} from '@/components/groups/membership';
import type { Member } from '@/components/groups/membership';
import {
    GroupDetails,
    GroupErrors,
    GroupPages,
    GroupTime,
} from '@/components/groups/shared';
import type { Details, Group } from '@/components/groups/shared';
import { Section } from '@/components/profiles/fields';
import { Frame, Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { index } from '@/routes/groups';
import type { LabelKey, Page } from '@/types/workspace';

type Props = {
    group: Group & {
        details: Details;
        leaderName: string | null;
        archivedAt: string | null;
    };
    roster: Page<Member>;
    unavailable: Page<number> | null;
    membership: number;
    history: Page<{ time: string; event: LabelKey }>;
    outgoing: Page<Outgoing> | null;
    reportedAt: string | null;
    submission: string;
};

export default function GroupWorkspace({
    group,
    roster,
    unavailable,
    membership,
    history,
    outgoing,
    reportedAt,
    submission,
}: Props) {
    const { t } = useLanguage();
    return (
        <Frame
            title={group.details.name}
            parent={{ name: t('sgTitle'), url: index.url() }}
            tools={<Status value={group.active ? 'active' : 'archived'} />}
        >
            <GroupErrors />
            <div className="grid items-start gap-5 [overflow-wrap:anywhere] xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <div className="min-w-0 space-y-5">
                    <Section id="overview" title={t('overview')}>
                        {group.leaderName ? (
                            <p>
                                {t('leader')} ·{' '}
                                <strong>{group.leaderName}</strong>
                            </p>
                        ) : (
                            <p>{t('sgPaused')}</p>
                        )}
                        <GroupDetails details={group.details} />
                        <p className="rounded-lg bg-secondary p-4 text-sm">
                            {t('sgAuthority')}
                        </p>
                        {group.active && <EndMembership group={group} />}
                    </Section>
                    <Roster group={group} items={roster} />
                    {group.active &&
                        group.leader &&
                        unavailable &&
                        unavailable.total > 0 && (
                            <UnavailableMemberships
                                group={group}
                                items={unavailable}
                            />
                        )}
                    <Section id="history" title={t('activity')}>
                        <ul className="space-y-3">
                            {group.archivedAt && (
                                <li>
                                    {t('sgArchived')} ·{' '}
                                    <GroupTime date={group.archivedAt} />
                                </li>
                            )}
                            {history.data.map(({ time, event }, index) => (
                                <li key={index}>
                                    {t(event)} · <GroupTime date={time} />
                                </li>
                            ))}
                        </ul>
                        <GroupPages
                            items={history}
                            query="historyPage"
                            label={t('activity')}
                        />
                    </Section>
                </div>
                <div className="min-w-0 space-y-5">
                    {group.active && group.leader && (
                        <InviteMember id={group.id} />
                    )}
                    {outgoing && <OutgoingInvitations items={outgoing} />}
                    {group.active && (
                        <PrivateConcern
                            key={membership + '-' + reportedAt}
                            membership={membership}
                            id={group.id}
                            reportedAt={reportedAt}
                            submission={submission}
                        />
                    )}
                </div>
            </div>
        </Frame>
    );
}
