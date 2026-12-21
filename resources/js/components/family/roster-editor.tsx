import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { flushSync } from 'react-dom';
import RosterReview from './roster-review';
import type { EditorProps, Plan, Roster } from './types';
import { FieldError } from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Choice, LearnerPicker, LearnerPlan } from './learner-fields';
import { useLanguage } from '@/hooks/use-language';
import { index } from '@/routes/family';
import type { LabelKey } from '@/types/workspace';

function blank(link: number): Plan {
    return { link, grade: '', subjects: [] };
}

function requiredFields(
    data: Roster,
    choices: EditorProps['choices'],
): string[] {
    const invalid: string[] = [];
    if (!data.learners.length) invalid.push('family-picks');
    for (const person of data.learners) {
        if (!person.grade || !choices.grade.includes(person.grade))
            invalid.push('family-grade-' + person.link);
        if (
            !person.subjects.length ||
            person.subjects.some((code) => !choices.subject.includes(code))
        )
            invalid.push('family-subjects-' + person.link);
    }
    if (!data.format || !choices.format.includes(data.format))
        invalid.push('family-format');
    if (!data.language || !choices.language.includes(data.language))
        invalid.push('family-language');
    if (data.payer === null) invalid.push('family-payer');
    if (data.customer === null) invalid.push('family-customer');
    return invalid;
}

export default function RosterEditor({
    roster,
    learners,
    choices,
    selected,
}: EditorProps) {
    const { t } = useLanguage();
    const { errors } = usePage().props;
    const [data, setData] = useState<Roster>(
        () =>
            roster ?? {
                roster: null,
                version: 0,
                payer: null,
                customer: selected,
                learners: selected ? [blank(selected)] : [],
                format: '',
                language: '',
            },
    );
    const [reviewing, review] = useState(false);
    const [tried, attempt] = useState(false);
    const invalid = requiredFields(data, choices);
    const name = (id: number) =>
        learners.data.find((item) => item.id === id)?.name;
    if (data.learners.some((person) => !name(person.link)))
        return <p role="alert">{t('familyUnavailable')}</p>;
    const people = [
        { value: 0, label: t('familyMe') },
        ...data.learners.map((person) => ({
            value: person.link,
            label: name(person.link) ?? '',
        })),
    ];
    const refOptions = (values: LabelKey[]) =>
        values.map((value) => ({ value, label: t(value) }));
    function toggle(link: number, picked: boolean) {
        const next = picked
            ? [...data.learners, blank(link)]
            : data.learners.filter((item) => item.link !== link);
        setData({
            ...data,
            learners: next,
            payer: null,
            customer: next.length === 1 ? next[0].link : null,
        });
    }
    function update(person: Plan) {
        setData({
            ...data,
            learners: data.learners.map((current) =>
                current.link === person.link ? person : current,
            ),
        });
    }
    function page(options: number) {
        router.get(
            index.url(),
            {
                options,
                picked: data.learners.map((item) => item.link),
                ...(selected ? { learner: selected } : {}),
                ...(roster?.roster ? { roster: roster.roster } : {}),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
    function preview() {
        if (!invalid.length) {
            review(true);
            return;
        }
        // Focus the summary before the next key press can follow a field link.
        flushSync(() => attempt(true));
        document.getElementById('family-errors')?.focus();
    }
    const issue = Object.keys(errors).find((field) =>
        ['learners', 'payer', 'customer', 'format', 'language'].includes(
            field.split('.')[0],
        ),
    );
    const fieldName = (id: string) => {
        const learner = Number(id.split('-')[2]);
        if (learner)
            return (
                (name(learner) ?? '') +
                ' · ' +
                t(
                    id.startsWith('family-grade')
                        ? 'familyGrade'
                        : 'familySubjects',
                )
            );
        return t(
            id === 'family-format'
                ? 'prFormats'
                : id === 'family-language'
                  ? 'prLanguages'
                  : id === 'family-payer'
                    ? 'familyPayer'
                    : id === 'family-customer'
                      ? 'familyCustomer'
                      : 'familySelect',
        );
    };
    return (
        <div className="grid min-w-0 gap-5 border-t pt-5">
            <p className="max-w-prose leading-relaxed">{t('familyPlanHint')}</p>
            {issue && (
                <p role="alert" className="text-destructive-foreground">
                    <FieldError
                        key={issue}
                        field={issue}
                        message={errors[issue]}
                    />
                </p>
            )}
            {tried && invalid.length > 0 && (
                <div
                    id="family-errors"
                    tabIndex={-1}
                    role="alert"
                    className="rounded-md border border-destructive p-3"
                >
                    <strong>{t('familyInvalid')}</strong>
                    <ul className="grid gap-1">
                        {invalid.map((id) => (
                            <li key={id}>
                                <a
                                    href={'#' + id}
                                    className="action-link inline-block py-2"
                                    onClick={(event) => {
                                        event.preventDefault();
                                        document.getElementById(id)?.focus();
                                    }}
                                >
                                    {fieldName(id)}
                                </a>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            <LearnerPicker
                learners={learners}
                toggle={toggle}
                page={page}
                picked={data.learners.map((item) => item.link)}
            />
            {data.learners.map((person) => (
                <LearnerPlan
                    key={person.link}
                    person={person}
                    name={name(person.link) ?? ''}
                    choices={choices}
                    invalid={tried ? invalid : []}
                    update={update}
                />
            ))}
            <div className="grid min-w-0 gap-4 sm:grid-cols-2">
                <Choice
                    id="family-format"
                    label={t('prFormats')}
                    value={data.format}
                    options={refOptions(choices.format)}
                    invalid={tried && invalid.includes('family-format')}
                    change={(value) =>
                        setData({
                            ...data,
                            format:
                                choices.format.find((code) => code === value) ??
                                '',
                        })
                    }
                />
                <Choice
                    id="family-language"
                    label={t('prLanguages')}
                    value={data.language}
                    options={refOptions(choices.language)}
                    invalid={tried && invalid.includes('family-language')}
                    change={(value) =>
                        setData({
                            ...data,
                            language:
                                choices.language.find(
                                    (code) => code === value,
                                ) ?? '',
                        })
                    }
                />
                <Choice
                    id="family-payer"
                    label={t('familyPayer')}
                    value={data.payer}
                    options={people}
                    invalid={tried && data.payer === null}
                    change={(value) =>
                        setData({
                            ...data,
                            payer: value === '' ? null : Number(value),
                        })
                    }
                />
                {data.learners.length === 1 ? (
                    <p id="family-customer" className="grid gap-2">
                        <strong>{t('familyCustomer')}</strong>
                        {name(data.learners[0].link)}
                    </p>
                ) : (
                    <Choice
                        id="family-customer"
                        label={t('familyCustomer')}
                        value={data.customer}
                        options={people}
                        invalid={tried && data.customer === null}
                        change={(value) =>
                            setData({
                                ...data,
                                customer: value === '' ? null : Number(value),
                            })
                        }
                    />
                )}
            </div>
            <p className="max-w-prose text-sm leading-relaxed text-muted-foreground">
                {t('familyRoles')}
            </p>
            <div>
                <Button
                    id="family-review"
                    data-test="family-review"
                    type="button"
                    onClick={preview}
                >
                    {t('familyReview')}
                </Button>
            </div>
            <RosterReview
                data={data}
                people={people}
                open={reviewing}
                setOpen={review}
            />
        </div>
    );
}
