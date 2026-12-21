import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { Profile } from '@/types/profiles';
import type { Draft } from './editor';
import { Section, TextField, DateField } from './fields';

export default function Credentials({ draft }: { draft: Draft }) {
    const { t, format } = useLanguage();
    const {
        data: { qualifications, experience },
        change,
    } = draft;

    function update(
        index: number,
        fields: Partial<Profile['qualifications'][number]>,
    ) {
        change({
            qualifications: qualifications.map((item, i) =>
                i === index ? { ...item, ...fields } : item,
            ),
        });
    }
    function job(
        index: number,
        fields: Partial<Profile['experience'][number]>,
    ) {
        change({
            experience: experience.map((item, i) =>
                i === index ? { ...item, ...fields } : item,
            ),
        });
    }

    return (
        <>
            <Section id="pr-qualifications" title={t('qualifications')}>
                {qualifications.map((entry, i) => (
                    <fieldset
                        key={entry.id ?? 'new-' + i}
                        className="grid gap-4 py-4 sm:grid-cols-2 sm:rounded-lg sm:bg-muted sm:px-4"
                    >
                        <legend className="rounded-md bg-secondary px-3 py-1 text-sm font-semibold text-link">
                            {t('qualifications')} {format.number(i + 1)}
                        </legend>
                        <TextField
                            name={'qualifications.' + i + '.title'}
                            label={t('prTitle')}
                            value={entry.title}
                            maxLength={120}
                            update={(title) => update(i, { title })}
                        />
                        <TextField
                            name={'qualifications.' + i + '.institution'}
                            label={t('prInstitution')}
                            value={entry.institution}
                            maxLength={120}
                            update={(institution) => update(i, { institution })}
                        />
                        <TextField
                            name={'qualifications.' + i + '.field'}
                            label={t('prField')}
                            value={entry.field}
                            maxLength={120}
                            update={(field) => update(i, { field })}
                        />
                        <DateField
                            name={'qualifications.' + i + '.completed_on'}
                            label={t('prCompleted')}
                            value={entry.completed_on}
                            update={(completed_on) =>
                                update(i, { completed_on })
                            }
                        />
                        {entry.evidence_uuid ? (
                            <div className="space-y-2 text-sm">
                                <p>{t('vRemove')}</p>
                                {draft.dirty ? (
                                    <p className="text-muted-foreground">
                                        {t('prSaveFirst')}
                                    </p>
                                ) : (
                                    <a
                                        className="action-link inline-block py-2"
                                        href={'#document-' + entry.id}
                                    >
                                        {t('prEvidence')}
                                    </a>
                                )}
                            </div>
                        ) : (
                            <Button
                                type="button"
                                variant="outline"
                                className="justify-self-start"
                                onClick={() =>
                                    change({
                                        qualifications: qualifications.filter(
                                            (_, n) => n !== i,
                                        ),
                                    })
                                }
                            >
                                <Trash2 aria-hidden />
                                {t('prRemove')}
                                <span className="sr-only">
                                    {t('qualifications')} {format.number(i + 1)}
                                </span>
                            </Button>
                        )}
                    </fieldset>
                ))}
                {qualifications.length < 8 && (
                    <Button
                        type="button"
                        variant="outline"
                        data-test="add-qualification"
                        onClick={() => {
                            change({
                                qualifications: [
                                    ...qualifications,
                                    {
                                        id: null,
                                        title: '',
                                        field: '',
                                        institution: '',
                                        completed_on: '',
                                        evidence_uuid: null,
                                    },
                                ],
                            });
                            requestAnimationFrame(() =>
                                document
                                    .getElementById(
                                        'pr-qualifications.' +
                                            qualifications.length +
                                            '.title',
                                    )
                                    ?.focus(),
                            );
                        }}
                    >
                        <Plus aria-hidden />
                        {t('prAddQualification')}
                    </Button>
                )}
                <p className="text-sm text-muted-foreground">
                    {t('prSaveFirst')}
                </p>
            </Section>
            <Section id="pr-experience" title={t('prExperience')}>
                {experience.map((entry, i) => (
                    <fieldset
                        key={i}
                        className="space-y-4 py-4 sm:rounded-lg sm:bg-muted sm:px-4"
                    >
                        <legend className="rounded-md bg-secondary px-3 py-1 text-sm font-semibold text-link">
                            {t('prExperience')} {format.number(i + 1)}
                        </legend>
                        <TextField
                            name={'experience.' + i + '.title'}
                            label={t('prRole')}
                            value={entry.title}
                            maxLength={120}
                            update={(title) => job(i, { title })}
                        />
                        <TextField
                            name={'experience.' + i + '.description'}
                            label={t('description')}
                            rows={3}
                            value={entry.description}
                            maxLength={800}
                            update={(description) => job(i, { description })}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <DateField
                                name={'experience.' + i + '.starts_on'}
                                label={t('prFrom')}
                                value={entry.starts_on}
                                update={(starts_on) => job(i, { starts_on })}
                            />
                            <DateField
                                name={'experience.' + i + '.ends_on'}
                                label={t('prTo')}
                                value={entry.ends_on}
                                update={(ends_on) => job(i, { ends_on })}
                            />
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                change({
                                    experience: experience.filter(
                                        (_, n) => n !== i,
                                    ),
                                })
                            }
                        >
                            <Trash2 aria-hidden />
                            {t('prRemove')}
                            <span className="sr-only">
                                {t('prExperience')} {format.number(i + 1)}
                            </span>
                        </Button>
                    </fieldset>
                ))}
                {experience.length < 8 && (
                    <Button
                        type="button"
                        variant="outline"
                        data-test="add-experience"
                        onClick={() => {
                            change({
                                experience: [
                                    ...experience,
                                    {
                                        title: '',
                                        description: '',
                                        starts_on: '',
                                        ends_on: '',
                                    },
                                ],
                            });
                            requestAnimationFrame(() =>
                                document
                                    .getElementById(
                                        'pr-experience.' +
                                            experience.length +
                                            '.title',
                                    )
                                    ?.focus(),
                            );
                        }}
                    >
                        <Plus aria-hidden />
                        {t('prAddExperience')}
                    </Button>
                )}
            </Section>
        </>
    );
}
