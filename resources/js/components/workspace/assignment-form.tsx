import owner from '@/routes/owner';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormField } from '@/components/shared/form-field';
import { Button } from '@/components/ui/button';
import ConfirmChange from '@/components/workspace/confirm-change';
import { queueName, SelectField } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { Permission, Ref, Role, Staff } from '@/types/workspace';

export type Options = {
    roles: Role[];
    permissions: Permission[];
    queues: Ref[];
    records: Ref[];
};
type Props = Options & { person?: Staff; close: () => void };

export default function AssignmentForm({
    person,
    roles,
    permissions,
    queues,
    records,
    close,
}: Props) {
    const { t } = useLanguage();
    const { errors } = usePage().props;
    const [name, setName] = useState(person?.name ?? '');
    const [mobile, setMobile] = useState(person?.mobile ?? '');
    const [selected, setSelected] = useState<Role>();
    const [scope, setScope] = useState<'queue' | 'record'>(
        queues.length ? 'queue' : 'record',
    );
    const [destination, setDestination] = useState('');
    const choices =
        scope === 'queue'
            ? queues.map(({ id, name }) => ({ id, name: queueName(t, name) }))
            : records;
    const options = roles.filter(
        (item) => !item.archived && item.abilities.length > 0,
    );
    const role = options.find(
        (item) => item.id === selected?.id && item.version === selected.version,
    );
    const stale =
        !!selected &&
        (!role ||
            (destination !== '' &&
                !choices.some((item) => String(item.id) === destination)));
    const canAssign =
        options.length > 0 && (queues.length > 0 || records.length > 0);
    const title = t(person ? 'assign' : 'inviteStaff');
    const hint = t(person ? 'queueHint' : 'inviteHint');
    const abilities = permissions
        .filter((p) => role?.abilities.includes(p.code))
        .map((p) => t(p.name))
        .join(', ');
    const preview = (
        <>
            <div className="font-semibold">
                <bdi>{name}</bdi> · <bdi>{mobile}</bdi>
            </div>
            <div>
                {t('role')} · <bdi>{role?.name ?? t('none')}</bdi>
            </div>
            {role && (
                <>
                    <div>
                        {t(scope)} ·{' '}
                        <bdi>
                            {
                                choices.find(
                                    (item) => String(item.id) === destination,
                                )?.name
                            }
                        </bdi>
                    </div>
                    <div>
                        {t('permissions')} · {abilities}
                    </div>
                </>
            )}
        </>
    );
    return (
        <section className="section">
            <h2 className="workspace-heading">{title}</h2>
            <p className="text-sm text-muted-foreground">{hint}</p>
            {!options.length && (
                <Link
                    className="action-link inline-flex min-h-9 items-center"
                    href={owner.roles()}
                >
                    {t('createRole')}
                </Link>
            )}
            {!queues.length && !records.length && (
                <p>
                    {t('queues')} · {t('none')}
                </p>
            )}
            {stale && (
                <div className="flex flex-wrap items-center gap-3">
                    {(!canAssign || !errors.role_id) && (
                        <p role="alert" className="text-destructive-foreground">
                            {t('stale')}
                        </p>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            setSelected(undefined);
                            setDestination('');
                        }}
                    >
                        {t('retry')}
                    </Button>
                </div>
            )}
            {(!person || canAssign) && (
                <ConfirmChange
                    disabled={stale}
                    title={title}
                    hint={hint}
                    preview={preview}
                    url={
                        person
                            ? owner.assign.url(person.id)
                            : owner.invite.url()
                    }
                    test="review-changes"
                    inlineErrors={[
                        ...(!person ? ['mobile', 'name'] : []),
                        'role_id',
                        scope + '_id',
                    ]}
                    payload={{
                        ...(person && { version: person.version }),
                        ...(role && { role_version: role.version }),
                    }}
                    cancel={close}
                    onSaved={close}
                >
                    {!person && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                name="name"
                                label={t('name')}
                                maxLength={80}
                                value={name}
                                onChange={(event) =>
                                    setName(event.target.value)
                                }
                                autoComplete="off"
                            />
                            <FormField
                                name="mobile"
                                label={t('mobile')}
                                type="tel"
                                inputMode="tel"
                                maxLength={32}
                                hint={t('mobileHint')}
                                value={mobile}
                                onChange={(event) =>
                                    setMobile(event.target.value)
                                }
                                autoComplete="off"
                            />
                        </div>
                    )}
                    {canAssign && (
                        <SelectField
                            name="role_id"
                            label={t('role')}
                            required={!!person}
                            value={role?.id ?? ''}
                            onChange={(event) => {
                                setSelected(
                                    options.find(
                                        (item) =>
                                            String(item.id) ===
                                            event.target.value,
                                    ),
                                );
                                setDestination('');
                            }}
                        >
                            <option value="" disabled={!!person}>
                                {person ? t('role') : t('none')}
                            </option>
                            {options.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </SelectField>
                    )}
                    {role && (
                        <>
                            <div className="space-y-1 rounded-lg bg-muted p-4 text-sm">
                                <div>
                                    <bdi>{role.description}</bdi>
                                </div>
                                <div className="font-semibold">
                                    {t('permissions')} · {abilities}
                                </div>
                            </div>
                            <fieldset className="flex flex-wrap gap-2">
                                <legend className="mb-2 text-sm font-semibold">
                                    {t('scope')}
                                </legend>
                                {(['queue', 'record'] as const).map((key) => (
                                    <Button
                                        key={key}
                                        type="button"
                                        data-test={'scope-' + key}
                                        variant={
                                            scope === key
                                                ? 'default'
                                                : 'outline'
                                        }
                                        disabled={
                                            key === 'queue'
                                                ? !queues.length
                                                : !records.length
                                        }
                                        aria-pressed={scope === key}
                                        onClick={() => {
                                            if (scope !== key) {
                                                setScope(key);
                                                setDestination('');
                                            }
                                        }}
                                    >
                                        {t(key)}
                                    </Button>
                                ))}
                            </fieldset>
                            <SelectField
                                key={scope}
                                label={t(scope)}
                                name={scope + '_id'}
                                value={destination}
                                required
                                onChange={(event) =>
                                    setDestination(event.target.value)
                                }
                            >
                                <option value="" disabled>
                                    {t(scope)}
                                </option>
                                {choices.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </SelectField>
                        </>
                    )}
                </ConfirmChange>
            )}
        </section>
    );
}
