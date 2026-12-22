import ProfileAvatar from '@/components/photo/profile-avatar';
import { Form, Head, Link, useFormContext, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Inbox, Search } from 'lucide-react';
import { useEffect, useId, useRef } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import SubmitButton from '@/components/shared/submit-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/hooks/use-language';
import type { Translate } from '@/lib/translations';
import { cn } from '@/lib/utils';
import type { LabelKey, Page } from '@/types/workspace';

// An Inertia error redirect may replace the editor with the latest revision.
// Keep the conflict message outside that editor so it survives the remount.
export const pageErrors = ['version', 'role_version', 'form'];

const queueKeys = [
    'queueProfileApproval',
    'queueTutorCredentials',
    'queueVoluntaryOffers',
    'queueCases',
] as const;

export function queueName(t: Translate, name: string) {
    const key = queueKeys.find((code) => code === name);
    return key ? t(key) : name;
}

function AccessProblem() {
    const { errors } = usePage().props;
    const { t } = useLanguage();
    const notice = useRef<HTMLDivElement>(null);
    const field = pageErrors.find((key) => errors[key]);
    useEffect(() => {
        if (!field) return;
        const frame = requestAnimationFrame(() => notice.current?.focus());
        return () => cancelAnimationFrame(frame);
    }, [field, errors]);
    if (!field) return null;
    return (
        <div
            ref={notice}
            tabIndex={-1}
            className="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-4"
        >
            <InputError field={field} message={errors[field]} />
            {field !== 'form' && (
                <Button
                    variant="outline"
                    type="button"
                    onClick={() => window.location.reload()}
                >
                    {t('retry')}
                </Button>
            )}
        </div>
    );
}

export function Frame({
    title,
    pageTitle,
    hint,
    parent,
    tools,
    children,
}: {
    title: string;
    pageTitle?: string;
    hint?: string;
    parent?: { url: string; name: string };
    tools?: ReactNode;
    children: ReactNode;
}) {
    const { t } = useLanguage();
    const {
        props: { workspace },
        component,
    } = usePage();
    return (
        <div className="workspace-page">
            {/* Personal names and record titles stay out of browser history. */}
            <Head title={pageTitle ?? parent?.name ?? title} />
            <div className="flex flex-wrap items-center justify-between gap-4">
                {component.endsWith('/dashboard') && (
                    <ProfileAvatar className="size-16 text-xl" />
                )}
                <div className="min-w-0 flex-1 basis-48 space-y-2">
                    {parent ? (
                        <nav aria-label={t('breadcrumb')}>
                            <Link
                                className="action-link inline-flex min-h-11 items-center gap-2 text-sm"
                                href={parent.url}
                            >
                                <ArrowLeft className="size-4 shrink-0" />
                                {parent.name}
                            </Link>
                        </nav>
                    ) : (
                        workspace && (
                            <div className="flex items-center gap-2 text-sm font-semibold text-link before:h-0.5 before:w-6 before:rounded-full before:bg-current">
                                {t(workspace.category)}
                            </div>
                        )
                    )}
                    <h1 className="page-title">{title}</h1>
                    {hint && (
                        <p className="max-w-prose text-muted-foreground">
                            {hint}
                        </p>
                    )}
                </div>
                {tools}
            </div>
            {workspace?.category === 'owner' && <AccessProblem />}
            {children}
        </div>
    );
}

export function Empty({ message }: { message?: string }) {
    const { t } = useLanguage();
    return (
        <div
            role="status"
            className="flex flex-col items-center gap-2 rounded-xl border border-dashed border-input bg-card p-6 text-center text-muted-foreground"
        >
            <span className="relative rounded-xl bg-secondary p-3 text-link">
                <Inbox aria-hidden className="size-6" />
                <span
                    aria-hidden
                    className="absolute end-1 top-1 size-1.5 rounded-full bg-destructive"
                />
            </span>
            {message ?? t('empty')}
        </div>
    );
}

export function Status({ value }: { value: LabelKey }) {
    const { t } = useLanguage();
    return (
        <span
            className={cn(
                'inline-flex max-w-full items-center gap-2 rounded-md bg-muted px-2 py-1 text-sm font-semibold',
                ['active', 'success', 'available'].includes(value)
                    ? 'text-success'
                    : [
                            'denied',
                            'suspended',
                            'cancelled',
                            'operationFailed',
                        ].includes(value)
                      ? 'text-destructive-foreground'
                      : 'text-muted-foreground',
            )}
        >
            <span
                className="size-1.5 shrink-0 rounded-full bg-current"
                aria-hidden
            />
            {t(value)}
        </span>
    );
}

export function SelectField({
    name,
    label,
    children,
    ...props
}: ComponentProps<'select'> & { name: string; label: string }) {
    const id = useId();
    const error = useFormContext<Record<string, string>>()?.errors[name];
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={id}>{label}</Label>
            <select
                {...props}
                id={id}
                name={name}
                className="workspace-input"
                aria-invalid={!!error}
                aria-describedby={error ? id + '-error' : undefined}
            >
                {children}
            </select>
            <InputError id={id + '-error'} field={name} message={error} />
        </div>
    );
}

export function Filters({
    query,
    children,
}: {
    query: string;
    children?: ReactNode;
}) {
    const { t } = useLanguage();
    const { url } = usePage();
    const path = url.split('?')[0];
    return (
        <Form
            key={url}
            action={path}
            method="get"
            role="search"
            className="flex flex-wrap items-end gap-3"
            options={{ preserveState: false }}
        >
            {({ errors }) => (
                <>
                    <div className="grid min-w-0 flex-[1_1_15rem] gap-2">
                        <Label htmlFor="query">{t('search')}</Label>
                        <Input
                            id="query"
                            type="search"
                            name="q"
                            className="bg-card"
                            autoComplete="off"
                            defaultValue={query}
                            maxLength={80}
                            aria-invalid={!!errors.q}
                            aria-describedby={
                                errors.q ? 'query-error' : undefined
                            }
                        />
                        <InputError
                            id="query-error"
                            field="q"
                            message={errors.q}
                        />
                    </div>
                    {children && (
                        <div className="min-w-0 flex-[1_1_12rem]">
                            {children}
                        </div>
                    )}
                    <SubmitButton className="min-h-12">
                        <Search />
                        {t('filter')}
                    </SubmitButton>
                    {errors.form && (
                        <InputError field="form" message={errors.form} />
                    )}
                </>
            )}
        </Form>
    );
}

export function Pagination({ items }: { items: Page<unknown> }) {
    const { t, format } = useLanguage();
    const { url } = usePage();
    const link = (page: number) => {
        const endpoint = new URL(url, window.location.origin);
        endpoint.searchParams.set('page', String(page));
        return endpoint.pathname + endpoint.search;
    };
    return (
        <nav
            className="flex flex-wrap items-center justify-between gap-3 text-sm"
            aria-label={t('page')}
        >
            <p role="status" className="text-muted-foreground">
                {t('total')}{' '}
                <strong className="font-semibold text-foreground">
                    {format.number(items.total)}
                </strong>
            </p>
            {items.last > 1 && (
                <div className="flex flex-wrap items-center gap-3">
                    {items.page > 1 && (
                        <Button asChild variant="outline">
                            <Link href={link(items.page - 1)}>
                                <ArrowLeft />
                                {t('previous')}
                            </Link>
                        </Button>
                    )}
                    <span aria-current="page">
                        {t('page')} {format.number(items.page)} /{' '}
                        {format.number(items.last)}
                    </span>
                    {items.page < items.last && (
                        <Button asChild variant="outline">
                            <Link href={link(items.page + 1)}>
                                {t('next')}
                                <ArrowRight />
                            </Link>
                        </Button>
                    )}
                </div>
            )}
        </nav>
    );
}

export function Table<T extends { id: number }>({
    caption,
    rows,
    columns,
    empty,
}: {
    caption: string;
    rows: T[];
    columns: { title: string; cell: (item: T) => ReactNode }[];
    empty?: string;
}) {
    if (!rows.length) return <Empty message={empty} />;
    return (
        <div className="workspace-table rounded-xl border bg-card">
            <table role="table" className="w-full table-fixed text-sm">
                <caption className="sr-only">{caption}</caption>
                <thead
                    role="rowgroup"
                    className="border-b text-muted-foreground"
                >
                    <tr role="row">
                        {columns.map(({ title }, index) => (
                            <th
                                role="columnheader"
                                className="font-medium"
                                scope="col"
                                key={index}
                            >
                                {title}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody role="rowgroup" className="divide-y">
                    {rows.map((row) => (
                        <tr role="row" key={row.id}>
                            {columns.map(({ title, cell }, index) => (
                                <td role="cell" key={index}>
                                    <span
                                        aria-hidden="true"
                                        className="mobile-label"
                                    >
                                        {title}
                                    </span>
                                    <div className="min-w-0">{cell(row)}</div>
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
