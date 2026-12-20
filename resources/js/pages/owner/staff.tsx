import owner from '@/routes/owner';
import { Link, usePage } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import AssignmentForm from '@/components/workspace/assignment-form';
import type { Options } from '@/components/workspace/assignment-form';
import {
    Filters,
    Frame,
    Pagination,
    SelectField,
    Status,
    Table,
} from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { staffStatuses } from '@/types/workspace';
import type { Page, Staff } from '@/types/workspace';

type Props = Options & {
    staff: Page<Staff>;
    filters: { q: string; status: string };
};
export default function StaffList({ staff, filters, ...options }: Props) {
    const { t } = useLanguage();
    const { url } = usePage();
    const [invite, setInvite] = useState(
        () => new URLSearchParams(url.split('?')[1]).get('invite') === '1',
    );
    return (
        <Frame
            title={t('staffAccounts')}
            hint={t('inviteHint')}
            tools={
                <Button
                    onClick={() => setInvite(!invite)}
                    aria-expanded={invite}
                    data-test="invite-staff"
                >
                    <UserPlus />
                    {t('inviteStaff')}
                </Button>
            }
        >
            {invite && (
                <AssignmentForm {...options} close={() => setInvite(false)} />
            )}
            <Filters query={filters.q}>
                <SelectField
                    label={t('status')}
                    name="status"
                    defaultValue={filters.status}
                >
                    <option value="">{t('all')}</option>
                    {staffStatuses.map((status) => (
                        <option key={status} value={status}>
                            {t(status)}
                        </option>
                    ))}
                </SelectField>
            </Filters>
            <Table
                rows={staff.data}
                caption={t('staffAccounts')}
                columns={[
                    {
                        title: t('name'),
                        cell: (person) => (
                            <Link
                                href={owner.person(person.id)}
                                className="action-link inline-flex min-h-7 items-center"
                            >
                                <bdi>{person.name}</bdi>
                            </Link>
                        ),
                    },
                    {
                        title: t('mobile'),
                        cell: (person) => <bdi>{person.mobile}</bdi>,
                    },
                    {
                        title: t('status'),
                        cell: (person) => <Status value={person.status} />,
                    },
                ]}
            />
            <Pagination items={staff} />
        </Frame>
    );
}
