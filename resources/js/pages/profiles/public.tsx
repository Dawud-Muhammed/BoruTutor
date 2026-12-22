import '../../../css/discovery.css';
import { useListingLink } from '@/components/discovery/profile-link';
import Bookmark from '@/components/discovery/bookmark';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck } from 'lucide-react';
import { Areas, Rate, TutorDetails } from '@/components/profiles/details';
import Translation from '@/components/profiles/translation';
import { Avatar, AvatarImage, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { useLanguage } from '@/hooks/use-language';
import type { Opening } from '@/components/profiles/details';
import type { PublicTutor } from '@/types/profiles';

export default function Public({
    tutor,
    privatePreview,
    openings,
    hireable,
    saveable,
    saved,
}: {
    tutor: PublicTutor;
    privatePreview: boolean;
    openings?: Opening[];
    hireable?: boolean;
    saveable?: boolean;
    saved?: boolean;
}) {
    const { t } = useLanguage();
    const initials = useInitials();
    const profile = privatePreview ? undefined : tutor.publicId;
    const listing = useListingLink(profile);
    return (
        <article className="workspace-page max-w-6xl min-w-0 wrap-anywhere">
            <Head title={t(privatePreview ? 'sitePreview' : 'prTutor')} />
            {!privatePreview && (
                <Link
                    className="action-link inline-flex min-h-11 items-center gap-2"
                    href={listing.path}
                >
                    <ArrowLeft aria-hidden />
                    {t(listing.fromSaved ? 'savedTutors' : 'findTitle')}
                </Link>
            )}
            {privatePreview && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-secondary px-4 py-3">
                    <Link
                        className="action-link inline-flex min-h-11 items-center gap-2"
                        href="/profile/tutor"
                    >
                        <ArrowLeft className="size-5 shrink-0" aria-hidden />
                        {t('prEdit')}
                    </Link>
                    <strong>{t('sitePreview')}</strong>
                </div>
            )}
            <div data-test="public-tutor" className="space-y-7">
                <header className="flex flex-wrap items-center gap-5 rounded-2xl border bg-card p-5 shadow-xs sm:gap-7 sm:p-8">
                    <Avatar
                        aria-hidden
                        className="size-28 max-h-[42vw] max-w-[42vw] rounded-2xl sm:size-40"
                    >
                        {tutor.portrait && (
                            <AvatarImage
                                src={tutor.portrait}
                                alt=""
                                className="object-cover"
                            />
                        )}
                        <AvatarFallback className="rounded-2xl bg-secondary text-3xl font-bold text-link">
                            {initials(tutor.display_name)}
                        </AvatarFallback>
                    </Avatar>
                    <div className="min-w-0 flex-1 basis-64 space-y-3">
                        {tutor.verified && (
                            <p className="inline-flex items-center gap-2 text-sm font-semibold text-link">
                                <BadgeCheck
                                    aria-hidden
                                    className="size-5 shrink-0"
                                />
                                {t('siteVerified')}
                            </p>
                        )}
                        <h1
                            className="text-3xl leading-tight font-bold tracking-tight sm:text-4xl"
                            dir="auto"
                        >
                            {tutor.display_name}
                        </h1>
                        <div className="text-lg leading-relaxed font-medium">
                            <Translation
                                profile={profile}
                                revision={tutor.version}
                                field="headline"
                                text={tutor.headline}
                            />
                        </div>
                        <Areas data={tutor} />
                    </div>
                    <div className="border-warning max-w-full min-w-0 border-s-2 ps-4 text-xl">
                        <Rate data={tutor} />
                        {profile && saveable && (
                            <Bookmark
                                name={tutor.display_name}
                                publicId={profile}
                                initial={!!saved}
                            />
                        )}
                    </div>
                </header>
                {profile && hireable && (
                    <nav
                        className="flex flex-wrap gap-3"
                        aria-label={t('rqTitle')}
                    >
                        <Link
                            data-test="hire-tutor"
                            href={'/requests/create?tutor=' + profile}
                            className="find-primary"
                        >
                            {t('rqDirect')}
                        </Link>
                        <Link
                            data-test="invite-tutor"
                            href={'/requests?invite=' + profile}
                            className="action-link inline-flex min-h-11 items-center rounded-lg border px-4"
                        >
                            {t('rqInvite')}
                        </Link>
                    </nav>
                )}
                <section className="max-w-prose space-y-3">
                    <h2 className="workspace-heading">{t('prAbout')}</h2>
                    <div className="leading-relaxed whitespace-pre-wrap">
                        <Translation
                            profile={profile}
                            revision={tutor.version}
                            field="bio"
                            text={tutor.biography}
                        />
                    </div>
                </section>
                <TutorDetails data={tutor} openings={openings} />
            </div>
        </article>
    );
}
