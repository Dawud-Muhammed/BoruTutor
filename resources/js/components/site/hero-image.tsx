import { useEffect, useRef, useState } from 'react';
import { play } from './lake/player';
import { useAppearance } from '@/hooks/use-appearance';
import { useBranding } from '@/hooks/use-branding';

export default function HeroImage({ alt }: { alt: string }) {
    const { assets, darkHero, version } = useBranding();
    const hero = darkHero ? assets.dark_hero : assets.hero;
    if (!hero) return <LivingBook alt={alt} />;
    return (
        <Illustration
            key={String(version) + '-' + hero}
            alt={alt}
            hero={hero}
            small={darkHero ? assets.dark_hero_small : assets.hero_small}
            fallback={darkHero ? assets.dark_hero_png : assets.hero_png}
        />
    );
}

function Illustration({
    alt,
    hero,
    small,
    fallback,
}: {
    alt: string;
    hero?: string;
    small?: string;
    fallback?: string;
}) {
    const [failed, setFailed] = useState(false);
    const [bundled, setBundled] = useState(!hero);
    if (failed) return null;
    return (
        <div className="student" aria-hidden={!alt || undefined}>
            <picture>
                {!bundled && (
                    <source
                        type="image/webp"
                        srcSet={small + ' 480w, ' + hero + ' 1374w'}
                        sizes="(min-width: 1560px) 682px, (min-width: 800px) 44vw, 90vw"
                    />
                )}
                <img
                    alt={alt}
                    src={bundled ? '/images/student-768.webp' : fallback}
                    srcSet={
                        bundled
                            ? '/images/student-480.webp 480w, /images/student-768.webp 768w, /images/student-1374.webp 1374w'
                            : undefined
                    }
                    sizes="(min-width: 1560px) 682px, (min-width: 800px) 44vw, 90vw"
                    fetchPriority="high"
                    width={1374}
                    height={1145}
                    onError={() =>
                        bundled ? setFailed(true) : setBundled(true)
                    }
                />
            </picture>
        </div>
    );
}

function LivingBook({ alt }: { alt: string }) {
    const { preferences, resolvedAppearance } = useAppearance();
    const night = resolvedAppearance === 'dark';
    const still =
        preferences.simplified ||
        preferences.contrast ||
        preferences.reducedMotion;
    const canvas = useRef<HTMLCanvasElement>(null);
    const [failed, fail] = useState(false);
    useEffect(() => {
        if (!still && canvas.current && !failed)
            return play(canvas.current, night);
    }, [night, still, failed]);
    if (failed) return <Illustration alt={alt} />;
    const base = '/images/student-book-' + (night ? 'night' : 'day');
    return (
        <div className="student living-book" aria-hidden={!alt || undefined}>
            <img
                width={1536}
                height={637}
                alt={alt}
                src={base + '-1536.webp'}
                srcSet={base + '-768.webp 768w, ' + base + '-1536.webp 1536w'}
                sizes="(max-width: 1536px) 100vw, 1536px"
                fetchPriority="high"
                onError={() => fail(true)}
            />
            {!still && <canvas ref={canvas} aria-hidden="true" />}
        </div>
    );
}
