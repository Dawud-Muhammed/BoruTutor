import owner from '@/routes/owner';
import InputError from '@/components/input-error';
import { Link, useFormContext } from '@inertiajs/react';
import { useId, useState } from 'react';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Empty, Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { Permission, Ref } from '@/types/workspace';

export function LinkedNames({
    items,
    path,
}: {
    items: Ref[];
    path: 'roles' | 'staff';
}) {
    const { t } = useLanguage();
    if (!items.length)
        return <span className="text-muted-foreground">{t('none')}</span>;
    return (
        <ul className="flex flex-wrap gap-x-3">
            {items.map((item) => (
                <li key={item.id}>
                    <Link
                        href={
                            path === 'roles'
                                ? owner.role(item.id)
                                : owner.person(item.id)
                        }
                        className="action-link inline-flex min-h-11 items-center"
                    >
                        <bdi>{item.name}</bdi>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

type Selection = { values: string[]; change: (values: string[]) => void };

function GroupSelection({
    selection,
    group,
}: {
    selection: Selection;
    group: Permission[];
}) {
    const { t } = useLanguage();
    const visible = group.filter((p) => p.available).map((p) => p.code);
    if (!visible.length) return null;
    const checked = visible.filter((value) =>
        selection.values.includes(value),
    ).length;
    return (
        <label className="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-semibold">
            <input
                type="checkbox"
                className="size-5 shrink-0 accent-primary"
                checked={checked === visible.length}
                ref={(node) => {
                    if (node)
                        node.indeterminate =
                            checked > 0 && checked < visible.length;
                }}
                onChange={(event) => {
                    selection.change(
                        event.target.checked
                            ? [...new Set([...selection.values, ...visible])]
                            : selection.values.filter(
                                  (value) => !visible.includes(value),
                              ),
                    );
                }}
            />
            {t('selectVisible')}
        </label>
    );
}

function PermissionRow({
    item,
    selection,
}: {
    item: Permission;
    selection?: Selection;
}) {
    const { t } = useLanguage();
    const id = useId();
    const checked = selection?.values.includes(item.code);
    return (
        <div className="motion-select flex items-start gap-3 px-2 py-4 focus-within:bg-muted has-checked:bg-secondary">
            {selection && (
                <input
                    id={id}
                    type="checkbox"
                    disabled={!item.available}
                    data-permission={item.code}
                    className="mt-3 size-5 shrink-0 cursor-pointer accent-primary"
                    checked={checked}
                    aria-describedby={id + '-details'}
                    onChange={(event) =>
                        selection.change(
                            event.target.checked
                                ? [...selection.values, item.code]
                                : selection.values.filter(
                                      (value) => value !== item.code,
                                  ),
                        )
                    }
                />
            )}
            <div className="min-w-0 flex-1 space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    {selection ? (
                        <label
                            htmlFor={id}
                            className="inline-flex min-h-11 cursor-pointer items-center font-semibold"
                        >
                            {t(item.name)}
                        </label>
                    ) : (
                        <h3 className="font-semibold">{t(item.name)}</h3>
                    )}
                    <Status
                        value={item.available ? 'available' : 'unavailable'}
                    />
                </div>
                <div
                    id={id + '-details'}
                    className="space-y-2 text-sm text-muted-foreground"
                >
                    <p>{t(item.description)}</p>
                    <div className="flex flex-wrap items-center gap-2">
                        <span>
                            {t('scope')} ·{' '}
                            {item.scopes.map((scope) => t(scope)).join(', ') ||
                                t('none')}
                        </span>
                        <span className="rounded-md border px-2 py-1">
                            {t(item.sensitivity)}
                        </span>
                    </div>
                </div>
                {!selection && (
                    <div className="flex flex-wrap items-center gap-x-3 text-sm">
                        <span className="font-semibold">{t('roles')}</span>
                        <LinkedNames items={item.roles} path="roles" />
                    </div>
                )}
            </div>
        </div>
    );
}

export default function PermissionList({
    permissions,
    selection,
}: {
    permissions: Permission[];
    selection?: Selection;
}) {
    const { t, format, locale } = useLanguage();
    const error = useFormContext()?.errors.abilities;
    const [query, setQuery] = useState('');
    const needle = query.trim().toLocaleLowerCase(locale);
    const visible = permissions.filter((p) =>
        [p.name, p.description, p.group].some((key) =>
            t(key).toLocaleLowerCase(locale).includes(needle),
        ),
    );
    const groups = Map.groupBy(visible, (p) => p.group);
    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Label htmlFor="permission-search">
                    {t('search')} · {t('permissions')}
                </Label>
                {selection && (
                    <span
                        className="text-sm font-semibold text-link"
                        role="status"
                    >
                        {t('selected')} ·{' '}
                        {format.number(selection.values.length)}
                    </span>
                )}
            </div>
            <Input
                id="permission-search"
                type="search"
                className="bg-card"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
            />
            <InputError
                id="permission-error"
                field="abilities"
                message={error}
            />
            {!groups.size && <Empty />}
            {[...groups].map(([group, items]) => (
                <fieldset
                    key={group}
                    tabIndex={error ? -1 : undefined}
                    aria-invalid={!!error}
                    aria-describedby={error ? 'permission-error' : undefined}
                    className="workspace-surface px-[var(--surface-gap)]"
                >
                    <legend className="sr-only">{t(group)}</legend>
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b py-3">
                        {selection ? (
                            <strong>{t(group)}</strong>
                        ) : (
                            <h2 className="workspace-heading">{t(group)}</h2>
                        )}
                        {selection && (
                            <GroupSelection
                                group={items}
                                selection={selection}
                            />
                        )}
                    </div>
                    <div className="-mx-2 divide-y">
                        {items.map((item) => (
                            <PermissionRow
                                key={item.code}
                                item={item}
                                selection={selection}
                            />
                        ))}
                    </div>
                </fieldset>
            ))}
        </div>
    );
}
