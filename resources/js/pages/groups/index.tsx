import { Link } from '@inertiajs/react';
import { ArrowRight, Users } from 'lucide-react';
import CreateGroup from '@/components/groups/create';
import { IncomingInvitations } from '@/components/groups/invitations';
import type { Incoming } from '@/components/groups/invitations';
import { EndMembership } from '@/components/groups/membership';
import { GroupErrors, GroupPages } from '@/components/groups/shared';
import type { Group, Options } from '@/components/groups/shared';
import { Section } from '@/components/profiles/fields';
import { Button } from '@/components/ui/button';
import { Empty, Frame, Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { show } from '@/routes/groups';
import { basic } from '@/routes/profile';
import type { LabelKey, Page } from '@/types/workspace';

type Props = {
    eligible: boolean;
    groups: Page<
        Group & {
            name: string;
            subject: LabelKey;
            grade: LabelKey;
            count: number | null;
        }
    >;
    incoming: Page<Incoming>;
    options: Options;
};

export default function StudyGroups({
    eligible,
    groups,
    incoming,
    options,
}: Props) {
    const { t, format } = useLanguage();
    return (
        <Frame
            title={t('sgTitle')}
            tools={
                eligible && (
                    <Button asChild>
                        <a href="#create-group">
                            <Users aria-hidden />
                            {t('sgCreate')}
                        </a>
                    </Button>
                )
            }
        >
            <GroupErrors />
            {!eligible && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-5">
                    <p className="flex-1 basis-80">{t('sgNeed')}</p>
                    <Button asChild>
                        <Link href={basic.url()}>{t('prComplete')}</Link>
                    </Button>
                </div>
            )}
            <div className="grid items-start gap-5 [overflow-wrap:anywhere] xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <div className="min-w-0 space-y-5">
                    <Section id="groups" title={t('sgMine')}>
                        {!groups.data.length && (
                            <Empty message={t('sgEmpty')} />
                        )}
                        {groups.data.map((group) => (
                            <article
                                key={group.id}
                                className="space-y-3 border-b pb-4 last:border-b-0"
                            >
                                <div className="flex flex-wrap items-center gap-3 text-sm">
                                    <Status
                                        value={
                                            group.active ? 'active' : 'archived'
                                        }
                                    />
                                    <span className="font-semibold">
                                        {t(
                                            group.leader
                                                ? 'leader'
                                                : 'participant',
                                        )}
                                    </span>
                                    {group.count !== null && (
                                        <span>
                                            {t('sgRoster')} ·{' '}
                                            {format.number(group.count)}
                                        </span>
                                    )}
                                </div>
                                <h3 className="text-lg font-semibold">
                                    {eligible ? (
                                        <Link
                                            className="inline-flex max-w-full items-center gap-2 text-link hover:underline"
                                            data-test="group-open"
                                            href={show.url(group.id)}
                                        >
                                            {group.name}
                                            <ArrowRight
                                                aria-hidden
                                                className="size-4 shrink-0"
                                            />
                                        </Link>
                                    ) : (
                                        group.name
                                    )}
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    {t(group.subject)} · {t(group.grade)}
                                </p>
                                {!eligible && group.active && (
                                    <EndMembership group={group} />
                                )}
                            </article>
                        ))}
                        <GroupPages
                            items={groups}
                            query="groupsPage"
                            label={t('sgMine')}
                        />
                    </Section>
                    {eligible && <CreateGroup options={options} />}
                </div>
                <IncomingInvitations items={incoming} />
            </div>
        </Frame>
    );
}
