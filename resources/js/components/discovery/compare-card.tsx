import { ProfileLink } from './profile-link';
import { BadgeCheck } from 'lucide-react';
import { Avatar, AvatarImage, AvatarFallback } from '@/components/ui/avatar';
import {
    gradesBySubject,
    units,
    weekdays,
} from '@/components/profiles/lessons';
import { useInitials } from '@/hooks/use-initials';
import { useLanguage } from '@/hooks/use-language';
import type { TutorSummary } from '@/types/discovery';
import type { LabelKey } from '@/types/workspace';
import Bookmark from './bookmark';

export default function CompareCard({
    tutor,
    remove,
}: {
    tutor: TutorSummary;
    remove: () => void;
}) {
    const { t, format } = useLanguage();
    const initials = useInitials();
    return (
        <article
            data-test="compare-card"
            className="min-w-0 space-y-3 rounded-xl border p-3 wrap-anywhere"
        >
            <div className="flex flex-wrap items-center justify-between gap-1">
                <Avatar className="size-16 rounded-xl">
                    <AvatarImage src={tutor.portrait ?? undefined} alt="" />
                    <AvatarFallback>
                        {initials(tutor.display_name)}
                    </AvatarFallback>
                </Avatar>
                <Bookmark
                    name={tutor.display_name}
                    publicId={tutor.publicId}
                    initial={tutor.saved}
                />
            </div>
            <h3 className="text-lg font-bold">
                <bdi>{tutor.display_name}</bdi>{' '}
                <BadgeCheck
                    className="inline text-link"
                    role="img"
                    aria-label={t('siteVerified')}
                />
            </h3>
            <p className="font-bold">
                {format.etb(Number(tutor.rate.replace('.', '')))} ·{' '}
                {t(units[tutor.unit])}
            </p>
            <div className="grid gap-1">
                <ProfileLink
                    className="action-link inline-flex min-h-11 items-center"
                    publicId={tutor.publicId}
                >
                    {t('siteProfile')}
                </ProfileLink>
                <button
                    type="button"
                    className="min-h-11 text-start text-sm font-semibold underline"
                    onClick={remove}
                    data-test="compare-remove"
                >
                    {t('compareRemove')}
                </button>
            </div>
            <TutorDetails tutor={tutor} />
        </article>
    );
}

export function TutorDetails({ tutor }: { tutor: TutorSummary }) {
    const { t, format } = useLanguage();
    const tags = (items: LabelKey[]) => items.map((key) => t(key)).join(' · ');
    const details: [LabelKey, string[]][] = [
        [
            'prSubjects',
            [...gradesBySubject(tutor.pairs)].map(
                ([subject, grades]) => t(subject) + ' · ' + tags(grades),
            ),
        ],
        ['prLanguages', [tags(tutor.teaching_language)]],
        ['prFormats', [tags(tutor.format)]],
        [
            'mapArea',
            [
                tags(tutor.area),
                ...(tutor.place && !tutor.area.includes(tutor.place)
                    ? [t(tutor.place)]
                    : []),
                ...(tutor.distance
                    ? ['≈ ' + format.number(tutor.distance) + ' ' + t('findKm')]
                    : []),
            ],
        ],
        ['prMethods', [tags(tutor.method)]],
        ['siteInclusion', tutor.accommodation.map((key) => t(key))],
        [
            'prAvailability',
            tutor.availability.map(
                (s) =>
                    t(weekdays[s.day - 1]) +
                    ' ' +
                    s.start +
                    '–' +
                    s.end +
                    ' · ' +
                    t(s.format),
            ),
        ],
        [
            'qualifications',
            tutor.qualifications.map((q) =>
                [q.title, q.institution, q.field, q.completed_on]
                    .filter(Boolean)
                    .join(' · '),
            ),
        ],
        [
            'prExperience',
            tutor.experience.map((x) =>
                [x.title, x.starts_on, x.ends_on, x.description]
                    .filter(Boolean)
                    .join(' · '),
            ),
        ],
    ];
    return (
        <dl className="divide-y">
            {details.map(([key, items]) => (
                <div className="py-2" key={key}>
                    <dt className="font-semibold">{t(key)}</dt>
                    <dd className="text-sm leading-relaxed">
                        {items.length
                            ? items.map((line, i) => (
                                  <div key={i}>
                                      <bdi>{line}</bdi>
                                  </div>
                              ))
                            : '—'}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
