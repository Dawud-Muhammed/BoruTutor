import { Head } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';

const themes = { light: Sun, dark: Moon, system: Monitor };

export default function Appearance() {
    const { t } = useLanguage();
    const { appearance, updateAppearance } = useAppearance();
    return (
        <section className="section">
            <Head title={t('appearance')} />
            <Heading title={t('appearance')} description={t('themeHint')} />
            <div
                role="group"
                aria-label={t('appearance')}
                className="flex flex-wrap gap-2"
            >
                {(['light', 'dark', 'system'] as const).map((theme) => {
                    const Icon = themes[theme];
                    return (
                        <Button
                            key={theme}
                            variant={
                                appearance === theme ? 'default' : 'outline'
                            }
                            aria-pressed={appearance === theme}
                            onClick={() => updateAppearance(theme)}
                        >
                            <Icon />
                            {t(theme)}
                        </Button>
                    );
                })}
            </div>
        </section>
    );
}
