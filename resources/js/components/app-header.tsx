import {
    ThemeSwitcher,
    AccessibilityButton,
} from '@/components/shared/display-controls';
import { useSite } from '@/components/site/site';
import Navigation from '@/components/site/navigation';
import LanguageSwitcher from '@/components/shared/language-switcher';
import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, LogOut, Menu } from 'lucide-react';
import { useState } from 'react';
import NotificationButton from '@/components/notifications/button';
import WorkspaceNavigation from '@/components/workspace/navigation';
import AppLogo from '@/components/app-logo';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import ProfileAvatar from '@/components/photo/profile-avatar';
import { useLanguage } from '@/hooks/use-language';
import { useSettingsLinks } from '@/hooks/use-settings-links';
import { cn } from '@/lib/utils';
import { dashboard, login, logout, register } from '@/routes';
export default function AppHeader() {
    const {
        props: { auth, workspace },
        component,
    } = usePage();
    const { t } = useLanguage();
    const [open, setOpen] = useState(false);
    const { site, href, preview } = useSite();
    const settings = useSettingsLinks();
    const guestLinks = [
        { title: t('signIn'), href: login(), page: 'auth/login' },
        { title: t('start'), href: register(), page: 'auth/register' },
    ].filter((item) => item.page !== component);
    const links = auth.user
        ? [
              ...(workspace?.ready
                  ? [{ title: t('account'), href: dashboard() }]
                  : []),
              ...settings,
          ]
        : guestLinks;
    return (
        <header className={cn('border-b bg-card', site && 'site-header')}>
            <nav
                aria-label={t('mainNavigation')}
                className={cn(
                    'page-width main-navigation flex min-h-16 flex-wrap items-center gap-1 sm:min-h-20',
                    workspace && 'max-w-none',
                    workspace?.ready && 'with-inbox',
                )}
            >
                <AppLogo
                    name={site?.fields.name}
                    lang={site?.locale}
                    href={site ? href('home') : undefined}
                />
                {site && <Navigation />}
                {!preview && (
                    <LanguageSwitcher
                        compact={!!site}
                        className="ml-auto min-w-0 gap-1.5 px-1.5 has-[>svg]:px-1.5"
                    />
                )}
                <ThemeSwitcher />
                <AccessibilityButton />
                {auth.user && workspace?.ready && <NotificationButton />}
                <span className="hidden h-6 w-px bg-border sm:block" />
                {auth.user ? (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="ghost"
                                className={
                                    site
                                        ? 'site-account hidden xl:inline-flex'
                                        : 'hidden lg:inline-flex'
                                }
                                aria-label={t('menu')}
                                aria-description={auth.user.name}
                            >
                                <ProfileAvatar />
                                <span>{t('menu')}</span>
                                <ChevronDown aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            className="min-w-52 p-2"
                        >
                            <div className="flex items-center gap-3 px-2 py-3 text-sm font-semibold">
                                <ProfileAvatar />
                                <bdi className="min-w-0">{auth.user.name}</bdi>
                            </div>
                            <DropdownMenuSeparator />
                            {links.map((item) => (
                                <DropdownMenuItem
                                    asChild
                                    key={item.href.url}
                                    className="min-h-10"
                                >
                                    <Link href={item.href}>{item.title}</Link>
                                </DropdownMenuItem>
                            ))}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem asChild className="min-h-10">
                                <Link
                                    href={logout()}
                                    as="button"
                                    className="w-full"
                                    data-test="logout-button"
                                >
                                    <LogOut />
                                    {t('signOut')}
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                ) : (
                    guestLinks.map((item) => (
                        <Button
                            key={item.href.url}
                            variant={
                                item.page === 'auth/login' ? 'ghost' : 'default'
                            }
                            className={cn(
                                'hidden sm:inline-flex',
                                site && 'site-action',
                            )}
                            asChild
                        >
                            <Link href={item.href}>{item.title}</Link>
                        </Button>
                    ))
                )}
                <Sheet open={open} onOpenChange={setOpen}>
                    <SheetTrigger asChild>
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={t('menu')}
                            className={
                                site
                                    ? 'display-trigger site-mobile'
                                    : workspace
                                      ? 'display-trigger lg:hidden'
                                      : 'display-trigger sm:hidden'
                            }
                        >
                            <Menu className="size-6" />
                        </Button>
                    </SheetTrigger>
                    <SheetContent
                        className="w-[min(92vw,24rem)] overflow-y-auto px-4 py-5"
                        aria-describedby={undefined}
                    >
                        <SheetTitle className="pr-10">{t('menu')}</SheetTitle>
                        {site && <Navigation close={() => setOpen(false)} />}
                        {workspace && (
                            <WorkspaceNavigation
                                onNavigate={() => setOpen(false)}
                            />
                        )}
                        {!preview && (
                            <LanguageSwitcher className="w-full justify-start" />
                        )}
                        <ThemeSwitcher expanded />
                        <AccessibilityButton expanded />
                        <div className="grid gap-1">
                            {!workspace &&
                                links.map((item) => (
                                    <Button
                                        variant="ghost"
                                        className="justify-start"
                                        asChild
                                        key={item.href.url}
                                    >
                                        <Link
                                            href={item.href}
                                            onClick={() => setOpen(false)}
                                        >
                                            {item.title}
                                        </Link>
                                    </Button>
                                ))}
                            {auth.user && (
                                <Button variant="secondary" asChild>
                                    <Link
                                        href={logout()}
                                        data-test="logout-button"
                                        as="button"
                                        onClick={() => setOpen(false)}
                                    >
                                        <LogOut />
                                        {t('signOut')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </SheetContent>
                </Sheet>
            </nav>
        </header>
    );
}
