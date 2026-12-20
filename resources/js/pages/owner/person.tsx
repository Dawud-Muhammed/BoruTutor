import owner from '@/routes/owner';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import AssignmentForm from '@/components/workspace/assignment-form';
import type { Options } from '@/components/workspace/assignment-form';
import ConfirmChange from '@/components/workspace/confirm-change';
import Grants from '@/components/workspace/grants';
import History from '@/components/workspace/history';
import { Timestamp } from '@/components/shared/timestamp';
import { Frame, Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { AuditEvent, Grant, Staff } from '@/types/workspace';

const operations = {
    active: ['suspend'],
    enrolling: ['suspend'],
    pending: ['resend', 'cancel'],
    suspended: ['reactivate'],
    cancelled: [],
} as const;
const labels = {
    suspend: ['suspend', 'suspendHint'],
    reactivate: ['reactivate', 'reactivateHint'],
    resend: ['resendInvite', 'resendHint'],
    cancel: ['cancelInvite', 'cancelInviteHint'],
} as const;
type Props = Options & { person: Staff; grants: Grant[]; events: AuditEvent[] };

export default function Person({ person, grants, events, ...options }: Props) {
    const { t } = useLanguage();
    const [editing, setEditing] = useState(false);
    const path = owner.staff.url();
    const canAssign =
        person.status !== 'suspended' && person.status !== 'cancelled';
    return (
        <Frame
            title={person.name}
            parent={{ url: path, name: t('staffAccounts') }}
            tools={<Status value={person.status} />}
        >
            <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-card p-5">
                <div className="min-w-0 space-y-1">
                    <div>
                        {t('mobile')} · <bdi>{person.mobile}</bdi>
                    </div>
                    {person.expires && (
                        <div className="text-sm text-muted-foreground">
                            {t('expires')} ·{' '}
                            <Timestamp value={person.expires} />
                        </div>
                    )}
                </div>
                <div className="flex min-w-0 flex-wrap gap-3">
                    {operations[person.status].map((operation) => (
                        <ConfirmChange
                            key={operation + ':' + person.version}
                            test={operation}
                            url={owner.status.url(person.id)}
                            title={t(labels[operation][0])}
                            hint={t(labels[operation][1])}
                            danger={
                                operation === 'suspend' ||
                                operation === 'cancel'
                            }
                            payload={{ operation, version: person.version }}
                            preview={
                                <>
                                    <strong>
                                        <bdi>{person.name}</bdi> ·{' '}
                                        <bdi>{person.mobile}</bdi>
                                    </strong>
                                    <div>
                                        {t('roles')} ·{' '}
                                        <bdi>
                                            {[
                                                ...new Set(
                                                    grants.map(
                                                        (g) => g.role.name,
                                                    ),
                                                ),
                                            ].join(', ') || t('none')}
                                        </bdi>
                                    </div>
                                </>
                            }
                        />
                    ))}
                </div>
            </div>
            <section className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="workspace-heading">{t('assignments')}</h2>
                    {canAssign && (
                        <Button
                            data-test="assign-role"
                            aria-expanded={editing}
                            onClick={() => setEditing(!editing)}
                        >
                            <Plus />
                            {t('assign')}
                        </Button>
                    )}
                </div>
                {canAssign && editing && (
                    <AssignmentForm
                        key={person.id + ':' + person.version}
                        person={person}
                        {...options}
                        close={() => setEditing(false)}
                    />
                )}
                <Grants grants={grants} person={person} />
            </section>
            <History events={events} />
        </Frame>
    );
}
