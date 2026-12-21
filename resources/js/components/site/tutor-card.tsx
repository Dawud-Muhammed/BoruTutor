import { Link } from '@inertiajs/react';
import { ArrowRight, BadgeCheck, Bookmark, MapPin, Star } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';

export type TutorSummary = {
    name: string;
    portrait: string;
    subject: LabelKey;
    verified: boolean;
    grade?: string;
    support?: string;
    rating?: number;
    location?: string;
    online?: boolean;
    priceSantim: number;
    unit: LabelKey;
    profileUrl?: string;
    bookmark?: { saved: boolean; url: string };
};

export default function TutorCard({ tutor }: { tutor: TutorSummary }) {
    const { t, format } = useLanguage();
    const {
        name,
        portrait,
        verified,
        subject,
        rating,
        location,
        online,
        grade,
        support,
        priceSantim,
        unit,
        profileUrl,
        bookmark,
    } = tutor;
    return (
        <article className="tutor-card" data-test="tutor-card">
            <div className="tutor-info">
                <img
                    loading="lazy"
                    width="150"
                    height="166"
                    src={portrait}
                    alt=""
                />
                <div className="min-w-0">
                    <div className="flex items-start justify-between">
                        <h3>
                            {name}
                            {verified && (
                                <BadgeCheck
                                    aria-label={t('siteVerified')}
                                    role="img"
                                    className="ml-1 inline size-[1em] fill-primary text-primary-foreground"
                                />
                            )}
                        </h3>
                        {bookmark && (
                            <Link
                                as="button"
                                method="post"
                                href={bookmark.url}
                                aria-label={t('siteBookmark')}
                                aria-pressed={bookmark.saved}
                                className="shrink-0 p-0.5"
                            >
                                <Bookmark
                                    className="size-[1.35em]"
                                    fill={
                                        bookmark.saved ? 'currentColor' : 'none'
                                    }
                                    aria-hidden
                                />
                            </Link>
                        )}
                    </div>
                    <div>
                        {t(
                            subject === 'subjectEnglish'
                                ? 'teachEnglish'
                                : subject,
                        )}{' '}
                        {grade}
                    </div>
                    <div className="tutor-meta">
                        {rating !== undefined && rating > 0 && (
                            <strong className="text-warning inline-flex items-center gap-1">
                                <Star
                                    aria-hidden
                                    className="size-[1.1em] fill-current"
                                />
                                <span aria-hidden>{format.number(rating)}</span>
                                <span className="sr-only">
                                    {t('siteRating', {
                                        rating: format.number(rating),
                                    })}
                                </span>
                            </strong>
                        )}
                        {(online || location) && (
                            <span className="inline-flex items-center gap-1">
                                <MapPin
                                    className="size-[1em] shrink-0"
                                    aria-hidden
                                />
                                {online ? t('siteOnline') : location}
                            </span>
                        )}
                    </div>
                    {support && <p>{support}</p>}
                    <div>
                        <strong className="tutor-price">
                            {priceSantim % 100 === 0
                                ? format.number(priceSantim / 100) + ' ETB'
                                : format.etb(priceSantim)}
                        </strong>{' '}
                        / {t(unit)}
                    </div>
                </div>
            </div>
            {profileUrl && (
                <Link
                    href={profileUrl}
                    className="tutor-profile"
                    aria-label={t('siteProfile') + ' · ' + name}
                >
                    {t('siteProfile')} <ArrowRight aria-hidden />
                </Link>
            )}
        </article>
    );
}
