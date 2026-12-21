import { useState } from 'react';
import ConfirmAction from '@/components/participation/confirm-action';
import { Section } from '@/components/profiles/fields';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/hooks/use-language';
import { concerns, members } from '@/routes/groups';
import type { Page } from '@/types/workspace';
import { GroupPages, GroupTime, useGroupField } from './shared';
import type { Group } from './shared';

export type Member = {
    id: number;
    name: string;
    leader: boolean;
    self: boolean;
};

export function EndMembership({ group }: { group: Group }) {
    const { t } = useLanguage();
    const operation = group.leader ? 'archive' : 'leave';
    return (
        <ConfirmAction
            test={'group-' + operation}
            title={t(group.leader ? 'sgArchive' : 'sgLeave')}
            hint={t(group.leader ? 'sgArchiveHint' : 'sgCloseHint')}
            url={members.url(group.id)}
            payload={{ operation, version: group.version }}
            confirmTest="group-confirm"
            danger
        />
    );
}

export function Roster({
    group,
    items,
}: {
    group: Group;
    items: Page<Member>;
}) {
    const { t, format } = useLanguage();
    const label = t('sgRoster');
    return (
        <Section id="roster" title={label + ' · ' + format.number(items.total)}>
            <ul className="divide-y" data-test="group-roster">
                {items.data.map((item) => (
                    <li
                        key={item.id}
                        className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0"
                    >
                        <div className="flex min-w-0 items-center gap-3">
                            <span
                                aria-hidden
                                className="grid size-10 shrink-0 place-items-center rounded-full bg-secondary font-semibold text-link"
                            >
                                {Array.from(item.name)[0]}
                            </span>
                            <div className="min-w-0">
                                <p className="font-semibold">
                                    {item.name}
                                    {item.self && ' · ' + t('sgYou')}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {t(item.leader ? 'leader' : 'participant')}
                                </p>
                            </div>
                        </div>
                        {group.active && group.leader && !item.leader && (
                            <ConfirmAction
                                title={t('sgRemove')}
                                hint={t('sgRemoveHint')}
                                danger
                                test="group-remove"
                                confirmTest="group-confirm"
                                url={members.url(group.id)}
                                payload={{
                                    operation: 'remove',
                                    membership_id: item.id,
                                    version: group.version,
                                }}
                            >
                                <strong>{item.name}</strong>
                            </ConfirmAction>
                        )}
                    </li>
                ))}
            </ul>
            <GroupPages items={items} query="rosterPage" label={label} />
        </Section>
    );
}

export function UnavailableMemberships({
    group,
    items,
}: {
    group: Group;
    items: Page<number>;
}) {
    const { t, format } = useLanguage();
    const title = t('sgRoster') + ' · ' + t('unavailable');
    return (
        <Section id="unavailable" title={title}>
            <ul className="divide-y">
                {items.data.map((id) => {
                    const label = t('participant') + ' · ' + format.number(id);
                    return (
                        <li
                            key={id}
                            className="flex flex-wrap items-center justify-between gap-3 py-3"
                        >
                            <span>{label}</span>
                            <ConfirmAction
                                title={t('sgRemove')}
                                hint={t('sgRemoveHint')}
                                danger
                                test="group-remove-unavailable"
                                confirmTest="group-confirm"
                                url={members.url(group.id)}
                                payload={{
                                    operation: 'remove',
                                    membership_id: id,
                                    version: group.version,
                                }}
                            >
                                <strong>
                                    {label} · {t('unavailable')}
                                </strong>
                            </ConfirmAction>
                        </li>
                    );
                })}
            </ul>
            <GroupPages items={items} query="unavailablePage" label={title} />
        </Section>
    );
}

export function PrivateConcern({
    id,
    membership,
    submission,
    reportedAt,
}: {
    id: number;
    membership: number;
    submission: string;
    reportedAt: string | null;
}) {
    const { t } = useLanguage();
    const [description, setDescription] = useState('');
    const [issue, setIssue] = useState('');
    const field = useGroupField();
    const issueField = field('issue');
    const text = field('description');
    return (
        <Section id="concerns" title={t('sgConcern')}>
            <p className="text-sm text-muted-foreground">
                {t('sgConcernHint')}
            </p>
            {reportedAt && (
                <p role="status" data-test="group-submitted">
                    {t('sgSubmitted')} · <GroupTime date={reportedAt} />
                </p>
            )}
            <div className="grid gap-2">
                <Label htmlFor={issueField.attrs.id}>{t('sgIssue')}</Label>
                <select
                    {...issueField.attrs}
                    data-test="group-category"
                    value={issue}
                    className="workspace-input"
                    onChange={(event) => setIssue(event.target.value)}
                >
                    <option value="">—</option>
                    <option value="safety">{t('sgSafety')}</option>
                    <option value="privacy">{t('sgPrivacy')}</option>
                    <option value="access">{t('accessibility')}</option>
                    <option value="other">{t('other')}</option>
                </select>
                {issueField.error}
            </div>
            <div className="grid gap-2">
                <Label htmlFor={text.attrs.id}>{t('description')}</Label>
                <textarea
                    {...text.attrs}
                    autoComplete="off"
                    maxLength={1200}
                    rows={5}
                    className="workspace-input resize-y py-3"
                    value={description}
                    onChange={(event) => setDescription(event.target.value)}
                />
                {text.error}
                <p className="text-sm text-muted-foreground">
                    {t('prPrivacy')}
                </p>
            </div>
            <ConfirmAction
                title={t('sgReport')}
                hint={t('sgConcernHint')}
                test="group-report"
                confirmTest="group-confirm"
                url={concerns.url(id)}
                payload={{
                    issue,
                    description,
                    submission,
                    membership_id: membership,
                }}
            />
        </Section>
    );
}
