import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import ConfirmChange from '@/components/workspace/confirm-change';
import type { BrandAssets } from '@/hooks/use-branding';
import { useLanguage } from '@/hooks/use-language';
import type { Locale } from '@/lib/translations';
import { content } from '@/routes/owner';
import { discard, publish, restore } from '@/routes/owner/branding';
import { preview } from '@/routes/owner/content';
import type { LabelKey } from '@/types/workspace';
import BrandUpload from './brand-upload';
import type { Edition } from './fields';

type Release = {
    id: number;
    version: number;
    time: string;
    publisher: number;
    assets: BrandAssets;
};
export type BrandingEditorData = {
    version: number;
    publishedId: number;
    publishedVersion: number;
    hasDraft: boolean;
    assets: BrandAssets;
    history: Release[];
    feedback?: LabelKey;
    page: number;
    more: boolean;
};
type Props = {
    locale: Locale;
    blocked?: boolean;
    onDirty?: (value: boolean) => void;
};
function BrandPreview({ assets }: { assets: BrandAssets }) {
    const { t } = useLanguage();
    return (
        <div
            data-test="brand-preview"
            className="grid min-w-0 gap-3 sm:grid-cols-2"
        >
            {(['light', 'dark'] as const).map((mode) => {
                const dark = mode === 'dark';
                const logo = (dark && assets.dark_logo) || assets.logo;
                const hero =
                    (dark && assets.dark_hero_small) || assets.hero_small;
                return (
                    <figure
                        key={mode}
                        className={
                            'space-y-4 rounded-xl border p-[var(--surface-gap)] ' +
                            (dark
                                ? 'bg-slate-950 text-white'
                                : 'bg-white text-slate-950')
                        }
                    >
                        <figcaption className="border-b pb-2 text-sm font-semibold">
                            {t(mode)}
                        </figcaption>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <img
                                loading="lazy"
                                alt={t('brandLogo')}
                                width={52}
                                height={52}
                                src={logo || '/favicon.svg'}
                            />
                            <img
                                loading="lazy"
                                alt={t('brandIcon')}
                                width={32}
                                height={32}
                                src={assets.favicon_small || '/favicon.svg'}
                            />
                        </div>
                        <img
                            loading="lazy"
                            alt={t('brandHero')}
                            className="mx-auto h-auto w-full max-w-60"
                            src={hero || '/images/student-480.webp'}
                            width={480}
                            height={400}
                        />
                    </figure>
                );
            })}
        </div>
    );
}

export default function BrandingEditor({
    locale,
    blocked = false,
    onDirty,
}: Props) {
    const { t, format } = useLanguage();
    const { brandingEditor: editor, edition } = usePage<{
        brandingEditor: BrandingEditorData;
        edition: Edition;
    }>().props;
    const {
        version,
        publishedVersion,
        hasDraft,
        assets,
        feedback,
        history,
        page,
        more,
    } = editor;
    const [pending, setPending] = useState(false);
    const status = useRef<HTMLParagraphElement>(null);
    const disabled = blocked || pending;
    const feedbackLabel =
        feedback ?? (hasDraft ? 'contentDraftSaved' : 'active');
    useEffect(() => {
        if (feedback) status.current?.focus();
    }, [version, feedback]);
    function historyPage(brandPage: number) {
        router.get(
            content.url(),
            { locale, brandPage },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['brandingEditor'],
            },
        );
    }
    return (
        <div className="space-y-5 pb-5 wrap-anywhere">
            <p>{t('brandHint')}</p>
            <p
                ref={status}
                role="status"
                tabIndex={-1}
                data-test="brand-status"
                className="rounded-lg border bg-muted px-3 py-2 text-sm font-semibold"
            >
                {t(feedbackLabel)} · {t('revision')}{' '}
                {format.number(hasDraft ? version : publishedVersion)}
            </p>
            <fieldset className="min-w-0" disabled={blocked}>
                <BrandUpload
                    locale={locale}
                    version={version}
                    onPending={(val) => {
                        setPending(val);
                        onDirty?.(val);
                    }}
                />
            </fieldset>
            <section className="space-y-3">
                <h3 className="font-semibold">{t('brandPreview')}</h3>
                <BrandPreview assets={assets} />
                <div className="flex flex-wrap items-center gap-3">
                    {edition.id && (
                        <a
                            className="action-link inline-flex min-h-11 items-center py-2"
                            data-test="brand-page-preview"
                            target="_blank"
                            rel="noreferrer"
                            href={preview.url(edition.id, {
                                query: {
                                    version: edition.version,
                                    branding: hasDraft
                                        ? version
                                        : publishedVersion,
                                },
                            })}
                        >
                            {t('contentPreview')} · {t('editHome')} ↗
                        </a>
                    )}
                    {hasDraft ? (
                        <>
                            <ConfirmChange
                                test="brand-publish"
                                url={publish.url()}
                                title={t('brandPublish')}
                                hint={t('brandConfirmation')}
                                disabled={disabled}
                                payload={{ locale, version }}
                                preview={<BrandPreview assets={assets} />}
                            />
                            <ConfirmChange
                                test="brand-discard"
                                url={discard.url()}
                                title={t('brandDiscard')}
                                hint={t('brandDiscardHint')}
                                disabled={disabled}
                                danger
                                payload={{ locale, version }}
                                preview={<BrandPreview assets={assets} />}
                            />
                        </>
                    ) : (
                        publishedVersion > 0 &&
                        Object.keys(assets).length > 0 && (
                            <ConfirmChange
                                test="brand-reset"
                                url={restore.url()}
                                title={t('brandReset')}
                                hint={t('brandConfirmation')}
                                disabled={disabled}
                                danger
                                payload={{ locale, version, source: 0 }}
                                preview={<BrandPreview assets={{}} />}
                            />
                        )
                    )}
                </div>
            </section>
            {history.length > 0 && (
                <section className="space-y-3">
                    <h3 className="font-semibold">
                        {t('contentHistory')} · {t('branding')}
                    </h3>
                    {history.map((release) => (
                        <details className="border-t text-sm" key={release.id}>
                            <summary className="min-h-11 cursor-pointer py-3">
                                {t('revision')} {format.number(release.version)}{' '}
                                · <Timestamp value={release.time} /> ·{' '}
                                {t('owner')} #{release.publisher}{' '}
                                {release.version === publishedVersion &&
                                    ' · ' + t('active')}
                            </summary>
                            <div className="space-y-3 pb-3">
                                <BrandPreview assets={release.assets} />
                                {release.version !== publishedVersion &&
                                    !hasDraft && (
                                        <ConfirmChange
                                            test="brand-restore"
                                            url={restore.url()}
                                            title={t('restore')}
                                            hint={t('brandConfirmation')}
                                            disabled={disabled}
                                            danger
                                            payload={{
                                                locale,
                                                version,
                                                source: release.id,
                                            }}
                                            preview={
                                                <BrandPreview
                                                    assets={release.assets}
                                                />
                                            }
                                        />
                                    )}
                            </div>
                        </details>
                    ))}
                    {(page > 1 || more) && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={page === 1 || disabled}
                                onClick={() => historyPage(page - 1)}
                            >
                                {t('previous')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={!more || disabled}
                                onClick={() => historyPage(page + 1)}
                            >
                                {t('next')}
                            </Button>
                        </div>
                    )}
                </section>
            )}
        </div>
    );
}
