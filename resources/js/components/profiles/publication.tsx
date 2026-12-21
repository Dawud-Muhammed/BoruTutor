import { Link, usePage } from '@inertiajs/react';
import { Eye, EyeOff, ExternalLink } from 'lucide-react';
import ProfilePhoto from '@/components/photo/profile-photo';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { Profile } from '@/types/profiles';
import { ConfirmProfile } from './actions';
import { Section } from './fields';
import { Missing } from './history';

type Props = { profile: Profile; disabled: boolean };

export function Portrait({ profile, disabled }: Props) {
    const {
        auth: { user },
    } = usePage().props;
    const { t } = useLanguage();
    if (!user) return null;
    const allowed =
        user.photo && user.photoRevision === profile.portrait_revision;
    const name = allowed ? 'prHidePhoto' : 'prAllowPhoto';
    return (
        <div id="pr-portrait" tabIndex={-1}>
            <ProfilePhoto user={user}>
                {user.photo && (
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <p className="flex items-center gap-2 text-sm font-semibold">
                            {allowed && profile.published ? (
                                <Eye
                                    aria-hidden
                                    className="size-5 shrink-0 text-link"
                                />
                            ) : (
                                <EyeOff
                                    aria-hidden
                                    className="size-5 shrink-0"
                                />
                            )}
                            <span>
                                {t('prPortrait')} ·{' '}
                                {t(
                                    allowed && profile.published
                                        ? 'prPublished'
                                        : 'prHidden',
                                )}
                            </span>
                        </p>
                        {profile.version > 0 && (
                            <ConfirmProfile
                                disabled={disabled}
                                url="/profile/portrait"
                                test={
                                    allowed ? 'hide-portrait' : 'allow-portrait'
                                }
                                label={t(name)}
                                hint={t('prPhotoHint')}
                                danger={!!allowed}
                                payload={{
                                    version: profile.version,
                                    revision: allowed
                                        ? null
                                        : user.photoRevision,
                                }}
                            >
                                <strong>
                                    {t('prTutor')} ·{' '}
                                    {t(
                                        profile.published
                                            ? 'prPublished'
                                            : 'prHidden',
                                    )}
                                </strong>
                            </ConfirmProfile>
                        )}
                    </div>
                )}
            </ProfilePhoto>
        </div>
    );
}

export function Publication({
    profile,
    disabled,
    missing,
}: Props & { missing: string[] }) {
    const { t } = useLanguage();
    const { published, version, publicId } = profile;
    return (
        <Section id="pr-public" title={t('prPublic')}>
            <p role="status" className="font-semibold text-link">
                {t(published ? 'prPublished' : 'prHidden')}
            </p>
            {!published && missing.length > 0 && (
                <Missing fields={missing} kind="tutor" />
            )}
            <div className="flex flex-wrap gap-3">
                <Button variant="outline" asChild>
                    <Link href="/profile/preview">
                        <Eye aria-hidden />
                        {t('prPreview')}
                    </Link>
                </Button>
                <ConfirmProfile
                    url="/profile/publication"
                    test={published ? 'hide-profile' : 'publish-profile'}
                    payload={{ version, published: !published }}
                    label={t(published ? 'prWithdraw' : 'prPublish')}
                    hint={t(published ? 'prHidden' : 'prVisitors')}
                    disabled={disabled || (!published && missing.length > 0)}
                    danger={published}
                />
                {published && publicId && (
                    <Button variant="link" asChild>
                        <Link href={'/tutors/' + publicId}>
                            {t('prPublic')}
                            <ExternalLink aria-hidden />
                        </Link>
                    </Button>
                )}
            </div>
        </Section>
    );
}
