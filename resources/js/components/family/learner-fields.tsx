import type { EditorProps, Plan } from './types';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';

type Option = { value: string | number; label: string };

export function Choice({
    id,
    label,
    value,
    options,
    invalid,
    change,
}: {
    id: string;
    label: string;
    value: number | string | null;
    options: Option[];
    invalid: boolean;
    change: (value: string) => void;
}) {
    const { t } = useLanguage();
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                data-test={id}
                value={value ?? ''}
                className="workspace-input"
                required
                aria-invalid={invalid}
                onChange={(event) => change(event.currentTarget.value)}
            >
                <option value="">{t('familyChoose')}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

export function LearnerPages({
    learners,
    page,
}: {
    learners: EditorProps['learners'];
    page: (value: number) => void;
}) {
    const { t, format } = useLanguage();
    if (learners.last < 2) return null;
    return (
        <nav
            aria-label={t('familySelect')}
            className="mt-2 flex flex-wrap items-center gap-2"
        >
            {learners.page > 1 && (
                <Button
                    variant="outline"
                    onClick={() => page(learners.page - 1)}
                >
                    {t('previous')}
                </Button>
            )}
            <span>
                {format.number(learners.page)} / {format.number(learners.last)}
            </span>
            {learners.page < learners.last && (
                <Button
                    variant="outline"
                    onClick={() => page(learners.page + 1)}
                >
                    {t('next')}
                </Button>
            )}
        </nav>
    );
}

export function LearnerPicker({
    learners,
    picked,
    toggle,
    page,
}: {
    learners: EditorProps['learners'];
    picked: number[];
    toggle: (link: number, checked: boolean) => void;
    page: (value: number) => void;
}) {
    const { t } = useLanguage();
    return (
        <fieldset id="family-picks" tabIndex={-1} className="min-w-0">
            <legend className="font-semibold">{t('familySelect')}</legend>
            <div className="grid gap-2 pt-3 sm:grid-cols-2">
                {learners.data.map((person) => {
                    const checked = picked.includes(person.id);
                    return (
                        <label
                            key={person.id}
                            className="flex min-h-12 min-w-0 items-center gap-3 rounded-md border p-3 has-checked:border-primary has-checked:bg-secondary"
                        >
                            <input
                                data-test={'family-pick-' + person.id}
                                type="checkbox"
                                className="size-5 shrink-0 accent-primary"
                                checked={checked}
                                disabled={!checked && picked.length >= 20}
                                onChange={(event) =>
                                    toggle(
                                        person.id,
                                        event.currentTarget.checked,
                                    )
                                }
                            />
                            <span className="min-w-0 [overflow-wrap:anywhere]">
                                {person.name}
                            </span>
                        </label>
                    );
                })}
            </div>
            <LearnerPages learners={learners} page={page} />
        </fieldset>
    );
}

export function LearnerPlan({
    person,
    name,
    choices,
    invalid,
    update,
}: {
    person: Plan;
    name: string;
    choices: EditorProps['choices'];
    invalid: string[];
    update: (person: Plan) => void;
}) {
    const { t } = useLanguage();
    const id = person.link;
    const subjects = Array.from(
        new Set([...choices.subject, ...person.subjects]),
    );
    const grade = (value: string) =>
        update({
            ...person,
            grade: choices.grade.find((code) => code === value) ?? '',
        });
    function toggle(code: LabelKey, picked: boolean) {
        const next = picked
            ? [...person.subjects, code]
            : person.subjects.filter((value) => value !== code);
        update({ ...person, subjects: next });
    }
    return (
        <fieldset className="grid min-w-0 gap-4 rounded-xl border p-4">
            <legend className="px-1 font-semibold [overflow-wrap:anywhere]">
                {name}
            </legend>
            <Choice
                id={'family-grade-' + id}
                label={t('familyGrade')}
                value={person.grade}
                options={choices.grade.map((value) => ({
                    value,
                    label: t(value),
                }))}
                invalid={invalid.includes('family-grade-' + id)}
                change={grade}
            />
            <fieldset
                id={'family-subjects-' + id}
                tabIndex={-1}
                className="min-w-0"
                aria-invalid={invalid.includes('family-subjects-' + id)}
            >
                <legend className="mb-2 text-sm font-semibold">
                    {t('familySubjects')}
                </legend>
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    {subjects.map((code) => (
                        <label
                            key={code}
                            className="flex min-h-11 items-center gap-3 rounded-md border px-3 py-2 text-sm has-checked:border-primary"
                        >
                            <input
                                type="checkbox"
                                className="size-5 shrink-0 accent-primary"
                                data-test={'family-subject-' + id + '-' + code}
                                checked={person.subjects.includes(code)}
                                onChange={(event) =>
                                    toggle(code, event.currentTarget.checked)
                                }
                            />
                            <span>
                                {t(code)}
                                {!choices.subject.includes(code) &&
                                    ' · ' + t('unavailable')}
                            </span>
                        </label>
                    ))}
                </div>
            </fieldset>
        </fieldset>
    );
}
