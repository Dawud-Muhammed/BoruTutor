import { useCommunication } from '@/hooks/use-communication';
import { index as messages } from '@/routes/messages';
import { MessagesSquare } from 'lucide-react';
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
            <Link
                href={messages.url()}
                className="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-4 hover:bg-secondary"
            >
                <MessagesSquare
                    aria-hidden
                    className="size-5 shrink-0 text-link"
                />
                <span className="workspace-heading text-link">
                    {t('msgTitle')}
                </span>
                <span className="text-sm">
                    {t('msgUnread', { count: unreadMessages })}
                </span>
                <ArrowUpRight
                    aria-hidden
                    className="ms-auto size-5 shrink-0 text-link"
                />
            </Link>
            {bookings && (
                <section
                    aria-labelledby="booking-heading"
                    className="rounded-xl border bg-card p-4"
                >
                    <h2 id="booking-heading" className="workspace-heading">
                        <Link
                            href={bookingIndex.url()}
                            className="action-link inline-flex min-h-11 items-center gap-1"
                        >
                            {t('bkTitle')}
                            <ArrowUpRight
                                aria-hidden
                                className="size-5 shrink-0"
                            />
                        </Link>
                    </h2>
                    <ul
                        className="flex flex-wrap gap-x-5 gap-y-2 text-sm"
                        data-test="booking-counts"
                    >
                        <li>
                            {t('bkUpcoming')} ·{' '}
                            {format.number(bookings.upcoming)}
                        </li>
                        <li>
                            {t('bkReserved')} ·{' '}
                            {format.number(bookings.reserved)}
                        </li>
                        <li>
                            {t('bkPending')} · {format.number(bookings.pending)}
                        </li>
                    </ul>
                </section>
            )}
            {Object.keys(agreements).length > 0 && (
                <section
                    aria-labelledby="agreement-heading"
                    className="rounded-xl border bg-card p-4 wrap-anywhere"
                >
                    <h2 id="agreement-heading" className="workspace-heading">
                        <Link
                            href="/agreements"
                            className="action-link inline-flex min-h-11 items-center gap-1"
                        >
                            {t('agTitle')}
                            <ArrowUpRight
                                aria-hidden
                                className="size-5 shrink-0"
                            />
                        </Link>
                    </h2>
                    <ul
                        data-test="agreement-counts"
                        className="flex flex-wrap gap-x-5 gap-y-2 text-sm"
                    >
                        {(
                            Object.keys(
                                agreementStates,
                            ) as (keyof typeof agreementStates)[]
                        ).map((status) =>
                            agreements[status] ? (
                                <li key={status}>
                                    {t(agreementStates[status])} ·{' '}
                                    {format.number(agreements[status])}
                                </li>
                            ) : null,
                        )}
                    </ul>
                </section>
            )}
            <section
                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                aria-labelledby="request-heading"
            >
                <div className="min-w-0">
                    <h2 id="request-heading" className="workspace-heading">
                        <Link
                            className="action-link inline-flex min-h-11 items-center"
                            href={requestsIndex.url()}
                        >
                            {t('rqTitle')}{' '}
                            <ArrowUpRight
                                aria-hidden
                                className="ms-1 size-5 shrink-0"
                            />
                        </Link>
                    </h2>
                    <ul
                        data-test="request-counts"
                        className="flex flex-wrap gap-x-5 gap-y-2 text-sm"
                    >
                        <li>
                            {t('prDraft')} · {format.number(requests.drafts)}
                        </li>
                        <li>
                            {t('rqOpen')} · {format.number(requests.open)}
                        </li>
                        <li>
                            {t('rqInbox')} · {format.number(requests.incoming)}
                        </li>
                    </ul>
                </div>
                <Link
                    className="action-link inline-flex min-h-11 items-center rounded-lg border px-4"
                    href={createRequest.url()}
                >
                    {t('rqCreate')}
                </Link>
            </section>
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
                            className="space-y-3 rounded-xl border bg-card p-5 shadow-xs"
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
            <div className="divide-y rounded-xl border bg-card shadow-xs">
                {links.map(({ key, title, href, icon: Icon, hint }) => (
                    <Link
                        key={href.url}
                        href={href}
                        className="flex items-start gap-3 p-4 transition-colors first:rounded-t-xl last:rounded-b-xl hover:bg-secondary sm:gap-5 sm:p-6"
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
