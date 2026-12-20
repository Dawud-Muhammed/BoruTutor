import ProfileAvatar from '@/components/photo/profile-avatar';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    BadgeCheck,
    KeyRound,
    ShieldCheck,
    Smartphone,
} from 'lucide-react';
import InputError from '@/components/input-error';
import SharedLandscape from '@/components/shared/book-landscape';
import SubmitButton from '@/components/shared/submit-button';
import { useSettingsLinks } from '@/hooks/use-settings-links';
import { useLanguage } from '@/hooks/use-language';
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
    security,
}: {
    security: { google: boolean; twoFactor: boolean; passkeys: number };
}) {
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
