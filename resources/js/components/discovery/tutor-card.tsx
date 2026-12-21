import { ProfileLink } from './profile-link';
import {
    ArrowRight,
    BadgeCheck,
    Languages,
    MapPin,
    Video,
    GraduationCap,
} from 'lucide-react';
import { Avatar, AvatarImage, AvatarFallback } from '@/components/ui/avatar';
import { units } from '@/components/profiles/lessons';
import { useInitials } from '@/hooks/use-initials';
import { useLanguage } from '@/hooks/use-language';
import type { TutorSummary } from '@/types/discovery';
import Bookmark from './bookmark';
import { ComparePick } from './compare';
import '../../../css/discovery.css';

type Props = {
    tutor: TutorSummary;
    heading?: 'h2' | 'h3';
    ids?: string[];
    toggle?: (id: string) => void;
};

export default function TutorCard({
    tutor,
    ids,
    toggle,
    heading: Heading = 'h3',
}: Props) {
    const { t, format } = useLanguage();
    const initials = useInitials();
    const pair = tutor.pairs[0];
    const nearby = tutor.format.includes('formatInPerson');
    const area =
        tutor.place ?? tutor.area.find((key) => key !== 'areaNationwide');
    const location = nearby && area ? t(area) : null;
    const money = Number(tutor.rate.replace('.', ''));
    const name = tutor.display_name;
    return (
        <article className="find-card" data-test="find-card">
            <div className="find-details">
                <Avatar aria-hidden className="find-photo">
                    {tutor.portrait && (
                        <AvatarImage
                            className="object-cover"
                            loading="lazy"
                            src={tutor.portrait}
                            alt=""
                        />
                    )}
                    <AvatarFallback className="rounded-xl bg-secondary text-3xl font-bold text-link">
                        {initials(name)}
                    </AvatarFallback>
                </Avatar>
                <div className="find-summary">
                    <Heading>
                        <bdi>{name}</bdi>
                        {tutor.verified && (
                            <BadgeCheck
                                className="find-badge"
                                role="img"
                                aria-label={t('siteVerified')}
                            />
                        )}
                    </Heading>
                    {pair && (
                        <p className="find-pairing">
                            {t(pair.subject)} · {t(pair.grade)}
                        </p>
                    )}
                    {nearby && location && (
                        <p>
                            <MapPin aria-hidden />
                            {location}
                            {tutor.distance != null &&
                                ' · ≈' +
                                    format.number(tutor.distance) +
                                    ' ' +
                                    t('findKm')}
                        </p>
                    )}
                    <p>
                        <Languages aria-hidden />
                        <span>
                            <span className="sr-only">{t('prLanguages')} </span>
                            {tutor.teaching_language
                                .map((key) => t(key))
                                .join(', ')}
                        </span>
                    </p>
                    <p>
                        {nearby ? (
                            <GraduationCap aria-hidden />
                        ) : (
                            <Video aria-hidden />
                        )}
                        {tutor.format
                            .map((key) =>
                                t(
                                    key === 'formatOnline'
                                        ? 'siteOnline'
                                        : 'findInPerson',
                                ),
                            )
                            .join(' · ')}
                    </p>
                </div>
                <div className="find-save">
                    <Bookmark
                        name={name}
                        publicId={tutor.publicId}
                        initial={tutor.saved}
                    />
                </div>
            </div>
            {ids && toggle && (
                <ComparePick
                    name={name}
                    id={tutor.publicId}
                    ids={ids}
                    toggle={toggle}
                />
            )}
            <div className="find-footer">
                <div className="find-rate">
                    <strong>
                        {money % 100 === 0
                            ? format.number(money / 100) + ' ETB'
                            : format.etb(money)}
                    </strong>
                    <span>{t(units[tutor.unit])}</span>
                </div>
                <ProfileLink
                    publicId={tutor.publicId}
                    className="find-primary"
                    data-test="find-profile"
                    aria-label={t('siteProfile') + ' · ' + name}
                >
                    {t('siteProfile')}
                    <ArrowRight aria-hidden />
                </ProfileLink>
            </div>
        </article>
    );
}
