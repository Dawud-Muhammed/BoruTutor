import owner from '@/routes/owner';
import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { LinkedNames } from '@/components/workspace/permission-list';
import {
    Filters,
    Frame,
    Pagination,
    Status,
    Table,
} from '@/components/workspace/presentation';
import RoleEditor from '@/components/workspace/role-editor';
import { useLanguage } from '@/hooks/use-language';
import type { Page, Permission, Role } from '@/types/workspace';

export default function Roles({
    roles,
    permissions,
    filters,
}: {
    roles: Page<Role>;
    permissions: Permission[];
    filters: { q: string };
}) {
    const { t } = useLanguage();
    const [editing, setEditing] = useState(false);
    return (
        <Frame
            title={t('roles')}
            hint={t('roleHint')}
            tools={
                <Button
                    aria-expanded={editing}
                    data-test="create-role"
                    onClick={() => setEditing(!editing)}
                >
                    <Plus />
                    {t('createRole')}
                </Button>
            }
        >
            {editing && (
                <RoleEditor
                    permissions={permissions}
                    close={() => setEditing(false)}
                />
            )}
            <Filters query={filters.q} />
            <Table
                caption={t('roles')}
                rows={roles.data}
                columns={[
                    {
                        title: t('roleName'),
                        cell: (role) => (
                            <div className="space-y-2">
                                <Link
                                    className="action-link inline-flex min-h-7 items-center"
                                    href={owner.role(role.id)}
                                >
                                    <bdi>{role.name}</bdi>
                                </Link>
                                <p className="text-muted-foreground">
                                    <bdi>{role.description}</bdi>
                                </p>
                            </div>
                        ),
                    },
                    {
                        title: t('status'),
                        cell: (role) => (
                            <Status
                                value={role.archived ? 'archived' : 'active'}
                            />
                        ),
                    },
                    {
                        title: t('permissions'),
                        cell: (role) =>
                            permissions
                                .filter((p) => role.abilities.includes(p.code))
                                .map((p) => t(p.name))
                                .join(', ') || t('none'),
                    },
                    {
                        title: t('assignedStaff'),
                        cell: (role) => (
                            <LinkedNames items={role.assigned} path="staff" />
                        ),
                    },
                ]}
            />
            <Pagination items={roles} />
        </Frame>
    );
}
