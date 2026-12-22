import PreferenceDetails from './preference-details';
import { Choices, TextField } from '@/components/profiles/fields';
import WritingHelp from '@/components/requests/writing-help';
import { useLanguage } from '@/hooks/use-language';
import { Reference } from './roster';
import type { Fields, EditorProps } from './terms';

export function Needs({
    data,
    patch,
    places,
    choices,
}: Fields & Pick<EditorProps, 'choices' | 'places'>) {
    const { t } = useLanguage();
    const brief = data.brief ?? '';
    const setBrief = (value: string) => patch({ brief: value });
    return (
        <>
            <div className="rounded-lg bg-muted p-3 text-sm">
                <p className="font-semibold">
                    {t(data.target ? 'rqPrivate' : 'rqPublicHint')}
                </p>
                <p>{t('rqPrivacy')}</p>
            </div>
            <TextField
                name="title"
                label={t('rqHeading')}
                value={data.title ?? ''}
                maxLength={100}
                update={(title) => patch({ title })}
            />
            <div className="space-y-2">
                <TextField
                    name="brief"
                    label={t('rqBrief')}
                    value={brief}
                    rows={4}
                    maxLength={600}
                    update={setBrief}
                />
                <WritingHelp kind="request" value={brief} apply={setBrief} />
            </div>
            <TextField
                name="objective"
                label={t('rqObjective')}
                value={data.objective ?? ''}
                rows={3}
                maxLength={400}
                update={(objective) => patch({ objective })}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <Reference
                    name="language"
                    value={data.language}
                    codes={choices.teaching_language}
                    update={(language) => patch({ language })}
                />
                <Reference
                    name="method"
                    value={data.method}
                    codes={choices.method}
                    update={(method) => patch({ method })}
                />
                <Reference
                    name="format"
                    value={data.format}
                    codes={choices.format}
                    update={(format) =>
                        patch({
                            format,
                            area:
                                format === 'formatInPerson' ? places[0] : null,
                        })
                    }
                />
                {data.format === 'formatInPerson' ? (
                    <Reference
                        name="area"
                        value={data.area}
                        codes={places}
                        update={(area) => patch({ area })}
                    />
                ) : (
                    <p className="self-end py-3 text-sm">
                        {t('areaNationwide')}
                    </p>
                )}
            </div>
            <PreferenceDetails
                initial={!!data.support.length || !!data.private_support}
            >
                <summary
                    data-test="request-support"
                    className="cursor-pointer py-2 font-semibold text-link"
                >
                    {t('rqSupport')}
                </summary>
                <div className="motion-enter space-y-4 pt-3">
                    <Choices
                        name="support"
                        label={t('findSupport')}
                        options={choices.accommodation}
                        selected={data.support}
                        change={(support) => patch({ support })}
                    />
                    <TextField
                        name="private_support"
                        label={t('rqNote')}
                        value={data.private_support ?? ''}
                        hint={t('rqConfidential')}
                        rows={2}
                        maxLength={500}
                        update={(private_support) => patch({ private_support })}
                    />
                </div>
            </PreferenceDetails>
        </>
    );
}
