import owner from '@/routes/owner';
import { useFormContext } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { FormField } from '@/components/shared/form-field';
import { Label } from '@/components/ui/label';
import ConfirmChange from '@/components/workspace/confirm-change';
import PermissionList from '@/components/workspace/permission-list';
import { useLanguage } from '@/hooks/use-language';
import type { Permission, Role } from '@/types/workspace';

function Description({
    value,
    update,
}: {
    value: string;
    update: (description: string) => void;
}) {
    const { t } = useLanguage();
    const error = useFormContext()?.errors.description;
    return (
        <div className="grid gap-2">
            <Label htmlFor="description">{t('description')}</Label>
            <textarea
                id="description"
                name="description"
                className="workspace-input"
                rows={3}
                required
                maxLength={500}
                value={value}
                onChange={(event) => update(event.target.value)}
                aria-invalid={!!error}
                aria-describedby={error ? 'description-error' : undefined}
            />
            <InputError
                field="description"
                id="description-error"
                message={error}
            />
        </div>
    );
}

export function AssignedNames({ role }: { role: Role }) {
    const { t } = useLanguage();
    return (
        <div>
            <strong>{t('assignedStaff')}</strong> ·{' '}
            <bdi>
                {role.assigned.map((person) => person.name).join(', ') ||
                    t('none')}
            </bdi>
        </div>
    );
}

export default function RoleEditor({
    role,
    permissions,
    close,
}: {
    role?: Role;
    permissions: Permission[];
    close?: () => void;
}) {
    const { t } = useLanguage();
    const [name, setName] = useState(role?.name ?? '');
    const [description, setDescription] = useState(role?.description ?? '');
    const [abilities, setAbilities] = useState(role?.abilities ?? []);
    const added = permissions.filter(
        (p) => abilities.includes(p.code) && !role?.abilities.includes(p.code),
    );
    const removed = permissions.filter(
        (p) => !abilities.includes(p.code) && role?.abilities.includes(p.code),
    );
    const title = role ? t('save') : t('createRole');
    const preview = (
        <>
            <div className="font-semibold">
                <bdi>{name}</bdi>
            </div>
            <p>
                <bdi>{description}</bdi>
            </p>
            {role && <AssignedNames role={role} />}
            <div>
                <strong>{t('addedAccess')}</strong> ·{' '}
                {added.map((item) => t(item.name)).join(', ') || t('none')}
            </div>
            <div
                className={
                    removed.length ? 'text-destructive-foreground' : undefined
                }
            >
                <strong>{t('removedAccess')}</strong> ·{' '}
                {removed.map((item) => t(item.name)).join(', ') || t('none')}
            </div>
        </>
    );
    return (
        <section className="section">
            <h2 className="workspace-heading">{role ? t('role') : title}</h2>
            <ConfirmChange
                title={title}
                url={role ? owner.update.url(role.id) : owner.create.url()}
                hint={role ? t('impact') : t('roleHint')}
                test="review-changes"
                inlineErrors={['name', 'description', 'abilities']}
                preview={preview}
                payload={
                    role ? { abilities, version: role.version } : { abilities }
                }
                cancel={close}
                onSaved={role ? undefined : close}
            >
                <FormField
                    label={t('roleName')}
                    name="name"
                    maxLength={80}
                    autoComplete="off"
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                />
                <Description value={description} update={setDescription} />
                <PermissionList
                    permissions={permissions}
                    selection={{ values: abilities, change: setAbilities }}
                />
            </ConfirmChange>
        </section>
    );
}
