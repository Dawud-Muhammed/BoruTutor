import { useLanguage } from '@/hooks/use-language';
import type { ProfileEditor, ProfileKind } from '@/types/profiles';
import { ConfirmProfile } from './actions';
import { Section } from './fields';
import {
    currentStatus,
    Missing,
    SubmissionHistory,
    VerificationStatus,
} from './history';

type Props = Pick<ProfileEditor, 'profile' | 'history' | 'missing'> & {
    kind: ProfileKind;
    dirty: boolean;
    conflict: boolean;
};

export default function SubmitProfile({
    kind,
    profile,
    history,
    missing,
    dirty,
    conflict,
}: Props) {
    const { t, format } = useLanguage();
    const status = currentStatus(history, kind);
    const allowRequest = status !== 'approved' && status !== 'pending';
    return (
        <>
            <Section id="pr-submit" title={t('prReview')}>
                <div
                    className="flex flex-wrap items-center justify-between gap-3"
                    role="status"
                >
                    <VerificationStatus status={status} />
                    <span className="text-sm text-muted-foreground">
                        {t('revision')} {format.number(profile.version)}
                    </span>
                </div>
                {status === 'rejected' && <p>{t('prCorrect')}</p>}
                {dirty ? (
                    <p>{t('prSaveFirst')}</p>
                ) : (
                    allowRequest &&
                    (missing[kind].length ? (
                        <Missing fields={missing[kind]} kind={kind} />
                    ) : (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                            <p className="font-semibold">{t('prReady')}</p>
                            <ConfirmProfile
                                disabled={conflict}
                                label={t(
                                    status === 'draft'
                                        ? 'prSubmit'
                                        : 'prResubmit',
                                )}
                                hint={t('prSubmitHint')}
                                test={'submit-' + kind}
                                url={'/profile/' + kind + '/submit'}
                                payload={{ version: profile.version }}
                            >
                                <p className="font-semibold">
                                    <bdi>{profile.display_name}</bdi> ·{' '}
                                    {t('revision')}{' '}
                                    {format.number(profile.version)}
                                </p>
                                {kind === 'basic' ? (
                                    <p>{profile.introduction}</p>
                                ) : (
                                    <>
                                        <p>{profile.headline}</p>
                                        <ul className="list-inside list-disc">
                                            {profile.qualifications.map((q) => (
                                                <li key={q.id}>
                                                    {q.title} · {q.institution}
                                                </li>
                                            ))}
                                        </ul>
                                    </>
                                )}
                            </ConfirmProfile>
                        </div>
                    ))
                )}
            </Section>
            <SubmissionHistory items={history} />
        </>
    );
}
