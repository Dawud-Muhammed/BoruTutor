import { Link, usePage } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import { Choice } from '@/components/profiles/fields';
import { useLanguage } from '@/hooks/use-language';
import { index as family } from '@/routes/family';
import { index as groups } from '@/routes/groups';
import type { LabelKey } from '@/types/workspace';
import { kinds, labels } from './terms';
import type { Fields, EditorProps, Kind, Option, Terms } from './terms';

export function Reference({
    name,
    value,
    codes,
    update,
}: {
    name: 'subject' | 'grade' | 'language' | 'method' | 'format' | 'area';
    value: LabelKey | null;
    codes: LabelKey[];
    update: (code: LabelKey) => void;
}) {
    const { t } = useLanguage();
    return (
        <Choice
            name={name}
            label={t(labels[name])}
            value={value ?? ''}
            update={(next) => update(next as LabelKey)}
        >
            {codes.map((code) => (
                <option key={code} value={code}>
                    {t(code)}
                </option>
            ))}
        </Choice>
    );
}

export function People({ option, data }: { option?: Option; data: Terms }) {
    const { t } = useLanguage();
    const { auth } = usePage().props;
    const creator = option?.creator ?? auth.user?.name;
    const single = !!data.subject && !!data.grade;
    return (
        <aside className="grid min-w-0 gap-3 rounded-xl bg-muted p-4 text-sm wrap-anywhere">
            <h3 className="flex items-center gap-2 font-semibold">
                <LockKeyhole aria-hidden className="size-4 shrink-0" />
                {t('rqPersonal')}
            </h3>
            <ul className="space-y-1">
                {single && data.subject && data.grade ? (
                    <li>
                        <bdi>{option?.name ?? creator}</bdi> · {t(data.subject)}{' '}
                        · {t(data.grade)}
                    </li>
                ) : (
                    option?.pairs.map((row, i) => (
                        <li key={i}>
                            <bdi>{row.name}</bdi> · {t(row.subject)} ·{' '}
                            {t(row.grade)}
                        </li>
                    ))
                )}
            </ul>
            <dl className="flex flex-wrap gap-x-6 gap-y-2">
                <div>
                    <dt className="font-semibold">{t('creator')}</dt>
                    <dd>
                        <bdi>{creator}</bdi>
                    </dd>
                </div>
                <div>
                    <dt className="font-semibold">{t('familyCustomer')}</dt>
                    <dd>
                        <bdi>{option?.customer ?? creator}</bdi>
                    </dd>
                </div>
                <div>
                    <dt className="font-semibold">{t('familyPayer')}</dt>
                    <dd>
                        <bdi>{option?.payer ?? creator}</bdi>
                    </dd>
                </div>
                {data.kind === 'group' && (
                    <div>
                        <dt className="font-semibold">{t('leader')}</dt>
                        <dd>
                            <bdi>{creator}</bdi>
                        </dd>
                    </div>
                )}
            </dl>
            {data.kind !== 'self' && (
                <p>
                    {t(data.kind === 'group' ? 'sgAuthority' : 'familyRoles')}
                </p>
            )}
            {data.private_support && (
                <div>
                    <h4 className="font-semibold">{t('rqNote')}</h4>
                    <p className="whitespace-pre-line">
                        {data.private_support}
                    </p>
                </div>
            )}
        </aside>
    );
}

type Props = Fields &
    Pick<EditorProps, 'options' | 'choices' | 'places'> & {
        locked: boolean;
        option?: Option;
    };
export function Roster({
    data,
    patch,
    options,
    choices,
    places,
    locked,
    option,
}: Props) {
    const { t } = useLanguage();
    const list = options.filter((o) => o.kind === data.kind);
    function choose(kind: Kind, source?: Option) {
        const single = kind === 'self' || kind === 'linked';
        const format = source?.format ?? data.format;
        patch({
            kind,
            source: source?.id ?? null,
            source_version: source?.version ?? null,
            subject: single ? (data.subject ?? choices.subject[0]) : null,
            grade: single ? (data.grade ?? choices.grade[0]) : null,
            language: source?.language ?? data.language,
            format,
            area: format === 'formatInPerson' ? (data.area ?? places[0]) : null,
            per_person: false,
        });
    }
    return (
        <>
            {locked ? (
                <p className="font-semibold">{t(kinds[data.kind])}</p>
            ) : (
                <>
                    <Choice
                        name="kind"
                        label={t('workLearners')}
                        value={data.kind}
                        update={(kind) =>
                            choose(
                                kind as Kind,
                                options.find((o) => o.kind === kind),
                            )
                        }
                    >
                        {Object.entries(kinds).map(([kind, label]) => (
                            <option
                                key={kind}
                                value={kind}
                                disabled={
                                    kind !== 'self' &&
                                    !options.some((o) => o.kind === kind)
                                }
                            >
                                {t(label)}
                            </option>
                        ))}
                    </Choice>
                    {data.kind !== 'self' && (
                        <Choice
                            name="source"
                            label={t(kinds[data.kind])}
                            value={String(data.source)}
                            update={(id) =>
                                choose(
                                    data.kind,
                                    list.find((o) => o.id === Number(id)),
                                )
                            }
                        >
                            {list.map((o) => (
                                <option key={o.id} value={String(o.id)}>
                                    {o.name}
                                </option>
                            ))}
                        </Choice>
                    )}
                </>
            )}
            {(data.kind === 'self' || data.kind === 'linked') && (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Reference
                        name="subject"
                        codes={choices.subject}
                        value={data.subject}
                        update={(subject) => patch({ subject })}
                    />
                    <Reference
                        name="grade"
                        codes={choices.grade}
                        value={data.grade}
                        update={(grade) => patch({ grade })}
                    />
                </div>
            )}
            <People option={option} data={data} />
            {!locked && (
                <div className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    <Link className="action-link" href={family.url()}>
                        {t('familyOverview')}
                    </Link>
                    <Link className="action-link" href={groups.url()}>
                        {t('sgTitle')}
                    </Link>
                </div>
            )}
        </>
    );
}
