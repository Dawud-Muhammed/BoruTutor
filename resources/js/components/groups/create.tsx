import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Section } from '@/components/profiles/fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/hooks/use-language';
import { store } from '@/routes/groups';
import type { LabelKey } from '@/types/workspace';
import { GroupDetails, preferences, useGroupField } from './shared';
import type { Details, Options, Preference } from './shared';

export default function CreateGroup({ options }: { options: Options }) {
    const { t } = useLanguage();
    const [review, setReview] = useState(false);
    const { data, setData, post, processing } = useForm<
        Details & { confirmed: boolean }
    >({
        name: '',
        objective: '',
        subject: null,
        grade: null,
        format: null,
        language: null,
        area: null,
        accommodation: null,
        confirmed: true,
    });
    const [issues, setIssues] = useState<Record<string, LabelKey>>({});
    const field = useGroupField(issues);
    const name = field('name');
    const objective = field('objective');
    function stage(next: boolean) {
        setReview(next);
        requestAnimationFrame(() =>
            document.getElementById('create-group')?.focus(),
        );
    }
    function select(key: Preference, code: string) {
        setData((current) => ({
            ...current,
            [key]: options[key].find((item) => item === code) ?? null,
            ...(key === 'format' && code !== 'formatInPerson'
                ? { area: null }
                : {}),
        }));
    }
    return (
        <Section id="create-group" title={t(review ? 'sgReview' : 'sgCreate')}>
            <p className="text-sm text-muted-foreground">{t('sgPrivate')}</p>
            {review ? (
                <div className="space-y-4" data-test="group-preview">
                    <h3 className="text-lg font-semibold">{data.name}</h3>
                    <GroupDetails details={data} />
                    <p className="font-semibold text-link">{t('sgLead')}</p>
                    <p>{t('sgAuthority')}</p>
                    <div className="flex flex-wrap gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={() => stage(false)}
                        >
                            {t('sgEdit')}
                        </Button>
                        <Button
                            type="button"
                            data-test="group-create"
                            aria-busy={processing}
                            disabled={processing}
                            onClick={() =>
                                post(store.url(), {
                                    onError: () => {
                                        stage(false);
                                        requestAnimationFrame(() =>
                                            document
                                                .querySelector<HTMLElement>(
                                                    '#group-editor [aria-invalid=true]',
                                                )
                                                ?.focus(),
                                        );
                                    },
                                })
                            }
                        >
                            {t('sgCreate')}
                        </Button>
                    </div>
                </div>
            ) : (
                <form
                    id="group-editor"
                    className="grid gap-4"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        // Use native constraints with the application's live language.
                        const invalid = event.currentTarget.querySelectorAll<
                            | HTMLInputElement
                            | HTMLTextAreaElement
                            | HTMLSelectElement
                        >(':invalid');
                        const next: Record<string, LabelKey> = {};
                        for (const { name } of invalid) {
                            next[name] =
                                name === 'name'
                                    ? 'sgNameError'
                                    : name === 'objective'
                                      ? 'sgTextError'
                                      : 'sgInvalid';
                        }
                        setIssues(next);
                        if (invalid.length) invalid[0].focus();
                        else stage(true);
                    }}
                >
                    <div className="grid min-w-0 gap-2">
                        <Label htmlFor={name.attrs.id}>{t('sgName')}</Label>
                        <Input
                            {...name.attrs}
                            autoComplete="off"
                            required
                            minLength={2}
                            maxLength={80}
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                        />
                        {name.error}
                    </div>
                    <div className="grid min-w-0 gap-2">
                        <Label htmlFor={objective.attrs.id}>
                            {t('sgObjective')}
                        </Label>
                        <textarea
                            {...objective.attrs}
                            className="workspace-input resize-y py-3"
                            required
                            minLength={10}
                            maxLength={300}
                            rows={3}
                            value={data.objective}
                            onChange={(event) =>
                                setData('objective', event.target.value)
                            }
                        />
                        {objective.error}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {(Object.keys(preferences) as Preference[]).map(
                            (key) => {
                                if (
                                    key === 'area' &&
                                    data.format !== 'formatInPerson'
                                )
                                    return null;
                                const choice = field(key);
                                return (
                                    <div
                                        key={key}
                                        className="grid min-w-0 content-end gap-2"
                                    >
                                        <Label htmlFor={choice.attrs.id}>
                                            {t(preferences[key])}
                                        </Label>
                                        <select
                                            {...choice.attrs}
                                            className="workspace-input"
                                            required={key !== 'accommodation'}
                                            value={data[key] ?? ''}
                                            onChange={(event) =>
                                                select(key, event.target.value)
                                            }
                                        >
                                            <option value="">
                                                {key === 'accommodation'
                                                    ? t('none')
                                                    : '—'}
                                            </option>
                                            {options[key].map((value) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {t(value)}
                                                </option>
                                            ))}
                                        </select>
                                        {choice.error}
                                    </div>
                                );
                            },
                        )}
                    </div>
                    <Button
                        type="submit"
                        className="justify-self-start"
                        data-test="group-review"
                    >
                        {t('sgReview')}
                    </Button>
                </form>
            )}
        </Section>
    );
}
