import { useCommunication } from '@/hooks/use-communication';
import { index as messages } from '@/routes/messages';
import {
    CalendarDays,
    ClipboardList,
    FileSignature,
    MessagesSquare,
    Plus,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { index as bookingIndex } from '@/routes/bookings';
import { states as agreementStates } from '@/components/agreements/types';
import ParticipationOverview, {
    type ParticipationSummary,
} from '@/components/participation/overview';
import ProfileAvatar from '@/components/photo/profile-avatar';
import { VerificationStatus } from '@/components/profiles/history';
import type { ProfileSummary } from '@/types/profiles';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    BadgeCheck,
    GraduationCap,
    IdCard,
    KeyRound,
    ShieldCheck,
    Smartphone,
} from 'lucide-react';
import InputError from '@/components/input-error';
import SharedLandscape from '@/components/shared/book-landscape';
import SubmitButton from '@/components/shared/submit-button';
import { useSettingsLinks } from '@/hooks/use-settings-links';
import { useLanguage } from '@/hooks/use-language';
import {
    create as createRequest,
    index as requestsIndex,
} from '@/routes/requests';
import { activity } from '@/routes/workspace';
import { languages } from '@/lib/translations';

function ActivityPicker() {
    const { workspace } = usePage().props;
    const { t } = useLanguage();
    if (!workspace || workspace.activities.length < 2) return null;
    return (
        <Form
            key={workspace.version}
            action={activity()}
            method="post"
            options={{ preserveState: false, replace: true }}
            className="flex flex-wrap items-center gap-3"
        >
            {({ errors }) => (
                <>
                    <label htmlFor="activity" className="font-semibold">
                        {t('activity')}
                    </label>
                    <select
                        id="activity"
                        name="activity"
                        className="workspace-input w-auto"
                        defaultValue={workspace.activity ?? undefined}
                        aria-invalid={!!errors.activity}
                        aria-describedby={
                            errors.activity ? 'activity-error' : undefined
                        }
                    >
                        {workspace.activities.map((activity) => (
                            <option value={activity} key={activity}>
                                {t(activity)}
                            </option>
                        ))}
                    </select>
                    <SubmitButton>{t('confirmAction')}</SubmitButton>
                    <InputError
                        field="activity"
                        id="activity-error"
                        message={errors.activity}
                    />
                    <InputError field="form" message={errors.form} />
                </>
            )}
        </Form>
    );
}

function ActivityRow({
    id,
    href,
    title,
    icon: Icon,
    counts,
}: {
    id: string;
    href: string;
    title: string;
    icon: LucideIcon;
    counts: { label: string; count?: number; action?: boolean }[];
}) {
    const { format } = useLanguage();
    return (
        <section className="workspace-row" aria-labelledby={id + '-heading'}>
            <span className="workspace-row-icon mt-1">
                <Icon aria-hidden className="size-5" />
            </span>
            <div className="min-w-0 flex-1">
                <h2 className="workspace-heading" id={id + '-heading'}>
                    <Link
                        className="action-link inline-flex min-h-11 items-center gap-1"
                        href={href}
                    >
                        {title}
                        <ArrowUpRight aria-hidden className="size-4 shrink-0" />
                    </Link>
                </h2>
                <ul data-test={id + '-counts'} className="workspace-counts">
                    {counts.map(({ label, count, action }) => (
                        <li key={label} data-action={!!count && !!action}>
                            {label} <strong>{format.number(count ?? 0)}</strong>
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}

export default function Dashboard({
    bookings,
    agreements,
    security,
    profileSummary,
    participation,
    requests,
}: {
    bookings?: { upcoming: number; pending: number; reserved: number };
    agreements: Partial<Record<keyof typeof agreementStates, number>>;
    requests: { drafts: number; open: number; incoming: number };
    security: { google: boolean; twoFactor: boolean; passkeys: number };
    profileSummary?: ProfileSummary;
    participation: ParticipationSummary;
}) {
    const { unreadMessages } = useCommunication();
    const { t, locale, format } = useLanguage();
    const { auth } = usePage().props;
    const links = useSettingsLinks();
    const methods = [
        {
            title: t('twoFactor'),
            value: security.twoFactor ? t('enabled') : t('enable'),
            icon: ShieldCheck,
        },
        {
            title: t('passkeys'),
            value: format.number(security.passkeys),
            icon: KeyRound,
        },
        {
            title: t('googleTitle'),
            value: security.google ? t('enabled') : t('googleConnect'),
            icon: Smartphone,
        },
    ];
    return (
        <div className="workspace-page max-w-6xl">
            <Head title={t('account')} />
            <ActivityPicker />
            <div className="flex flex-wrap items-center justify-between gap-4">
                <ProfileAvatar className="size-16 text-xl" />
                <div className="min-w-0 flex-1 basis-48 space-y-2">
                    <p className="text-sm font-semibold text-link">
                        {t('account')}
                    </p>
                    <h1 className="page-title">{auth.user?.name}</h1>
                    {auth.user?.mobile_verified && (
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <bdi>{auth.user.mobile}</bdi>
                            <span className="inline-flex items-center gap-1 font-medium text-success">
                                <BadgeCheck className="size-4 shrink-0" />
                                {t('verified')}
                            </span>
                        </div>
                    )}
                </div>
                <SharedLandscape className="hidden w-44 shrink-0 xl:block" />
            </div>
            <div className="flex flex-wrap items-center gap-3">
                <Button asChild>
                    <Link href={createRequest.url()}>
                        <Plus />
                        {t('rqCreate')}
                    </Link>
                </Button>
                {profileSummary?.eligible && (
                    <Button asChild variant="outline">
                        <Link href="/find-work">
                            {t('jobsFind')}
                            <ArrowUpRight />
                        </Link>
                    </Button>
                )}
                <Link
                    href={messages.url()}
                    className="motion-card workspace-surface inline-flex min-h-11 flex-wrap items-center gap-2 px-4 py-2 text-sm font-semibold sm:ms-auto"
                >
                    <MessagesSquare
                        className="size-5 shrink-0 text-link"
                        aria-hidden
                    />
                    {t('msgTitle')}
                    <span className="font-medium text-muted-foreground">
                        {t('msgUnread', { count: unreadMessages })}
                    </span>
                </Link>
            </div>
            <div className="workspace-surface divide-y">
                {bookings && (
                    <ActivityRow
                        id="booking"
                        href={bookingIndex.url()}
                        title={t('bkTitle')}
                        icon={CalendarDays}
                        counts={[
                            {
                                label: t('bkPending'),
                                count: bookings.pending,
                                action: true,
                            },
                            {
                                label: t('bkUpcoming'),
                                count: bookings.upcoming,
                            },
                            {
                                label: t('bkReserved'),
                                count: bookings.reserved,
                            },
                        ]}
                    />
                )}
                {Object.keys(agreements).length > 0 && (
                    <ActivityRow
                        id="agreement"
                        href="/agreements"
                        title={t('agTitle')}
                        icon={FileSignature}
                        counts={(
                            Object.keys(
                                agreementStates,
                            ) as (keyof typeof agreementStates)[]
                        )
                            .filter((status) => agreements[status])
                            .map((status) => ({
                                label: t(agreementStates[status]),
                                count: agreements[status],
                                action: [
                                    'review',
                                    'prepare',
                                    'changes',
                                ].includes(status),
                            }))
                            .sort(
                                (a, b) => Number(b.action) - Number(a.action),
                            )}
                    />
                )}
                <ActivityRow
                    id="request"
                    href={requestsIndex.url()}
                    title={t('rqTitle')}
                    icon={ClipboardList}
                    counts={[
                        {
                            label: t('rqInbox'),
                            count: requests.incoming,
                            action: true,
                        },
                        { label: t('rqOpen'), count: requests.open },
                        { label: t('prDraft'), count: requests.drafts },
                    ]}
                />
            </div>
            <ParticipationOverview summary={participation} />
            {profileSummary && (
                <div className="grid gap-4 sm:grid-cols-2">
                    {(
                        [
                            [
                                'basic',
                                '/profile',
                                IdCard,
                                profileSummary.exists ? 'prEdit' : 'prComplete',
                            ],
                            [
                                'tutor',
                                '/profile/tutor',
                                GraduationCap,
                                profileSummary.tutor === 'draft'
                                    ? 'prBecome'
                                    : 'prTutor',
                            ],
                        ] as const
                    ).map(([kind, url, Icon, key]) => (
                        <section
                            key={kind}
                            className="workspace-surface space-y-3 p-[var(--surface-gap)]"
                        >
                            <h2 className="workspace-heading">
                                <Link
                                    href={url}
                                    className="flex min-h-11 items-center gap-3 text-link hover:underline"
                                >
                                    <Icon
                                        aria-hidden
                                        className="size-6 shrink-0"
                                    />
                                    {t(key)}
                                </Link>
                            </h2>
                            <VerificationStatus status={profileSummary[kind]} />
                            {profileSummary[kind] !== 'draft' && (
                                <a
                                    className="action-link block py-2"
                                    href={url + '#pr-history'}
                                >
                                    {t('prHistory')}
                                </a>
                            )}
                            {kind === 'tutor' && profileSummary.exists && (
                                <a
                                    className="action-link block py-2"
                                    href={url + '#pr-qualifications'}
                                >
                                    {t('prQualifications')}
                                </a>
                            )}
                            {kind === 'tutor' && profileSummary.eligible && (
                                <div>
                                    <p className="text-sm">
                                        {t(
                                            profileSummary.published
                                                ? 'prPublished'
                                                : 'prHidden',
                                        )}
                                    </p>
                                    <Link
                                        className="action-link inline-block py-2"
                                        href="/profile/preview"
                                    >
                                        {t('prPreview')}
                                    </Link>
                                </div>
                            )}
                        </section>
                    ))}
                </div>
            )}
            <div className="workspace-surface divide-y">
                {links.map(({ key, title, href, icon: Icon, hint }) => (
                    <Link
                        key={href.url}
                        href={href}
                        className="motion-select flex items-start gap-3 p-4 first:rounded-t-xl last:rounded-b-xl hover:bg-secondary sm:gap-5 sm:p-6"
                    >
                        <span className="hidden rounded-lg bg-secondary p-3 text-link sm:inline-flex">
                            <Icon className="size-6" />
                        </span>
                        <div className="min-w-0 flex-1 space-y-1.5">
                            <h2 className="text-lg font-semibold">{title}</h2>
                            <p className="text-sm leading-relaxed text-muted-foreground">
                                {hint}
                            </p>
                            {key === 'security' && (
                                <dl className="mt-4 flex flex-wrap gap-x-6 gap-y-3 text-sm">
                                    {methods.map(
                                        ({ title, value, icon: Method }) => (
                                            <div key={title}>
                                                <dt className="flex items-center gap-2 text-muted-foreground">
                                                    <Method className="size-4 shrink-0" />
                                                    {title}
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {value}
                                                </dd>
                                            </div>
                                        ),
                                    )}
                                </dl>
                            )}
                            {key === 'appearance' && (
                                <div
                                    className="mt-3 text-sm font-semibold"
                                    lang={locale}
                                >
                                    {languages[locale].native}
                                </div>
                            )}
                        </div>
                        <ArrowUpRight className="mt-1 size-5 shrink-0 text-link" />
                    </Link>
                ))}
            </div>
        </div>
    );
}
