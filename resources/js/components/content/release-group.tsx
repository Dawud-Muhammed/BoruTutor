import { useState } from 'react';
import { Eye } from 'lucide-react';
import { Button } from '@/components/ui/button';
import ConfirmChange from '@/components/workspace/confirm-change';
import { Timestamp } from '@/components/shared/timestamp';
import { useLanguage } from '@/hooks/use-language';
import { languages } from '@/lib/translations';
import type { Locale } from '@/lib/translations';
import { release, preview } from '@/routes/owner/content';
import { useFieldLabel } from './fields';
import type { Sections, Values } from './fields';
import { pendingReview, toggle } from './reviews';
import type { BrandDraft, Desk } from './reviews';

const brandLabels = {
    logo: 'brandLogo',
    dark_logo: 'brandDarkLogo',
    favicon: 'brandIcon',
    hero: 'brandHero',
    dark_hero: 'brandDarkHero',
} as const;

type Props = {
    locale: Locale;
    desk: Desk;
    brand: BrandDraft;
    sections: Sections;
    blocked: boolean;
};

export default function ReleaseGroup({
    locale,
    desk,
    brand,
    sections,
    blocked,
}: Props) {
    const { t, format } = useLanguage();
    const label = useFieldLabel(sections);
    const { editions, restorable } = desk;
    const locales = Object.keys(languages) as Locale[];
    const drafts = locales.filter((l) => editions[l]?.draft);
    const [excluded, exclude] = useState<Locale[]>([]);
    const [includeBrand, setIncludeBrand] = useState(false);
    const changingBrand = includeBrand && brand.hasDraft;
    const selected = drafts.filter((l) => !excluded.includes(l));
    const ready =
        selected.length > 0 &&
        (!editions.en?.draft || selected.includes('en')) &&
        selected.every(
            (l) => editions[l]?.complete && !pendingReview(editions[l]!).length,
        );
    const groups = restorable.filter(
        (row) =>
            row.brand === null ||
            (!brand.hasDraft && row.brand === brand.publishedId),
    );
    const common = {
        sourceVersion: editions.en?.version ?? 0,
        returnTo: locale,
        confirmed: true,
    };
    function versions(codes: Locale[]) {
        return Object.fromEntries(codes.map((c) => [c, editions[c]!.version]));
    }
    function changes(code: Locale, values: Values) {
        const live = editions[code]?.live;
        const changed = Object.keys(values.fields).filter(
            (k) => values.fields[k] !== live?.fields[k],
        );
        return (
            <div key={code} className="space-y-2 border-t pt-3">
                <strong lang={code}>{languages[code].native}</strong> ·{' '}
                {t('revision')} {format.number(editions[code]!.version)}
                {changed.map((k) => (
                    <div key={k}>
                        <p className="font-semibold">{label(k)}</p>
                        <p>
                            {t('before')} ·{' '}
                            <bdi lang={code}>{live?.fields[k] || '—'}</bdi>
                        </p>
                        <p>
                            {t('after')} ·{' '}
                            <bdi lang={code}>{values.fields[k] || '—'}</bdi>
                        </p>
                    </div>
                ))}
                {live?.popular.join() !== values.popular.join() && (
                    <div>
                        <p className="font-semibold">{t('editPopular')}</p>
                        <p>
                            {t('before')} ·{' '}
                            {live?.popular.map((k) => t(k)).join(', ') || '—'}
                        </p>
                        <p>
                            {t('after')} ·{' '}
                            {values.popular.map((k) => t(k)).join(', ') || '—'}
                        </p>
                    </div>
                )}
            </div>
        );
    }
    if (!drafts.length && !groups.length) return null;
    return (
        <details
            className="min-w-0 rounded-xl border bg-card px-4 sm:px-6"
            data-test="release-panel"
        >
            <summary className="workspace-heading cursor-pointer py-4">
                {t('cmsRelease')} · {format.number(drafts.length)}
            </summary>
            <div className="grid gap-4 pb-5">
                {drafts.map((code) => {
                    const item = editions[code]!;
                    const needs = pendingReview(item);
                    return (
                        <div
                            key={code}
                            className="flex min-w-0 flex-wrap items-center justify-between gap-2 border-b pb-3"
                        >
                            <label className="flex min-h-11 min-w-0 flex-wrap items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={selected.includes(code)}
                                    onChange={() =>
                                        exclude(toggle(excluded, code))
                                    }
                                />
                                <strong lang={code}>
                                    {languages[code].native}
                                </strong>
                                <span className="text-sm">
                                    {t('revision')}{' '}
                                    {format.number(item.version)} ·{' '}
                                    {t(
                                        !item.complete
                                            ? 'contentIncomplete'
                                            : needs.length
                                              ? 'cmsNotReady'
                                              : 'cmsCurrent',
                                    )}
                                </span>
                            </label>
                            {!!needs.length && (
                                <span className="w-full text-sm">
                                    {needs.map((k) => label(k)).join(' · ')}
                                </span>
                            )}
                            {item.complete && (
                                <Button asChild variant="outline">
                                    <a
                                        data-test={'group-preview-' + code}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        href={preview.url(item.id, {
                                            query: {
                                                page: 'home',
                                                version: item.version,
                                                ...(changingBrand
                                                    ? {
                                                          branding:
                                                              brand.version,
                                                      }
                                                    : {}),
                                            },
                                        })}
                                    >
                                        <Eye aria-hidden />
                                        {t('contentPreview')} ·{' '}
                                        {languages[code].native}
                                    </a>
                                </Button>
                            )}
                        </div>
                    );
                })}
                {drafts.length > 0 && (
                    <>
                        {brand.hasDraft && (
                            <label className="flex min-h-11 items-center gap-2">
                                <input
                                    data-test="release-brand"
                                    type="checkbox"
                                    checked={changingBrand}
                                    onChange={(e) =>
                                        setIncludeBrand(e.target.checked)
                                    }
                                />
                                {t('cmsBrand')} · {t('revision')}{' '}
                                {format.number(brand.version)}
                            </label>
                        )}
                        {selected.length < locales.length && (
                            <p className="text-sm">{t('cmsIndependent')}</p>
                        )}
                        <ConfirmChange
                            title={t('cmsRelease')}
                            test="release-all"
                            url={release.url()}
                            disabled={blocked || !ready}
                            hint={t('reviewChanges')}
                            payload={{
                                ...common,
                                versions: versions(selected),
                                brandingVersion: changingBrand
                                    ? brand.version
                                    : null,
                            }}
                            preview={
                                <>
                                    {changingBrand && (
                                        <div>
                                            <strong>
                                                {t('cmsBrand')} ·{' '}
                                                {format.number(brand.version)}
                                            </strong>
                                            <div className="flex flex-wrap gap-2">
                                                {Object.entries(brandLabels)
                                                    .filter(
                                                        ([slot]) =>
                                                            brand.assets[slot],
                                                    )
                                                    .map(([slot, key]) => (
                                                        <figure
                                                            key={slot}
                                                            className="max-w-full"
                                                        >
                                                            <img
                                                                className="size-14 object-contain"
                                                                alt={t(key)}
                                                                src={
                                                                    brand
                                                                        .assets[
                                                                        slot
                                                                    ]
                                                                }
                                                            />
                                                            <figcaption aria-hidden="true">
                                                                {t(key)}
                                                            </figcaption>
                                                        </figure>
                                                    ))}
                                            </div>
                                        </div>
                                    )}
                                    {selected.map((code) =>
                                        changes(code, editions[code]!),
                                    )}
                                </>
                            }
                        />
                    </>
                )}
                {groups.map((rollback) => {
                    const before = Object.keys(rollback.before) as Locale[];
                    const pending = before.flatMap((l) =>
                        rollback.before[l]!.pending.map(
                            (k) => languages[l].native + ' · ' + label(k),
                        ),
                    );
                    return (
                        <div
                            key={rollback.id}
                            className="space-y-3 border-t pt-3"
                        >
                            <p>
                                {before
                                    .map(
                                        (l) =>
                                            languages[l].native +
                                            ' #' +
                                            rollback.before[l]!.revision,
                                    )
                                    .join(' · ')}
                            </p>
                            {pending.length > 0 && (
                                <p>
                                    {t('cmsNotReady')} {pending.join(', ')}
                                </p>
                            )}
                            <p className="text-sm">
                                {t('owner')} #{rollback.actor} ·{' '}
                                <Timestamp value={rollback.time} />
                            </p>
                            <ConfirmChange
                                title={t('cmsRollback')}
                                test="release-undo"
                                danger
                                disabled={blocked || !!pending.length}
                                url={release.url()}
                                hint={t('cmsUndoHint')}
                                payload={{
                                    ...common,
                                    versions: versions(before),
                                    undo: rollback.id,
                                    brandingVersion:
                                        rollback.brand === null
                                            ? null
                                            : brand.version,
                                }}
                                preview={
                                    <>
                                        {rollback.brand !== null && (
                                            <p>
                                                {t('cmsBrand')} · {t('restore')}{' '}
                                                #{rollback.priorBrand}
                                            </p>
                                        )}
                                        {before.map((code) => (
                                            <div key={code}>
                                                {editions[code]?.draft && (
                                                    <strong>
                                                        {languages[code].native}{' '}
                                                        · {t('cmsDraft')}{' '}
                                                        {format.number(
                                                            editions[code]!
                                                                .version,
                                                        )}
                                                    </strong>
                                                )}
                                                {changes(
                                                    code,
                                                    rollback.before[code]!,
                                                )}
                                            </div>
                                        ))}
                                    </>
                                }
                            />
                        </div>
                    );
                })}
            </div>
        </details>
    );
}
