import { usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/hooks/use-language';
import type { Locale } from '@/lib/translations';
import type { LabelKey } from '@/types/workspace';

export type Values = { fields: Record<string, string>; popular: LabelKey[] };
export type Edition = Values & {
    marketplace: Record<string, string>;
    locale: Locale;
    version: number;
    id: number | null;
    live: (Values & { revision: number }) | null;
    draft: boolean;
};

export const sections = {
    home: 'editHome',
    services: 'editServices',
    steps: 'editSteps',
    faq: 'editFaq',
    identity: 'editIdentity',
} as const;

export type Sections = Record<keyof typeof sections, Record<string, number>>;
export type FieldOptions = {
    sections: Sections;
    subjects: LabelKey[];
    optional: string[];
};

export function useFieldLabel(shape: Sections) {
    const { t, format } = useLanguage();
    const questions = Object.keys(shape.faq);
    return (name: string) => {
        const index = questions.indexOf(name);
        return index === -1
            ? t(('edit_' + name) as LabelKey)
            : t(index % 2 === 0 ? 'editQuestion' : 'editAnswer', {
                  position: format.number(1 + Math.floor(index / 2)),
              });
    };
}

type Props = FieldOptions & {
    suggestions: Record<string, string>;
    locale: Locale;
    data: Values;
    update: (data: Values) => void;
};

export default function Fields({
    suggestions,
    locale,
    data,
    update,
    sections: shape,
    subjects,
    optional,
}: Props) {
    const { errors } = usePage().props;
    const { t, format } = useLanguage();
    const label = useFieldLabel(shape);
    const chosen = data.popular;
    return (
        <>
            {(Object.keys(sections) as (keyof Sections)[]).map((section) => (
                <details
                    data-test={'content-' + section}
                    key={section}
                    open={section === 'home'}
                    className="workspace-surface group px-[var(--surface-gap)]"
                >
                    <summary className="workspace-heading cursor-pointer py-4">
                        {t(sections[section])}
                    </summary>
                    <div className="mb-5 grid grid-cols-1 gap-5 lg:grid-cols-2">
                        {Object.entries(shape[section]).map(
                            ([key, maxLength]) => {
                                const id = 'content-' + key;
                                const required = !optional.includes(key);
                                const long = maxLength > 90 && required;
                                const value = data.fields[key];
                                const props = {
                                    id,
                                    name: key,
                                    lang: locale,
                                    'data-test': id,
                                    'aria-invalid': !!errors[key],
                                    'aria-describedby':
                                        id +
                                        '-limit' +
                                        (errors[key]
                                            ? ' ' + id + '-error'
                                            : ''),
                                    value,
                                    autoComplete: 'off',
                                    maxLength,
                                    className: 'workspace-input',
                                    onChange: (
                                        e: React.ChangeEvent<
                                            | HTMLInputElement
                                            | HTMLTextAreaElement
                                        >,
                                    ) =>
                                        update({
                                            ...data,
                                            fields: {
                                                ...data.fields,
                                                [key]: e.target.value,
                                            },
                                        }),
                                };
                                return (
                                    <div
                                        key={key}
                                        className={
                                            'grid min-w-0 gap-1.5 ' +
                                            (long || key === 'name'
                                                ? 'lg:col-span-2'
                                                : '')
                                        }
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-x-2">
                                            <Label htmlFor={id}>
                                                {label(key)}
                                                {required &&
                                                    !value.trim() &&
                                                    ' · ' + t('contentMissing')}
                                            </Label>
                                            <span
                                                id={id + '-limit'}
                                                className="text-xs text-muted-foreground"
                                            >
                                                {format.number(value.length)} /{' '}
                                                {format.number(maxLength)}
                                            </span>
                                        </div>
                                        {long ? (
                                            <textarea
                                                {...props}
                                                rows={maxLength > 300 ? 4 : 2}
                                            />
                                        ) : (
                                            <input
                                                {...props}
                                                type={
                                                    key === 'email'
                                                        ? 'email'
                                                        : key === 'phone'
                                                          ? 'tel'
                                                          : 'text'
                                                }
                                            />
                                        )}
                                        {suggestions[key] &&
                                            suggestions[key] !== value && (
                                                <details className="space-y-2 rounded-md border p-3 text-sm">
                                                    <summary className="cursor-pointer font-medium text-link">
                                                        {t('cmsCompare')} ·{' '}
                                                        {label(key)}
                                                    </summary>
                                                    <p lang={locale}>
                                                        {suggestions[key]}
                                                    </p>
                                                    <button
                                                        type="button"
                                                        className="action-link min-h-11"
                                                        onClick={() => {
                                                            update({
                                                                ...data,
                                                                fields: {
                                                                    ...data.fields,
                                                                    [key]: suggestions[
                                                                        key
                                                                    ],
                                                                },
                                                            });
                                                            document
                                                                .getElementById(
                                                                    id,
                                                                )
                                                                ?.focus();
                                                        }}
                                                    >
                                                        {t('cmsApply')}
                                                    </button>
                                                </details>
                                            )}
                                        <InputError
                                            field={key}
                                            id={id + '-error'}
                                            message={errors[key]}
                                        />
                                    </div>
                                );
                            },
                        )}
                        {section === 'home' && (
                            <fieldset className="lg:col-span-2">
                                <legend className="text-sm font-semibold">
                                    {t('editPopular')}
                                </legend>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {subjects.map((code) => (
                                        <label
                                            key={code}
                                            className="motion-select flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm has-checked:border-link has-checked:bg-secondary"
                                        >
                                            <input
                                                type="checkbox"
                                                className="size-4 shrink-0 accent-primary"
                                                checked={chosen.includes(code)}
                                                disabled={
                                                    !chosen.includes(code) &&
                                                    chosen.length >= 3
                                                }
                                                onChange={(e) =>
                                                    update({
                                                        ...data,
                                                        popular: e.target
                                                            .checked
                                                            ? [...chosen, code]
                                                            : chosen.filter(
                                                                  (x) =>
                                                                      x !==
                                                                      code,
                                                              ),
                                                    })
                                                }
                                            />
                                            {t(code)}
                                        </label>
                                    ))}
                                </div>
                                <InputError
                                    field="popular"
                                    message={errors.popular}
                                />
                            </fieldset>
                        )}
                    </div>
                </details>
            ))}
        </>
    );
}
