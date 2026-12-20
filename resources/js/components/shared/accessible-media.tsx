import type { ReactNode } from 'react';
import { useLanguage } from '@/hooks/use-language';
import type { Locale } from '@/lib/translations';

type Media = {
    title: string;
    src: string;
    language: Locale;
    captions: { src: string; language: Locale; label: string }[];
    transcript: ReactNode;
    description: ReactNode;
};

export default function AccessibleMedia({
    title,
    src,
    language,
    captions,
    transcript,
    description,
}: Media) {
    const { t } = useLanguage();
    return (
        <figure className="space-y-3">
            <figcaption lang={language} className="font-semibold">
                {title}
            </figcaption>
            <video
                controls
                playsInline
                preload="metadata"
                className="w-full rounded-md"
                src={src}
                aria-label={t('playback') + ', ' + title}
            >
                {captions.map((track, index) => (
                    <track
                        key={track.language}
                        kind="captions"
                        src={track.src}
                        srcLang={track.language}
                        label={track.label}
                        default={index === 0}
                    />
                ))}
            </video>
            <details>
                <summary className="action-link cursor-pointer py-3">
                    {t('transcript')}
                </summary>
                <div lang={language}>{transcript}</div>
            </details>
            <details>
                <summary className="action-link cursor-pointer py-3">
                    {t('videoDescription')}
                </summary>
                <div lang={language}>{description}</div>
            </details>
        </figure>
    );
}
