import ServiceArea from '@/components/discovery/service-area';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { ProfileErrors } from '@/components/profiles/actions';
import Credentials from '@/components/profiles/credentials';
import { Editor, useDraft } from '@/components/profiles/editor';
import Evidence from '@/components/profiles/evidence';
import { Section, TextField } from '@/components/profiles/fields';
import {
    currentStatus,
    VerificationStatus,
} from '@/components/profiles/history';
import { Portrait, Publication } from '@/components/profiles/publication';
import SubmitProfile from '@/components/profiles/submit';
import TeachingOptions from '@/components/profiles/teaching';
import Writing from '@/components/profiles/writing';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { ProfileEditor } from '@/types/profiles';

const sections = [
    ['intro', 'edit_description'],
    ['qualifications', 'qualifications'],
    ['experience', 'prExperience'],
    ['pairs', 'prSubjects'],
    ['lessons', 'prFormats'],
    ['availability', 'prAvailability'],
    ['evidence', 'prEvidence'],
    ['portrait', 'prPortrait'],
    ['submit', 'prReview'],
] as const;

export default function Tutor({
    profile,
    options,
    missing,
    history,
    eligible,
}: ProfileEditor) {
    const { t } = useLanguage();
    const draft = useDraft(profile);
    const { data, change, dirty, conflict } = draft;
    const locked = dirty || conflict;
    return (
        <Frame
            title={t('prTutor')}
            pageTitle={t('prTutor')}
            parent={{ url: '/profile', name: t('prBasic') }}
            tools={
                <VerificationStatus status={currentStatus(history, 'tutor')} />
            }
        >
            <ProfileErrors />
            {eligible && (
                <Link
                    href="/tutor/payout"
                    className="action-link inline-flex min-h-11 items-center gap-2"
                >
                    {t('comPayout')}
                    <ArrowRight aria-hidden className="size-4" />
                </Link>
            )}
            {eligible && (
                <Publication
                    profile={profile}
                    disabled={locked}
                    missing={missing.tutor}
                />
            )}
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,14rem)_minmax(0,1fr)]">
                <nav
                    className="flex flex-wrap gap-1 border-b pb-4 xl:sticky xl:top-5 xl:grid xl:max-h-[90dvh] xl:overflow-auto xl:border-0"
                    aria-label={t('prTutor')}
                >
                    {sections.map(([id, key]) => (
                        <a
                            key={id}
                            href={'#pr-' + id}
                            className="flex min-h-11 items-center rounded-md px-3 py-2 text-sm font-semibold text-link hover:bg-secondary hover:underline"
                        >
                            {t(key)}
                        </a>
                    ))}
                </nav>
                <div className="min-w-0 space-y-5">
                    {(history.length > 0 || eligible) && (
                        <p className="border-warning rounded-lg border-s-4 bg-muted p-4">
                            {t('prChangesHint')}
                        </p>
                    )}
                    <Editor draft={draft} kind="tutor">
                        <Section id="pr-intro" title={t('edit_description')}>
                            <Link
                                href="/profile"
                                className="inline-flex min-h-11 items-center gap-2 font-semibold text-link hover:underline"
                            >
                                <bdi>
                                    {profile.display_name || t('prDisplayName')}
                                </bdi>
                                <ArrowRight
                                    className="size-4 shrink-0"
                                    aria-hidden
                                />
                            </Link>
                            <p className="text-sm text-muted-foreground">
                                {t('prPrivacy')}
                            </p>
                            <TextField
                                name="headline"
                                minLength={5}
                                label={t('prHeadline')}
                                maxLength={140}
                                value={data.headline}
                                update={(headline) => change({ headline })}
                            />
                            <Writing
                                field="headline"
                                value={data.headline}
                                maxLength={140}
                                onApply={(headline) => change({ headline })}
                            />
                            <TextField
                                name="biography"
                                minLength={20}
                                label={t('prBio')}
                                rows={6}
                                maxLength={1800}
                                value={data.biography}
                                update={(biography) => change({ biography })}
                            />
                            <Writing
                                field="bio"
                                value={data.biography}
                                maxLength={1800}
                                onApply={(biography) => change({ biography })}
                            />
                        </Section>
                        <Credentials draft={draft} />
                        <TeachingOptions draft={draft} options={options} />
                    </Editor>
                    {profile.format.includes('formatInPerson') && (
                        <ServiceArea
                            disabled={locked}
                            version={profile.version}
                        />
                    )}
                    <Evidence profile={profile} disabled={locked} />
                    <Portrait profile={profile} disabled={locked} />
                    <SubmitProfile
                        kind="tutor"
                        {...{ profile, history, missing, dirty, conflict }}
                    />
                </div>
            </div>
        </Frame>
    );
}
