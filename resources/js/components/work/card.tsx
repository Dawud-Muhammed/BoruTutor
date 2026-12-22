import { Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    FileText,
    GraduationCap,
    MapPin,
    Monitor,
    UsersRound,
} from 'lucide-react';
import { AvailabilitySummary } from '@/components/requests/availability';
import Bookmark from '@/components/discovery/bookmark';
import { useLanguage } from '@/hooks/use-language';
import { languages } from '@/lib/translations';
import { index as proposals } from '@/routes/offers';
import { tutor } from '@/routes/profile';
import { show as manageRequest } from '@/routes/requests';
import { signIn } from '@/routes/work';
import type { RequestCard } from '@/types/work';
import { WorkLink } from './work-link';
import '../../../css/discovery.css';
import '../../../css/work.css';

type Props = { item: RequestCard };
export const arrangements = {
    individual: 'workSingle',
    family: 'workFamily',
    group: 'workGroup',
} as const;
export function Byline({ item }: Props) {
    const { t } = useLanguage();
    const Icon = item.guardian ? UsersRound : GraduationCap;
    return (
        <div className="work-top">
            <span
                className={item.guardian ? 'work-badge guardian' : 'work-badge'}
            >
                <Icon aria-hidden />
                {t(item.guardian ? 'guardian' : 'student')}
            </span>
            <Bookmark
                work
                name={item.title}
                publicId={item.publicId}
                initial={item.saved}
            />
        </div>
    );
}
export function Budget({ item }: Props) {
    const { t, locale, format } = useLanguage();
    const money = new Intl.NumberFormat([languages[locale].region, 'en-ET'], {
        maximumFractionDigits: 2,
    });
    const etb = (value: string) =>
        money.format(value as Intl.StringNumericLiteral) + ' ETB';
    const unit = {
        hour: 'workHour',
        week: 'workWeek',
        month: 'workMonth',
        session: 'workFixed',
    } as const;
    return (
        <div className="work-budget">
            {item.each && (
                <p className="text-sm">
                    {t('workEach')} · {etb(item.each)} ×{' '}
                    {format.number(item.count)} =
                </p>
            )}
            <strong>{etb(item.total)}</strong> {t(unit[item.unit])}
        </div>
    );
}
export function Proposals({ item }: Props) {
    const { t } = useLanguage();
    return (
        <span>
            <FileText aria-hidden />
            {item.proposalCount === 1
                ? t('workProposal')
                : t('workProposals', {
                      count: item.proposalCount,
                  })}
        </span>
    );
}

export function NextStep({
    item,
    detail = false,
    canApply = false,
}: Props & { detail?: boolean; canApply?: boolean }) {
    const { t } = useLanguage();
    const { auth, workspace } = usePage().props;
    const id = item.publicId;
    const manage = item.customer || item.creator;
    const applicant = !item.applied && !manage;
    if (!detail && applicant) {
        return (
            <WorkLink id={id} data-test="work-send">
                {t(
                    !auth.user || workspace?.category === 'member'
                        ? 'workSend'
                        : 'workView',
                )}
                <ArrowRight aria-hidden />
            </WorkLink>
        );
    }
    if (auth.user && applicant && !canApply)
        return (
            <div className="max-w-md">
                <p>{t('workEligibility')}</p>
                {workspace?.category === 'member' && workspace.ready && (
                    <Link href={tutor.url()} className="site-link">
                        {t('prTutor')} <ArrowRight aria-hidden />
                    </Link>
                )}
            </div>
        );
    const href = manage
        ? manageRequest.url(id)
        : auth.user
          ? proposals.url(id)
          : signIn.url(id);
    const label =
        manage || item.applied
            ? t(manage ? 'workMine' : 'workManage')
            : t(auth.user ? 'workSend' : 'workLogin');
    return (
        <Link
            href={href}
            className={detail ? 'find-primary' : undefined}
            data-test="work-send"
        >
            {label}
            <ArrowRight aria-hidden />
        </Link>
    );
}

export default function Card({
    item,
    heading: Heading = 'h3',
}: Props & { heading?: 'h2' | 'h3' }) {
    const { t } = useLanguage();
    const Icon = item.area ? MapPin : Monitor;
    const pairs = item.pairs.map(
        ({ subject, grade }) => t(grade) + ' ' + t(subject),
    );
    const title = pairs.length === 1 ? pairs[0] : item.title;
    return (
        <article data-test="work-card" className="find-card work-card">
            <Byline item={item} />
            <Heading>
                <WorkLink data-test="work-detail" id={item.publicId}>
                    <bdi>{title}</bdi>
                </WorkLink>
            </Heading>
            <p dir="auto" className="work-brief">
                {item.brief}
            </p>
            <p className="work-place">
                <Icon aria-hidden />
                <span>
                    {item.area ? t(item.area) : t('siteOnline')} ·{' '}
                    {item.count > 1
                        ? t('workMany', { count: item.count })
                        : t(item.area ? 'findInPerson' : 'workSingle')}
                </span>
                {item.area && item.count > 1 && (
                    <span className="sr-only">{t('findInPerson')}</span>
                )}
            </p>
            <p className="work-place work-availability">
                <CalendarDays aria-hidden />
                <AvailabilitySummary availability={item.availability} compact />
            </p>
            <Budget item={item} />
            <div className="find-footer">
                <Proposals item={item} />
                <NextStep item={item} />
            </div>
        </article>
    );
}
