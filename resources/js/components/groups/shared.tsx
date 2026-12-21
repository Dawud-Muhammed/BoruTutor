import { Link, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey, Page } from '@/types/workspace';

export const preferences = {
    subject: 'sgSubject',
    grade: 'sgGrade',
    language: 'sgLanguage',
    format: 'sgFormat',
    area: 'sgArea',
    accommodation: 'sgAccommodation',
} as const;
export type Preference = keyof typeof preferences;
export type Options = Record<Preference, LabelKey[]>;
export type Details = { name: string; objective: string } & Record<
    Preference,
    LabelKey | null
>;
export type Group = {
    id: number;
    active: boolean;
    leader: boolean;
    version: number;
};
export type Invitation = {
    id: number;
    pending: boolean;
    status: LabelKey;
    expires: string;
};

export function GroupDetails({ details }: { details: Details }) {
    const { t } = useLanguage();
    return (
        <div className="space-y-3">
            <p className="whitespace-pre-line">{details.objective}</p>
            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                {Object.entries(preferences).map(([key, label]) => {
                    const value = details[key as Preference];
                    return (
                        value && (
                            <div key={key}>
                                <dt className="text-muted-foreground">
                                    {t(label)}
                                </dt>
                                <dd className="font-semibold">{t(value)}</dd>
                            </div>
                        )
                    );
                })}
            </dl>
        </div>
    );
}

export function GroupTime({ date }: { date: string }) {
    const { format, t } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    return (
        <time dateTime={date} className="text-sm text-muted-foreground">
            {format.date(date, calendar, t)} · {format.time(date)}
        </time>
    );
}

export function GroupPages({
    items,
    query,
    label,
}: {
    items: Page<unknown>;
    query: string;
    label: string;
}) {
    const { url } = usePage();
    const { t, format } = useLanguage();
    if (items.last < 2 && items.page === 1) return null;
    function href(page: number) {
        const target = new URL(url, window.location.origin);
        target.searchParams.set(query, String(page));
        return target.pathname + target.search;
    }
    return (
        <nav
            className="flex flex-wrap items-center gap-3 text-sm"
            aria-label={label}
        >
            {items.page > 1 && (
                <Button asChild variant="outline">
                    <Link
                        preserveScroll
                        preserveState
                        href={href(items.page - 1)}
                    >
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
                    <Link
                        preserveScroll
                        preserveState
                        href={href(items.page + 1)}
                    >
                        {t('next')}
                    </Link>
                </Button>
            )}
        </nav>
    );
}

export function GroupErrors() {
    const { errors } = usePage().props;
    useEffect(() => {
        if (!Object.keys(errors).length) return;
        const frame = requestAnimationFrame(() =>
            document
                .querySelector<HTMLElement>(
                    '[data-group-error], main [aria-invalid=true]',
                )
                ?.focus(),
        );
        return () => cancelAnimationFrame(frame);
    }, [errors]);
    return errors.form ? (
        <InputError
            data-group-error
            tabIndex={-1}
            field="form"
            message={errors.form}
        />
    ) : null;
}

export function useGroupField(issues: Record<string, LabelKey> = {}) {
    const { t } = useLanguage();
    const { errors } = usePage().props;
    return (name: string) => {
        const id = 'group-' + name;
        const message = issues[name] ? t(issues[name]) : errors[name];
        return {
            attrs: {
                id,
                name,
                'data-test': id,
                'aria-invalid': !!message,
                'aria-describedby': message ? id + '-error' : undefined,
            },
            error: (
                <InputError
                    id={id + '-error'}
                    field={issues[name] ? undefined : name}
                    message={message}
                />
            ),
        };
    };
}
