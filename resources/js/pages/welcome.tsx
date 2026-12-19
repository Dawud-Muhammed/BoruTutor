import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import BookLandscape from '@/components/shared/book-landscape';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import { dashboard, login, register } from '@/routes';

export default function Welcome() {
    const { auth } = usePage().props;
    const { t } = useLanguage();
    return (
        <div className="page-width my-auto grid items-center gap-6 py-10 sm:py-16 lg:grid-cols-[1fr_1.1fr] lg:gap-8">
            <Head title="BoruTutor" />
            <div>
                <h1 className="text-[clamp(2.25rem,5.1vw,4.3rem)] leading-[1.12] font-bold tracking-[-0.045em]">
                    {t('intro')}{' '}
                    <span className="block text-link">{t('ethiopia')}</span>
                </h1>
                <p className="mt-5 max-w-md text-base leading-relaxed text-muted-foreground sm:text-xl">
                    {t('about')}
                </p>
                <div className="mt-7 flex flex-wrap gap-3">
                    <Button size="lg" asChild>
                        <Link href={auth.user ? dashboard() : register()}>
                            {auth.user ? t('account') : t('create')}
                            <ArrowRight />
                        </Link>
                    </Button>
                    {!auth.user && (
                        <Button variant="outline" size="lg" asChild>
                            <Link href={login()}>{t('signIn')}</Link>
                        </Button>
                    )}
                </div>
            </div>
            <BookLandscape className="mx-auto w-full max-w-lg lg:max-w-none" />
        </div>
    );
}
