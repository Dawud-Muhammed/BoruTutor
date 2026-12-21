import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { ProfileOptions, Teaching } from '@/types/profiles';
import type { Draft } from './editor';
import { Section, TextField, Choice, Choices } from './fields';
import { gradesBySubject, units, weekdays } from './lessons';

export default function TeachingOptions({
    draft,
    options,
}: {
    draft: Draft;
    options: ProfileOptions;
}) {
    const { data, change } = draft;
    const { t } = useLanguage();
    const grades = gradesBySubject(data.pairs);
    return (
        <>
            <Section id="pr-pairs" title={t('prSubjects')}>
                <p className="text-muted-foreground">{t('prGrades')}</p>
                <div className="grid gap-4 divide-y">
                    {options.subject.map((subject) => (
                        <div key={subject} className="pb-4">
                            <Choices
                                name={subject}
                                label={t(subject)}
                                selected={grades.get(subject) ?? []}
                                options={options.grade}
                                change={(values) =>
                                    change({
                                        pairs: [
                                            ...data.pairs.filter(
                                                (p) => p.subject !== subject,
                                            ),
                                            ...values.map((grade) => ({
                                                subject,
                                                grade,
                                            })),
                                        ],
                                    })
                                }
                            />
                        </div>
                    ))}
                </div>
                <Choices
                    name="teaching_language"
                    label={t('prLanguages')}
                    options={options.teaching_language}
                    selected={data.teaching_language}
                    change={(teaching_language) =>
                        change({ teaching_language })
                    }
                />
                <Choices
                    name="method"
                    label={t('prMethods')}
                    options={options.method}
                    selected={data.method}
                    change={(method) => change({ method })}
                />
            </Section>
            <Section id="pr-lessons" title={t('prFormats')}>
                <Choices
                    name="format"
                    label={t('supportOptions')}
                    options={options.format}
                    selected={data.format}
                    change={(format) => change({ format })}
                />
                {data.format.includes('formatOnline') && (
                    <p className="text-sm text-muted-foreground">
                        {t('areaNationwide')}
                    </p>
                )}
                {data.format.includes('formatInPerson') && (
                    <Choices
                        name="area"
                        label={t('prArea')}
                        options={options.area.filter(
                            (key) => key !== 'areaNationwide',
                        )}
                        selected={data.area}
                        change={(area) => change({ area })}
                    />
                )}
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    <TextField
                        name="rate"
                        label={t('prRate')}
                        inputMode="decimal"
                        maxLength={16}
                        value={data.rate}
                        update={(rate) => change({ rate })}
                        hint={t('feeFormat')}
                    />
                    <Choice
                        name="unit"
                        label={t('prUnit')}
                        value={data.unit}
                        update={(unit) =>
                            change({ unit: unit as Teaching['unit'] })
                        }
                    >
                        <option value="">{t('none')}</option>
                        {Object.entries(units).map(([unit, key]) => (
                            <option key={unit} value={unit}>
                                {t(key)}
                            </option>
                        ))}
                    </Choice>
                </div>
                <Choices
                    name="accommodation"
                    label={t('prSupport')}
                    options={options.accommodation}
                    selected={data.accommodation}
                    change={(accommodation) => change({ accommodation })}
                />
            </Section>
            <Availability draft={draft} />
        </>
    );
}

const zones = Array.from(
    new Set([
        'Africa/Addis_Ababa',
        'UTC',
        ...(Intl.supportedValuesOf?.('timeZone') ?? []),
    ]),
);

function Availability({ draft }: { draft: Draft }) {
    const { t, format } = useLanguage();
    const { data, change } = draft;
    const periods = data.availability;
    function update(
        index: number,
        fields: Partial<Teaching['availability'][number]>,
    ) {
        change({
            availability: periods.map((entry, i) =>
                i === index ? { ...entry, ...fields } : entry,
            ),
        });
    }
    return (
        <Section id="pr-availability" title={t('prAvailability')}>
            <TextField
                name="timezone"
                label={t('prZone')}
                list="time-zones"
                maxLength={64}
                value={data.timezone}
                update={(timezone) => change({ timezone })}
                hint={t('prGeneral')}
            />
            <datalist id="time-zones">
                {zones.map((zone) => (
                    <option value={zone} key={zone} />
                ))}
            </datalist>
            {periods.map((item, i) => (
                <fieldset
                    key={i}
                    className="grid gap-4 py-4 sm:grid-cols-2 sm:rounded-lg sm:bg-muted sm:px-4"
                >
                    <legend className="rounded-md bg-secondary px-3 py-1 text-sm font-semibold text-link">
                        {t('prAvailability')} {format.number(i + 1)}
                    </legend>
                    <Choice
                        name={'availability.' + i + '.day'}
                        label={t('prDay')}
                        value={String(item.day)}
                        update={(value) => update(i, { day: Number(value) })}
                    >
                        {weekdays.map((key, n) => (
                            <option key={key} value={n + 1}>
                                {t(key)}
                            </option>
                        ))}
                    </Choice>
                    <Choice
                        name={'availability.' + i + '.format'}
                        label={t('prFormats')}
                        value={item.format}
                        update={(value) =>
                            update(i, {
                                format:
                                    data.format.find(
                                        (code) => code === value,
                                    ) ?? item.format,
                            })
                        }
                    >
                        {!data.format.includes(item.format) && (
                            <option value={item.format} disabled>
                                {t(item.format)} · {t('unavailable')}
                            </option>
                        )}
                        {data.format.map((code) => (
                            <option key={code} value={code}>
                                {t(code)}
                            </option>
                        ))}
                    </Choice>
                    <TextField
                        name={'availability.' + i + '.start'}
                        label={t('prStart')}
                        type="time"
                        value={item.start}
                        update={(start) => update(i, { start })}
                    />
                    <TextField
                        name={'availability.' + i + '.end'}
                        label={t('prEnd')}
                        type="time"
                        value={item.end}
                        update={(end) => update(i, { end })}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        className="justify-self-start"
                        onClick={() =>
                            change({
                                availability: periods.filter((_, n) => n !== i),
                            })
                        }
                    >
                        <Trash2 aria-hidden />
                        {t('prRemove')}
                        <span className="sr-only">
                            {t('prAvailability')} {format.number(i + 1)}
                        </span>
                    </Button>
                </fieldset>
            ))}
            {periods.length < 42 && (
                <Button
                    type="button"
                    data-test="add-period"
                    variant="outline"
                    disabled={!data.format.length}
                    onClick={() => {
                        const mode =
                            data.format.find(
                                (code) =>
                                    !periods.some(
                                        (entry) => entry.format === code,
                                    ),
                            ) ?? data.format[0];
                        change({
                            availability: [
                                ...periods,
                                { day: 1, start: '', end: '', format: mode },
                            ],
                        });
                        requestAnimationFrame(() =>
                            document
                                .getElementById(
                                    'pr-availability.' +
                                        periods.length +
                                        '.day',
                                )
                                ?.focus(),
                        );
                    }}
                >
                    <Plus aria-hidden />
                    {t('prPeriod')}
                </Button>
            )}
        </Section>
    );
}
