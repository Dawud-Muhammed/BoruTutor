import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { ProfileErrors } from '@/components/profiles/actions';
import { Editor, useDraft } from '@/components/profiles/editor';
import { Section, TextField } from '@/components/profiles/fields';
import {
    currentStatus,
    VerificationStatus,
} from '@/components/profiles/history';
import { Portrait } from '@/components/profiles/publication';
import SubmitProfile from '@/components/profiles/submit';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { ProfileEditor } from '@/types/profiles';

export default function Basic({
    profile,
    missing,
    history,
    eligible,
}: ProfileEditor) {
    const { t } = useLanguage();
    const draft = useDraft(profile);
    const { data, change, dirty, conflict } = draft;
    return (
        <Frame
            title={t('prBasic')}
            hint={t('prBasicHint')}
            tools={
                <VerificationStatus status={currentStatus(history, 'basic')} />
            }
        >
            <ProfileErrors />
            <div className="grid min-w-0 items-start gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                <div className="min-w-0 space-y-5">
                    <Editor draft={draft} kind="basic">
                        <Section title={t('personal')} id="pr-personal">
                            <TextField
                                label={t('prDisplayName')}
                                name="display_name"
                                minLength={2}
                                maxLength={80}
                                value={data.display_name}
                                update={(display_name) =>
                                    change({ display_name })
                                }
                                hint={
                                    profile.display_name
                                        ? t('prNameChange')
                                        : undefined
                                }
                            />
                            <TextField
                                label={t('edit_description')}
                                name="introduction"
                                minLength={10}
                                rows={5}
                                value={data.introduction}
                                maxLength={400}
                                update={(introduction) =>
                                    change({ introduction })
                                }
                                hint={t('prPrivacy')}
                            />
                        </Section>
                    </Editor>
                    <SubmitProfile
                        kind="basic"
                        {...{ profile, history, missing, dirty, conflict }}
                    />
                </div>
                <div className="min-w-0 space-y-5">
                    <Portrait profile={profile} disabled={dirty || conflict} />
                    <Link
                        className="flex items-center justify-between gap-4 rounded-xl border bg-secondary p-5 font-semibold text-link hover:underline"
                        href="/profile/tutor"
                    >
                        {t(
                            eligible || profile.headline
                                ? 'prTutor'
                                : 'prBecome',
                        )}
                        <ArrowRight className="size-5 shrink-0" aria-hidden />
                    </Link>
                </div>
            </div>
        </Frame>
    );
}
