import { Link, router, usePage } from '@inertiajs/react';
import { Eye, HeartHandshake, Plus } from 'lucide-react';
import { useState } from 'react';
import { LearnerPages } from '@/components/family/learner-fields';
import Relationships from '@/components/family/relationships';
import RosterEditor from '@/components/family/roster-editor';
import type { FamilyProps } from '@/components/family/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { index } from '@/routes/family';
import { index as observations } from '@/routes/observation';
import { edit as support } from '@/routes/support';

function Preparation({
    learners,
    selected,
    drafts,
    roster,
    choices,
}: Omit<FamilyProps, 'links'>) {
    const { t, format } = useLanguage();
    const [switching, setSwitching] = useState(false);
    const [creating, setCreating] = useState(false);
    const name = learners.data.find((option) => option.id === selected)?.name;
    const choose = (learner: string) => {
        setSwitching(true);
        router.get(index.url(), learner ? { learner } : {}, {
            replace: true,
            preserveScroll: true,
            preserveState: false,
            onSuccess: () => {
                document
                    .getElementById('family-learner')
                    ?.focus({ preventScroll: true });
            },
            onFinish: () => setSwitching(false),
        });
    };
    return (
        <section
            id="preparation"
            className="grid min-w-0 gap-4 rounded-xl border bg-card p-4 sm:p-6"
        >
            <h2 className="text-xl font-semibold">{t('familyRoster')}</h2>
            <div className="grid min-w-0 gap-2">
                <Label htmlFor="family-learner">{t('familySelect')}</Label>
                <select
                    id="family-learner"
                    className="workspace-input"
                    data-test="family-learner"
                    value={selected ?? ''}
                    disabled={switching}
                    onChange={(event) => choose(event.currentTarget.value)}
                >
                    <option value="">{t('all')}</option>
                    {learners.data.map((person) => (
                        <option key={person.id} value={person.id}>
                            {person.name}
                        </option>
                    ))}
                </select>
            </div>
            {!creating && !roster && (
                <LearnerPages
                    learners={learners}
                    page={(options) =>
                        router.get(
                            index.url(),
                            { options },
                            { preserveScroll: true, replace: true },
                        )
                    }
                />
            )}
            {switching ? (
                <p role="status">{t('loading')}</p>
            ) : (
                <>
                    {name && (
                        <p role="status">
                            {t('selected')} · <strong>{name}</strong>
                        </p>
                    )}
                    {drafts.data.length > 0 && (
                        <div className="grid gap-3">
                            <h3 className="font-semibold">
                                {t('familyDrafts')}
                            </h3>
                            <ul className="grid gap-2 sm:grid-cols-2">
                                {drafts.data.map((item) => (
                                    <li key={item.id}>
                                        <Button
                                            asChild
                                            variant={
                                                roster?.roster === item.id
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                            className="w-full"
                                        >
                                            <Link
                                                data-test={
                                                    'family-open-' + item.id
                                                }
                                                href={
                                                    index.url({
                                                        query: {
                                                            roster: item.id,
                                                            learner:
                                                                selected ??
                                                                undefined,
                                                        },
                                                    }) + '#preparation'
                                                }
                                            >
                                                {t('record')}{' '}
                                                {format.number(item.id)} ·{' '}
                                                {t(item.format)} ·{' '}
                                                {t(item.language)}
                                            </Link>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                            {drafts.last > 1 && (
                                <nav
                                    className="flex flex-wrap gap-2"
                                    aria-label={t('familyDrafts')}
                                >
                                    {[-1, 1].map((step) => {
                                        const page = drafts.page + step;
                                        return (
                                            page > 0 &&
                                            page <= drafts.last && (
                                                <Button
                                                    key={step}
                                                    variant="outline"
                                                    asChild
                                                >
                                                    <Link
                                                        href={
                                                            index.url({
                                                                query: {
                                                                    drafts: page,
                                                                    learner:
                                                                        selected ??
                                                                        undefined,
                                                                },
                                                            }) + '#preparation'
                                                        }
                                                    >
                                                        {t(
                                                            step < 0
                                                                ? 'previous'
                                                                : 'next',
                                                        )}
                                                    </Link>
                                                </Button>
                                            )
                                        );
                                    })}
                                </nav>
                            )}
                        </div>
                    )}
                    {!creating && (
                        <div>
                            <Button
                                data-test="family-new"
                                onClick={() => {
                                    if (roster) {
                                        router.get(
                                            index.url(),
                                            selected
                                                ? { learner: selected }
                                                : {},
                                            {
                                                replace: true,
                                                preserveScroll: true,
                                                preserveState: true,
                                                onSuccess: () => {
                                                    setCreating(true);
                                                },
                                            },
                                        );
                                    } else setCreating(true);
                                }}
                            >
                                <Plus aria-hidden />
                                {t('familyNew')}
                            </Button>
                        </div>
                    )}
                    {(creating || roster) && (
                        <RosterEditor
                            key={[
                                selected,
                                roster?.roster,
                                roster?.version,
                            ].join('-')}
                            learners={learners}
                            selected={selected}
                            roster={roster}
                            choices={choices}
                        />
                    )}
                </>
            )}
        </section>
    );
}

export default function Family(props: FamilyProps) {
    const { t } = useLanguage();
    const { errors, auth } = usePage().props;
    return (
        <Frame
            title={t('familyOverview')}
            hint={t('familyPermission')}
            tools={
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={observations()}>
                            <Eye aria-hidden />
                            {t('participantObservation')}
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={support()}>
                            <HeartHandshake aria-hidden />
                            {t('supportTitle')}
                        </Link>
                    </Button>
                </div>
            }
        >
            <InputError message={errors.form} field="form" />
            <Relationships links={props.links} />
            {props.learners.total > 0 && (
                <Preparation key={auth.user?.id} {...props} />
            )}
        </Frame>
    );
}
