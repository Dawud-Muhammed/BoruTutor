import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import {
    ReadingControls,
    ThemeSwitcher,
} from '@/components/shared/display-controls';
import LanguageSwitcher from '@/components/shared/language-switcher';
import CalendarPreference from '@/components/shared/calendar-preference';
import { useLanguage } from '@/hooks/use-language';

export default function Appearance() {
    const { t } = useLanguage();
    return (
        <>
            <section className="section">
                <Head title={t('appearance')} />
                <Heading title={t('appearance')} description={t('themeHint')} />
                <ThemeSwitcher inline />
                <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-4">
                    <span className="font-semibold">{t('language')}</span>
                    <LanguageSwitcher className="border" />
                </div>
            </section>
            <CalendarPreference />
            <section className="section">
                <Heading
                    title={t('displaySettings')}
                    description={t('preferencesPrivate')}
                />
                <ReadingControls />
            </section>
        </>
    );
}
