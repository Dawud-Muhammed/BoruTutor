import owner from '@/routes/owner';
import { router } from '@inertiajs/react';
import ConfirmChange from '@/components/workspace/confirm-change';
import { LinkedNames } from '@/components/workspace/permission-list';
import { Frame, Status } from '@/components/workspace/presentation';
import RoleEditor, { AssignedNames } from '@/components/workspace/role-editor';
import { useLanguage } from '@/hooks/use-language';
import type { Permission, Role } from '@/types/workspace';

export default function RoleDetail({
    role,
    permissions,
}: {
    role: Role;
    permissions: Permission[];
}) {
    const { t } = useLanguage();
    const path = owner.roles.url();
    return (
        <Frame
            title={role.name}
            hint={t('roleHint')}
            parent={{ url: path, name: t('roles') }}
            tools={<Status value={role.archived ? 'archived' : 'active'} />}
        >
            <section className="section">
                <h2 className="workspace-heading">{t('assignedStaff')}</h2>
                <LinkedNames items={role.assigned} path="staff" />
                <ConfirmChange
                    key={role.version}
                    title={role.archived ? t('restore') : t('archive')}
                    hint={role.archived ? t('restoreHint') : t('archiveHint')}
                    test={role.archived ? 'restore' : 'archive'}
                    danger={!role.archived}
                    url={owner.archive.url(role.id)}
                    payload={{ version: role.version, archive: !role.archived }}
                    preview={
                        <>
                            <strong>
                                <bdi>{role.name}</bdi>
                            </strong>
                            <AssignedNames role={role} />
                        </>
                    }
                />
            </section>
            {role.archived ? (
                <section className="section">
                    <h2 className="workspace-heading">{t('permissions')}</h2>
                    <p>
                        <bdi>{role.description}</bdi>
                    </p>
                    <p>
                        {permissions
                            .filter((p) => role.abilities.includes(p.code))
                            .map((p) => t(p.name))
                            .join(', ') || t('none')}
                    </p>
                </section>
            ) : (
                <RoleEditor
                    key={role.id + ':' + role.version}
                    role={role}
                    permissions={permissions}
                    close={() => router.get(path)}
                />
            )}
        </Frame>
    );
}
