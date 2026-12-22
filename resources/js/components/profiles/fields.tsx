import { usePage } from '@inertiajs/react';
import { createContext, useContext } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import { useLanguage } from '@/hooks/use-language';
import { useAppearance } from '@/hooks/use-appearance';
import { localDate } from '@/lib/translations';
import { cn } from '@/lib/utils';
import type { LabelKey } from '@/types/workspace';

export function Section({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className="min-w-0 space-y-5 rounded-xl border bg-card px-[3vw] py-4 shadow-xs sm:p-6"
        >
            <h2 className="workspace-heading" id={id} tabIndex={-1}>
                {title}
            </h2>
            {children}
        </section>
    );
}

type FieldProps = {
    name: string;
    label: string;
    value: string;
    update: (value: string) => void;
    hint?: ReactNode;
};
type TextProps = FieldProps &
    Pick<
        ComponentProps<'input'>,
        | 'type'
        | 'inputMode'
        | 'maxLength'
        | 'minLength'
        | 'min'
        | 'max'
        | 'list'
        | 'readOnly'
    > & { rows?: number };

// JSON editors keep field errors in the active form across language changes.
export const FieldErrors = createContext<Record<string, string> | null>(null);

function useFieldErrors() {
    const { errors } = usePage().props;
    return useContext(FieldErrors) ?? errors;
}

function useField(name: string, hint?: ReactNode) {
    const errors = useFieldErrors();
    const id = 'pr-' + name;
    const error = errors[name];
    return {
        control: {
            id,
            name,
            'aria-invalid': !!error,
            'aria-describedby':
                [hint && id + '-hint', error && id + '-error']
                    .filter(Boolean)
                    .join(' ') || undefined,
        },
        guidance: (
            <>
                {hint && (
                    <div
                        className="text-sm text-muted-foreground"
                        id={id + '-hint'}
                    >
                        {hint}
                    </div>
                )}
                <InputError id={id + '-error'} field={name} message={error} />
            </>
        ),
    };
}

export function TextField({
    name,
    label,
    value,
    update,
    hint,
    rows,
    maxLength,
    minLength,
    ...props
}: TextProps) {
    const { t } = useLanguage();
    const minimum =
        minLength && value.length > 0 && Array.from(value).length < minLength;
    const { control, guidance } = useField(
        name,
        minimum ? (
            <>
                {hint}
                <p>{t('passwordMinimum', { min: minLength })}</p>
            </>
        ) : (
            hint
        ),
    );
    const input = {
        ...control,
        value,
        maxLength,
        minLength,
        autoComplete: 'off',
    };
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={control.id}>{label}</Label>
            {rows ? (
                <textarea
                    className="workspace-input resize-y py-3 max-sm:px-[2vw]"
                    rows={rows}
                    {...input}
                    onChange={(e) => update(e.target.value)}
                />
            ) : (
                <Input
                    className="max-sm:px-[2vw]"
                    {...input}
                    {...props}
                    onChange={(e) => update(e.target.value)}
                />
            )}
            {guidance}
        </div>
    );
}

export function DateField(props: FieldProps) {
    const { format, t } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const { value } = props;
    const converted = localDate(value);
    const alternate = calendar === 'ethiopian' ? 'gregorian' : 'ethiopian';
    return (
        <TextField
            {...props}
            type="date"
            label={props.label + ' (' + t('gregorian') + ')'}
            hint={
                converted ? (
                    <>
                        {format.date(value, calendar, t)} ({t(calendar)}) ·{' '}
                        {format.date(value, alternate, t)} ({t(alternate)})
                    </>
                ) : undefined
            }
        />
    );
}

export function Choice({
    name,
    label,
    value,
    update,
    children,
}: FieldProps & { children: ReactNode }) {
    const { control, guidance } = useField(name);
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={control.id}>{label}</Label>
            <select
                {...control}
                value={value}
                className="workspace-input max-sm:px-[2vw]"
                onChange={(e) => update(e.target.value)}
            >
                {children}
            </select>
            {guidance}
        </div>
    );
}

export function Choices({
    name,
    label,
    options,
    selected,
    change,
}: {
    name: string;
    label: string;
    options: LabelKey[];
    selected: LabelKey[];
    change: (next: LabelKey[]) => void;
}) {
    const { t } = useLanguage();
    const errors = useFieldErrors();
    const related = Object.keys(errors).find(
        (key) => key === name || key.startsWith(name + '.'),
    );
    return (
        <fieldset className="space-y-2" id={'pr-' + name} tabIndex={-1}>
            <legend className="text-sm font-semibold">{label}</legend>
            <div className="flex flex-wrap gap-2">
                {options.map((code) => {
                    const checked = selected.includes(code);
                    return (
                        <label
                            key={code}
                            className={cn(
                                'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-link',
                                checked
                                    ? 'border-link bg-secondary text-link'
                                    : 'bg-background hover:bg-muted',
                            )}
                        >
                            <input
                                type="checkbox"
                                name={name}
                                value={code}
                                checked={checked}
                                className="size-4 shrink-0 accent-primary"
                                aria-invalid={!!related}
                                aria-describedby={
                                    related
                                        ? 'pr-' + name + '-error'
                                        : undefined
                                }
                                onChange={(e) =>
                                    change(
                                        e.target.checked
                                            ? [...selected, code]
                                            : selected.filter(
                                                  (key) => key !== code,
                                              ),
                                    )
                                }
                            />
                            {t(code)}
                        </label>
                    );
                })}
            </div>
            {related && (
                <InputError
                    id={'pr-' + name + '-error'}
                    field={related}
                    message={errors[related]}
                />
            )}
        </fieldset>
    );
}
