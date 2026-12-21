import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { ConfirmProfile, ProfileErrors } from '@/components/profiles/actions';
import { Areas, Rate, TutorDetails } from '@/components/profiles/details';
import { Section, TextField } from '@/components/profiles/fields';
import {
    kinds,
    SubmissionHistory,
    VerificationStatus,
} from '@/components/profiles/history';
import { Timestamp } from '@/components/shared/timestamp';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { BasicProfile, Submission, Snapshot } from '@/types/profiles';

type Props = {
    submission: Submission;
    snapshot: BasicProfile | Snapshot;
    history: Submission[];
    canDecide: boolean;
    canRevoke: boolean;
    canViewEvidence: boolean;
};

function Decision({
    submission,
    canDecide,
    canRevoke,
}: Pick<Props, 'submission' | 'canDecide' | 'canRevoke'>) {
    const { t, format } = useLanguage();
    const [feedback, setFeedback] = useState('');
    const [notes, setNotes] = useState('');
    const actions = canRevoke
        ? ({ revoked: 'prRevoke' } as const)
        : ({ approved: 'prApprove', rejected: 'prReject' } as const);
    if (!canRevoke && !canDecide) return null;
    return (
        <Section id="pr-decision" title={t('prDecision')}>
            <TextField
                name="feedback"
                minLength={5}
                label={t('prFeedback')}
                rows={3}
                maxLength={600}
                value={feedback}
                update={setFeedback}
            />
            <TextField
                name="notes"
                label={t('prNotes')}
                rows={3}
                maxLength={800}
                value={notes}
                update={setNotes}
            />
            <div className="flex flex-wrap gap-3">
                {Object.entries(actions).map(([decision, label]) => (
                    <ConfirmProfile
                        key={decision}
                        url={'/staff/verifications/' + submission.id}
                        payload={{
                            revision: submission.revision,
                            decision,
                            feedback,
                            notes,
                        }}
                        label={t(label)}
                        hint={t('prDecisionHint')}
                        test={'review-' + decision}
                        danger={decision !== 'approved'}
                    >
                        <p className="font-semibold">
                            <bdi>{submission.display_name}</bdi> ·{' '}
                            {t('revision')} {format.number(submission.revision)}
                        </p>
                        {submission.kind === 'tutor' &&
                            decision === 'approved' && <p>{t('prAttest')}</p>}
                        <p>
                            {t('prFeedback')} ·{' '}
                            <bdi>{feedback || t('none')}</bdi>
                        </p>
                        {notes && (
                            <p>
                                {t('prNotes')} · <bdi>{notes}</bdi>
                            </p>
                        )}
                    </ConfirmProfile>
                ))}
            </div>
        </Section>
    );
}

export default function Verification(props: Props) {
    const { submission, snapshot, history, canViewEvidence } = props;
    const { t, format } = useLanguage();
    return (
        <Frame
            title={submission.display_name}
            parent={{ url: '/staff/verifications', name: t('prVerifications') }}
            tools={<VerificationStatus status={submission.status} />}
        >
            <ProfileErrors />
            <div className="flex flex-wrap gap-x-5 gap-y-2 rounded-xl border bg-card px-4 py-3 text-sm">
                <strong>
                    {t(kinds[submission.kind])} · {t('revision')}{' '}
                    {format.number(submission.revision)}
                </strong>
                <Timestamp value={submission.submitted_at} />
            </div>
            {'qualifications' in snapshot ? (
                <>
                    <h2 className="workspace-heading">
                        <bdi>{snapshot.headline}</bdi>
                    </h2>
                    <p dir="auto" className="max-w-prose whitespace-pre-wrap">
                        {snapshot.biography}
                    </p>
                    <div className="flex flex-wrap gap-4">
                        <Areas data={snapshot} />
                        <Rate data={snapshot} />
                    </div>
                    <TutorDetails data={snapshot} />
                    <Section id="pr-evidence" title={t('prEvidence')}>
                        {canViewEvidence ? (
                            <>
                                {props.canDecide && <p>{t('prInspect')}</p>}
                                <ul>
                                    {snapshot.qualifications.map((q, i) => (
                                        <li key={i}>
                                            {q.evidence_uuid ? (
                                                <a
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="action-link inline-flex min-h-11 items-center gap-2"
                                                    data-test="open-evidence"
                                                    href={
                                                        '/staff/verifications/' +
                                                        submission.id +
                                                        '/evidence/' +
                                                        q.evidence_uuid
                                                    }
                                                >
                                                    <FileText
                                                        className="size-5 shrink-0"
                                                        aria-hidden
                                                    />
                                                    {t('prOpenEvidence')} ·{' '}
                                                    <bdi>{q.title}</bdi>
                                                </a>
                                            ) : (
                                                t('unavailable')
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </>
                        ) : (
                            <p>{t('eventReviewDenied')}</p>
                        )}
                    </Section>
                </>
            ) : (
                <p dir="auto" className="max-w-prose whitespace-pre-wrap">
                    {snapshot.introduction}
                </p>
            )}
            <Decision key={submission.id} {...props} />
            <SubmissionHistory items={history} />
            <Link
                href="/staff/verifications"
                className="action-link inline-block py-3"
            >
                {t('prVerifications')}
            </Link>
        </Frame>
    );
}
