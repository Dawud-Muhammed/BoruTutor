import { Link } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import ConfirmChange from '@/components/workspace/confirm-change';
import Grants from '@/components/workspace/grants';
import History from '@/components/workspace/history';
import {
    Empty,
    Frame,
    Pagination,
    queueName,
    SelectField,
    Table,
} from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { reassign, staff } from '@/routes/owner';
import type {
    Assignment,
    AuditEvent,
    Grant,
    Page,
    Ref,
} from '@/types/workspace';

function Reassign({ record, people }: { record: Assignment; people: Ref[] }) {
    const { t } = useLanguage();
    const [selected, setSelected] = useState(String(record.staff?.id ?? ''));
    const person = people.find((item) => String(item.id) === selected);
    const missing = selected !== '' && !person;
    const preview = (
        <>
            <strong>
                <bdi>{queueName(t, record.queue.name)}</bdi> · {record.name}
            </strong>
            <div>
                {t('before')} · <bdi>{record.staff?.name ?? t('none')}</bdi>
            </div>
            <div>
                {t('after')} · <bdi>{person?.name ?? t('none')}</bdi>
            </div>
        </>
    );
    return (
        <ConfirmChange
            title={t('reassign')}
            hint={person ? t('reassignHint') : t('releaseRecordHint')}
            url={reassign.url(record.id)}
            test="reassign"
            disabled={missing || String(record.staff?.id ?? '') === selected}
            inlineErrors={['staff_id']}
            payload={{
                version: record.version,
                staff_id: selected === '' ? null : Number(selected),
            }}
            preview={preview}
        >
            <SelectField
                label={t('assignedStaff') + ' · ' + record.name}
                name="staff_id"
                value={selected}
                onChange={(event) => setSelected(event.target.value)}
            >
                <option value="">{t('none')}</option>
                {missing && selected !== String(record.staff?.id) && (
                    <option value={selected} disabled>
                        {t('unavailable')}
                    </option>
                )}
                {record.staff &&
                    !people.some((p) => p.id === record.staff?.id) && (
                        <option value={record.staff.id} disabled>
                            {record.staff.name}
                        </option>
                    )}
                {people.map((person) => (
                    <option key={person.id} value={person.id}>
                        {person.name}
                    </option>
                ))}
            </SelectField>
        </ConfirmChange>
    );
}

type Props = {
    queues: Ref[];
    grants: Grant[];
    records: Page<Assignment>;
    people: Ref[];
    events: AuditEvent[];
};
export default function Queues({
    queues,
    grants,
    records,
    people,
    events,
}: Props) {
    const { t } = useLanguage();
    return (
        <Frame
            title={t('queues')}
            hint={t('queueHint')}
            tools={
                <Button asChild>
                    <Link href={staff()}>
                        <UserPlus />
                        {t('assign')}
                    </Link>
                </Button>
            }
        >
            {queues.length ? (
                <ul className="flex flex-wrap gap-3">
                    {queues.map((queue) => (
                        <li
                            key={queue.id}
                            className="rounded-md border bg-card px-4 py-2 text-sm font-semibold"
                        >
                            <bdi>{queueName(t, queue.name)}</bdi>
                        </li>
                    ))}
                </ul>
            ) : (
                <Empty />
            )}
            <section className="space-y-3">
                <h2 className="workspace-heading">{t('assignments')}</h2>
                <Grants grants={grants} directory />
            </section>
            <section className="space-y-3">
                <h2 className="workspace-heading">{t('reassign')}</h2>
                <p className="text-sm text-muted-foreground">
                    {t('reassignHint')}
                </p>
                <Table
                    rows={records.data}
                    caption={t('records')}
                    columns={[
                        {
                            title: t('record'),
                            cell: (record) => <strong>{record.name}</strong>,
                        },
                        {
                            title: t('queue'),
                            cell: (record) => (
                                <bdi>{queueName(t, record.queue.name)}</bdi>
                            ),
                        },
                        {
                            title: t('staff'),
                            cell: (record) => (
                                <bdi>{record.staff?.name ?? t('none')}</bdi>
                            ),
                        },
                        {
                            title: t('operation'),
                            cell: (record) => (
                                <Reassign
                                    key={record.version}
                                    record={record}
                                    people={people}
                                />
                            ),
                        },
                    ]}
                />
                <Pagination items={records} />
            </section>
            <History events={events} />
        </Frame>
    );
}
