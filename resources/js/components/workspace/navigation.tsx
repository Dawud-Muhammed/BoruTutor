import { useCommunication } from '@/hooks/use-communication';
import { index as messages } from '@/routes/messages';
import { index as bookings } from '@/routes/bookings';
import { index as family } from '@/routes/family';
import { index as groupsIndex } from '@/routes/groups';
import { index as observation } from '@/routes/observation';
import ProfileAvatar from '@/components/photo/profile-avatar';
import owner from '@/routes/owner';
import { Link, usePage } from '@inertiajs/react';
import {
    HeartHandshake,
    Bookmark,
    Search,
    Eye,
    FilePenLine,
    BriefcaseBusiness,
    BookMarked,
    Calculator,
    CalendarDays,
    ClipboardList,
    FileSignature,
    Folders,
    GraduationCap,
    History,
    MessagesSquare,
    IdCard,
    LayoutDashboard,
    ListChecks,
    PanelLeftClose,
    PanelLeftOpen,
    ShieldCheck,
    Users,
} from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import { useSettingsLinks } from '@/hooks/use-settings-links';
import { cn } from '@/lib/utils';
import { reviews } from '@/routes/staff';
import { dashboard } from '@/routes';

const ownerLinks = [
    { title: 'publicContent', url: '/owner/content', icon: FilePenLine },
    { title: 'commission', url: '/owner/commission', icon: Calculator },
    { title: 'comConditions', url: '/owner/conditions', icon: FileSignature },
    { title: 'staffAccounts', url: owner.staff.url(), icon: Users },
    { title: 'roles', url: owner.roles.url(), icon: ShieldCheck },
    { title: 'permissions', url: owner.permissions.url(), icon: ListChecks },
    { title: 'queues', url: owner.queues.url(), icon: Folders },
    { title: 'audit', url: owner.audit.url(), icon: History },
] as const;

export default function WorkspaceNavigation({
    onNavigate,
}: {
    onNavigate?: () => void;
}) {
    const { t, format } = useLanguage();
    const { unreadMessages } = useCommunication();
    const {
        props: { workspace, auth },
        url,
    } = usePage();
    const settings = useSettingsLinks();
    const [collapsed, setCollapsed] = useState(false);
    const path = url.split(/[?#]/)[0];
    const rail = useRef<HTMLDivElement>(null);
    const marker = useRef<HTMLSpanElement>(null);
    useLayoutEffect(() => {
        const nav = rail.current;
        const line = marker.current;
        if (!nav || !line) return;
        // Move only the accent. Link positions, names and focus remain stable.
        const selected = nav.querySelector<HTMLElement>(
            'a[aria-current="page"]',
        );
        line.hidden = !selected;
        if (!selected) return;
        function place() {
            if (!line || !selected) return;
            const y =
                selected.offsetTop +
                (selected.offsetHeight - line.offsetHeight) / 2;
            line.style.translate = '0 ' + y + 'px';
        }
        place();
        const observer = new ResizeObserver(place);
        observer.observe(nav);
        observer.observe(selected);
        return () => observer.disconnect();
    }, [path, collapsed, workspace?.version, t]);
    if (!workspace) return null;
    const main = [
        ...(workspace.ready
            ? [
                  {
                      title: t('overview'),
                      url: dashboard.url(),
                      icon: LayoutDashboard,
                  },
              ]
            : []),
        ...(workspace.category === 'owner' && workspace.ready
            ? ownerLinks.map((link) => ({ ...link, title: t(link.title) }))
            : []),
        ...(workspace.category === 'member' && workspace.ready
            ? [
                  {
                      title: t('msgTitle'),
                      url: messages.url(),
                      icon: MessagesSquare,
                  },
                  { title: t('findTitle'), url: '/tutors', icon: Search },
                  {
                      title: t('savedTutors'),
                      url: '/saved-tutors',
                      icon: Bookmark,
                  },
                  {
                      title: t('rqTitle'),
                      url: '/requests',
                      icon: ClipboardList,
                  },
                  {
                      title: t('bkTitle'),
                      url: bookings.url(),
                      icon: CalendarDays,
                  },
                  {
                      title: t('agTitle'),
                      url: '/agreements',
                      icon: FileSignature,
                  },
                  {
                      title: t('jobsFind'),
                      url: '/find-work',
                      icon: BriefcaseBusiness,
                  },
                  {
                      title: t('jobsSaved'),
                      url: '/saved-work',
                      icon: BookMarked,
                  },
                  { title: t('prBasic'), url: '/profile', icon: IdCard },
                  {
                      title: t('prTutor'),
                      url: '/profile/tutor',
                      icon: GraduationCap,
                  },
                  {
                      title: t('participantFamily'),
                      url: family.url(),
                      icon: HeartHandshake,
                  },
                  {
                      title: t('participantGroups'),
                      url: groupsIndex.url(),
                      icon: Users,
                  },
                  {
                      title: t('participantObservation'),
                      url: observation.url(),
                      icon: Eye,
                  },
              ]
            : []),
        ...(workspace.canVerify
            ? [
                  {
                      title: t('prVerifications'),
                      url: '/staff/verifications',
                      icon: ShieldCheck,
                  },
              ]
            : []),
        ...(workspace.canReview
            ? [
                  {
                      title: t('reviews'),
                      url: reviews.url(),
                      icon: ClipboardList,
                  },
              ]
            : []),
    ];
    const groups = [
        { title: t(workspace.category), links: main },
        {
            title: t('settings'),
            links: settings.map((item) => ({ ...item, url: item.href.url })),
        },
    ];
    return (
        <nav
            aria-label={t('sidebar')}
            className={cn(
                !onNavigate && 'hidden shrink-0 border-r bg-sidebar lg:block',
                !onNavigate && (collapsed ? 'w-20' : 'w-[min(24vw,17rem)]'),
            )}
        >
            <div
                className={cn(
                    !onNavigate &&
                        'sticky top-0 max-h-svh overflow-y-auto px-4 py-6',
                )}
            >
                <div
                    className={cn(
                        'mb-5 flex items-center gap-3 border-b pb-5',
                        collapsed ? 'justify-center' : 'px-2',
                    )}
                >
                    <ProfileAvatar />
                    {!collapsed && (
                        <bdi className="min-w-0 text-sm font-semibold">
                            {auth.user?.name}
                        </bdi>
                    )}
                </div>
                <div ref={rail} className="workspace-nav">
                    <span
                        ref={marker}
                        aria-hidden
                        className="workspace-nav-marker"
                    />
                    {groups.map(({ title, links }, index) => (
                        <div
                            key={index}
                            className="space-y-1 border-b pb-5 not-first:pt-5"
                        >
                            <div
                                className={cn(
                                    'mb-2 px-3 text-sm font-semibold text-muted-foreground',
                                    collapsed && 'sr-only',
                                )}
                            >
                                {title}
                            </div>
                            {links.map(({ title, url, icon: Icon }) => {
                                const current =
                                    path === url ||
                                    (url !== '/profile' &&
                                        path.startsWith(url + '/'));
                                return (
                                    <Link
                                        key={url}
                                        href={url}
                                        onClick={onNavigate}
                                        title={collapsed ? title : undefined}
                                        aria-current={
                                            current ? 'page' : undefined
                                        }
                                        className={cn(
                                            'motion-select flex min-h-11 items-center gap-3 rounded-md px-3 py-2 font-medium',
                                            current
                                                ? 'bg-secondary text-link'
                                                : 'hover:bg-muted',
                                            collapsed && 'justify-center px-0',
                                        )}
                                    >
                                        <Icon
                                            aria-hidden
                                            className="size-5 shrink-0"
                                        />
                                        <span
                                            className={
                                                collapsed
                                                    ? 'sr-only'
                                                    : undefined
                                            }
                                        >
                                            {title}
                                        </span>
                                        {url === messages.url() && (
                                            <span
                                                data-test="message-count"
                                                data-unread={unreadMessages}
                                                className={cn(
                                                    'ms-auto rounded-md bg-primary px-2 py-0.5 text-xs text-primary-foreground',
                                                    (!unreadMessages ||
                                                        collapsed) &&
                                                        'sr-only',
                                                )}
                                            >
                                                <span className="sr-only">
                                                    {t('msgUnread', {
                                                        count: unreadMessages,
                                                    })}
                                                </span>
                                                <span aria-hidden>
                                                    {format.number(
                                                        unreadMessages,
                                                    )}
                                                </span>
                                            </span>
                                        )}
                                    </Link>
                                );
                            })}
                        </div>
                    ))}
                </div>
                {!onNavigate && (
                    <Button
                        type="button"
                        variant="ghost"
                        className={cn(
                            'mt-3 w-full justify-start gap-3 text-muted-foreground',
                            collapsed && 'justify-center px-0 has-[>svg]:px-0',
                        )}
                        title={t('toggleSidebar')}
                        aria-label={t('toggleSidebar')}
                        aria-expanded={!collapsed}
                        onClick={() => setCollapsed(!collapsed)}
                    >
                        {collapsed ? (
                            <PanelLeftOpen />
                        ) : (
                            <>
                                <PanelLeftClose />
                                {t('sidebar')}
                            </>
                        )}
                    </Button>
                )}
            </div>
        </nav>
    );
}
