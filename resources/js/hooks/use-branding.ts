import { usePage } from '@inertiajs/react';
import { useLayoutEffect } from 'react';
import { useLanguage } from '@/hooks/use-language';
import { useAppearance } from '@/hooks/use-appearance';
import type { Locale } from '@/lib/translations';

export type BrandAssets = Partial<
    Record<
        | 'logo'
        | 'dark_logo'
        | 'favicon'
        | 'favicon_small'
        | 'hero'
        | 'hero_small'
        | 'hero_png'
        | 'dark_hero'
        | 'dark_hero_small'
        | 'dark_hero_png',
        string
    >
>;

export type Branding = {
    version: number;
    assets: BrandAssets;
    name: string;
    logoAlt: string;
    locale: Locale;
};

export function useBranding() {
    const { branding } = usePage<{ branding: Branding }>().props;
    const { resolvedAppearance } = useAppearance();
    const { identity } = useLanguage();
    const dark = resolvedAppearance === 'dark';
    const { assets } = branding;
    return {
        ...branding,
        ...identity,
        logo: (dark && assets.dark_logo) || assets.logo || '/favicon.svg',
        darkHero: dark && !!assets.dark_hero,
    };
}

function setIcon(id: string, url: string | undefined, size?: string) {
    const existing = document.getElementById(id);
    if (!url) {
        existing?.remove();
        return;
    }
    if (existing?.getAttribute('href') === url) return;
    const link = document.createElement('link');
    link.id = id;
    link.rel = 'icon';
    link.href = url;
    if (size) link.sizes.add(size);
    if (existing) existing.replaceWith(link);
    else document.head.append(link);
}

// The first document has server-rendered metadata. Inertia navigation keeps
// that document alive across releases and private CMS previews.
export function useBrandMetadata() {
    const { name, assets } = useBranding();
    useLayoutEffect(() => {
        const meta = document.querySelector<HTMLMetaElement>(
            'meta[name="application-name"]',
        );
        if (meta && meta.content !== name) {
            const suffix = ' - ' + meta.content;
            if (document.title.endsWith(suffix))
                document.title =
                    document.title.slice(0, -suffix.length) + ' - ' + name;
            else if (document.title === meta.content) document.title = name;
            meta.content = name;
        }
        setIcon(
            'site-icon',
            assets.favicon ?? '/favicon.svg',
            assets.favicon ? '64x64' : undefined,
        );
        setIcon('site-icon-small', assets.favicon_small, '32x32');
    }, [name, assets.favicon, assets.favicon_small]);
}
