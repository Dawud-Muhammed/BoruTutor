import { Link } from '@inertiajs/react';
import { BadgeCheck, Clock3, FilePenLine, ShieldAlert } from 'lucide-react';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { ProfileKind, ProfileStatus, Submission } from '@/types/profiles';
import type { LabelKey } from '@/types/workspace';
import { cn } from '@/lib/utils';

export const statuses = {
    draft: 'prDraft',
    pending: 'prPending',
    approved: 'prApproved',
    rejected: 'prRejected',
    invalidated: 'prInvalidated',
    revoked: 'prRevoked',
} as const;
export const kinds = { basic: 'prBasic', tutor: 'prTutor' } as const;

export function VerificationStatus({ status }: { status: ProfileStatus }) {
    const { t } = useLanguage();
    const Icon =
        status === 'approved'
            ? BadgeCheck
            : status === 'pending'
              ? Clock3
              : status === 'draft'
                ? FilePenLine
                : ShieldAlert;
    return (
        <span
            data-test="verification-status"
            data-status={status}
            className={cn(
                'inline-flex max-w-full items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold',
                status === 'approved'
                    ? 'bg-muted text-success'
                    : status === 'pending'
                      ? 'bg-secondary text-link'
                      : status === 'draft'
                        ? 'bg-muted text-foreground'
                        : 'text-warning bg-muted',
            )}
        >
            <Icon aria-hidden className="size-4 shrink-0" />
            {t(statuses[status])}
        </span>
    );
}

export function currentStatus(
    history: Submission[],
    kind: ProfileKind,
): ProfileStatus {
    return history.find((entry) => entry.kind === kind)?.status ?? 'draft';
}

export function SubmissionHistory({ items }: { items: Submission[] }) {
    const { t, format } = useLanguage();
    if (!items.length) return null;
    return (
        <section className="space-y-3">
            <h2 className="workspace-heading" id="pr-history" tabIndex={-1}>
                {t('prHistory')}
            </h2>
            <ol className="divide-y rounded-xl border bg-card shadow-xs">
                {items.map((item) => (
                    <li key={item.id} className="space-y-3 p-4 sm:p-6">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h3 className="font-semibold">
                                {t(kinds[item.kind])} · {t('revision')}{' '}
                                {format.number(item.revision)}
                            </h3>
                            <VerificationStatus status={item.status} />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {t('prSubmitted')} ·{' '}
                            <Timestamp value={item.submitted_at} />
                        </p>
                        {item.decisions.map((decision) => (
                            <div
                                className="space-y-2 border-s-2 border-link ps-4"
                                key={decision.decision}
                            >
                                <div className="text-sm font-semibold">
                                    {t(statuses[decision.decision])} ·{' '}
                                    <Timestamp value={decision.decided_at} />
                                </div>
                                {decision.feedback && (
                                    <p className="whitespace-pre-wrap">
                                        <bdi>{decision.feedback}</bdi>
                                    </p>
                                )}
                                {decision.notes && (
                                    <p className="text-sm text-muted-foreground">
                                        {t('prNotes')} ·{' '}
                                        <bdi>{decision.notes}</bdi>
                                    </p>
                                )}
                            </div>
                        ))}
                    </li>
                ))}
            </ol>
        </section>
    );
}

const missingLabels: Record<string, LabelKey> = {
    display_name: 'prDisplayName',
    introduction: 'edit_description',
    headline: 'prHeadline',
    biography: 'prBio',
    rate: 'prRate',
    qualifications: 'qualifications',
    evidence: 'prEvidence',
    pairs: 'prSubjects',
    teaching_language: 'prLanguages',
    method: 'prMethods',
    format: 'prFormats',
    area: 'prArea',
    availability: 'prAvailability',
};

export function Missing({
    fields,
    kind,
}: {
    fields: string[];
    kind: ProfileKind;
}) {
    const { t } = useLanguage();
    return (
        <div className="space-y-2">
            <h3 className="font-semibold">{t('prMissing')}</h3>
            <ul className="flex flex-wrap gap-x-4">
                {fields.map((field) => (
                    <li key={field}>
                        <Button
                            asChild
                            variant="link"
                            size="sm"
                            className="px-0 text-link underline"
                        >
                            {field === 'display_name' && kind === 'tutor' ? (
                                <Link href="/profile">
                                    {t('prDisplayName')}
                                </Link>
                            ) : (
                                <a href={'#pr-' + field}>
                                    {t(missingLabels[field] ?? 'details')}
                                </a>
                            )}
                        </Button>
                    </li>
                ))}
            </ul>
        </div>
    );
}
