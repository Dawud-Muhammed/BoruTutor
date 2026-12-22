import owner from '@/routes/owner';
import { Link } from '@inertiajs/react';
import ConfirmChange from '@/components/workspace/confirm-change';
import { queueName, Table } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { Grant, Staff } from '@/types/workspace';

export default function Grants({
    grants,
    person,
    directory = false,
}: {
    grants: Grant[];
    person?: Staff;
    directory?: boolean;
}) {
    const { t } = useLanguage();
    const scope = (grant: Grant) => (
        <>
            {t(grant.queue ? 'queue' : 'record')} ·{' '}
            <bdi>
                {grant.queue
                    ? queueName(t, grant.queue.name)
                    : grant.record.name}
            </bdi>
        </>
    );
    const revoke = (grant: Grant, staff: Staff) => (
        <ConfirmChange
            key={staff.version}
            title={t('revokeAccess')}
            hint={t('revokeHintScope')}
            danger
            test="revoke-assignment"
            url={owner.revoke.url(staff.id)}
            payload={{ version: staff.version, grant_id: grant.id }}
            preview={
                <>
                    <strong>
                        <bdi>{staff.name}</bdi>
                    </strong>
                    <div>
                        {t('role')} · <bdi>{grant.role.name}</bdi>
                    </div>
                    <div>{scope(grant)}</div>
                    <div>
                        {t('permissions')} ·{' '}
                        {grant.abilities.map((key) => t(key)).join(', ') ||
                            t('none')}
                    </div>
                </>
            }
        />
    );
    return (
        <Table
            caption={t('assignments')}
            rows={grants}
            columns={[
                ...(directory
                    ? [
                          {
                              title: t('staff'),
                              cell: (grant: Grant) => (
                                  <Link
                                      className="action-link inline-flex min-h-11 items-center"
                                      href={owner.person(grant.staff.id)}
                                  >
                                      <bdi>{grant.staff.name}</bdi>
                                  </Link>
                              ),
                          },
                      ]
                    : []),
                {
                    title: t('role'),
                    cell: (grant) =>
                        person || directory ? (
                            <Link
                                className="action-link inline-flex min-h-11 items-center"
                                href={owner.role(grant.role.id)}
                            >
                                <bdi>{grant.role.name}</bdi>
                            </Link>
                        ) : (
                            <strong>
                                <bdi>{grant.role.name}</bdi>
                            </strong>
                        ),
                },
                { title: t('scope'), cell: scope },
                {
                    title: t(
                        !person && !directory ? 'effective' : 'permissions',
                    ),
                    cell: (grant) =>
                        grant.abilities.map((key) => t(key)).join(', ') ||
                        t('none'),
                },
                ...(person
                    ? [
                          {
                              title: t('effective'),
                              cell: (grant: Grant) =>
                                  grant.effective
                                      .map((key) => t(key))
                                      .join(', ') || t('none'),
                          },
                          {
                              title: t('operation'),
                              cell: (grant: Grant) => revoke(grant, person),
                          },
                      ]
                    : []),
            ]}
        />
    );
}
