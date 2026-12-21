import { useState } from 'react';
import { Eye } from 'lucide-react';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import ConfirmChange from '@/components/workspace/confirm-change';
import { Pagination } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { languages } from '@/lib/translations';
import type { Page } from '@/types/workspace';
import { preview, publish, restore } from '@/routes/owner/content';
import { useFieldLabel } from './fields';
import type { Edition, Sections, Values } from './fields';

export type Release = Values & {
    version: number;
    id: number;
    time: string;
    publisher: number | null;
    outdated: string[];
    reviews: Partial<Record<'reviewed' | 'manual', number>>;
};

type Props = {
    edition: Edition;
    sections: Sections;
    history: Page<Release>;
    blocked: boolean;
    incomplete: boolean;
    sourceVersion: number;
    states: Record<string, string>;
};

const destinations = {
    home: 'editHome',
    'how-it-works': 'editSteps',
    faq: 'editFaq',
    about: 'edit_about',
    contact: 'editContact',
    volunteer: 'edit_volunteer',
    'find-work': 'edit_findWork',
    'courses-books': 'edit_courses',
} as const;

export default function Publication({
    edition,
    sections,
    history,
    blocked,
    incomplete,
    sourceVersion,
    states,
}: Props) {
    const { t, format } = useLanguage();
    const [page, setPage] = useState('home');
    const label = useFieldLabel(sections);
    const { locale, live, version, draft, id } = edition;

    const stale = Object.keys(states).filter((k) => states[k] === 'outdated');
    const unreviewed = Object.values(states).includes('unreviewed');
    function changes(next: Values) {
        const rows = Object.entries(next.fields)
            .filter(([key, value]) => value !== live?.fields[key])
            .map(([key, value]) => [label(key), live?.fields[key], value]);
        if (next.popular.join() !== live?.popular.join()) {
            rows.push([
                t('editPopular'),
                live?.popular.map((code) => t(code)).join(', '),
                next.popular.map((code) => t(code)).join(', '),
            ]);
        }
        return (
            <div className="space-y-3">
                <bdi lang={locale} className="font-semibold">
                    {languages[locale].native}
                </bdi>
                {rows.length === 0 && <p>{t('contentUnchanged')}</p>}
                {rows.map(([key, before, after]) => (
                    <div key={key}>
                        <strong>{key}</strong>
                        <dl className="mt-1 grid min-w-0 gap-x-3 gap-y-1 text-sm">
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('before')}
                                </dt>
                                <dd lang={locale}>{before || '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    {t('after')}
                                </dt>
                                <dd lang={locale}>{after || '—'}</dd>
                            </div>
                        </dl>
                    </div>
                ))}
            </div>
        );
    }
    return (
        <>
            {draft && incomplete && (
                <Button disabled data-test="content-publish">
                    {t('contentPublish')}
                </Button>
            )}
            {id !== null && !blocked && !incomplete && (
                <section className="section">
                    <h2 className="workspace-heading">{t('contentPreview')}</h2>
                    <div className="flex flex-wrap items-end gap-3">
                        <label className="grid min-w-0 flex-1 basis-44 gap-2 text-sm font-semibold">
                            {t('page')}
                            <select
                                value={page}
                                className="workspace-input"
                                onChange={(event) =>
                                    setPage(event.target.value)
                                }
                            >
                                {Object.entries(destinations).map(
                                    ([url, key]) => (
                                        <option key={url} value={url}>
                                            {t(key)}
                                        </option>
                                    ),
                                )}
                            </select>
                        </label>
                        <Button asChild variant="outline">
                            <a
                                href={preview.url(id, {
                                    query: { page, version },
                                })}
                                data-test="content-preview"
                            >
                                <Eye aria-hidden />
                                {t('contentPreview')}
                            </a>
                        </Button>
                        {draft && (
                            <ConfirmChange
                                title={t('contentPublish')}
                                hint={
                                    t('contentReleaseHint') +
                                    ' ' +
                                    t('cmsIndependent')
                                }
                                disabled={unreviewed}
                                test="content-publish"
                                payload={{
                                    version,
                                    sourceVersion,
                                    retain: stale.length > 0,
                                }}
                                url={publish.url(locale)}
                                preview={
                                    <>
                                        {stale.length > 0 && (
                                            <p>
                                                {t('cmsOutdated')} ·{' '}
                                                {stale
                                                    .map((k) => label(k))
                                                    .join(', ')}
                                            </p>
                                        )}
                                        {changes(edition)}
                                    </>
                                }
                            />
                        )}
                    </div>
                </section>
            )}
            <section className="section">
                <h2 className="workspace-heading">{t('contentHistory')}</h2>
                {unreviewed && <p>{t('cmsMachine')}</p>}
                {history.data.map((item) => (
                    <div
                        key={item.id}
                        className="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                    >
                        <div className="min-w-0 space-y-1 text-sm">
                            <strong>
                                {t('revision')} {format.number(item.version)}{' '}
                                {item.version === live?.revision &&
                                    ' · ' + t('active')}
                            </strong>
                            <p>
                                <Timestamp value={item.time} /> ·{' '}
                                {item.publisher
                                    ? t('owner') + ' #' + item.publisher
                                    : t('systemActor')}
                            </p>
                            {!!item.outdated.length && (
                                <p>
                                    {t('cmsOutdated')} ·{' '}
                                    {item.outdated
                                        .map((k) => label(k))
                                        .join(', ')}
                                </p>
                            )}
                            {item.reviews.manual && (
                                <p>
                                    {t('cmsManual')} ·{' '}
                                    {format.number(item.reviews.manual)}
                                </p>
                            )}
                            {item.reviews.reviewed && (
                                <p>
                                    {t('cmsReviewed')} ·{' '}
                                    {format.number(item.reviews.reviewed)}
                                </p>
                            )}
                            {item.version !== live?.revision && (
                                <details>
                                    <summary className="action-link cursor-pointer py-2">
                                        {t('reviewChanges')}
                                    </summary>
                                    <a
                                        className="action-link"
                                        href={preview.url(item.id, {
                                            query: {
                                                page: 'home',
                                                version: item.version,
                                            },
                                        })}
                                    >
                                        {t('contentPreview')}
                                    </a>
                                    {changes(item)}
                                </details>
                            )}
                        </div>
                        {item.version !== live?.revision &&
                            !draft &&
                            !blocked && (
                                <ConfirmChange
                                    title={t('restore')}
                                    hint={t('contentRestoreHint')}
                                    test="content-restore"
                                    danger
                                    payload={{
                                        version,
                                        source: item.id,
                                        sourceVersion,
                                        retain: item.outdated.length > 0,
                                    }}
                                    url={restore.url(locale)}
                                    preview={
                                        <>
                                            <strong>
                                                {t('revision')}{' '}
                                                {format.number(item.version)}
                                            </strong>
                                            {!!item.outdated.length && (
                                                <p>
                                                    {t('cmsOutdated')} ·{' '}
                                                    {item.outdated
                                                        .map((k) => label(k))
                                                        .join(', ')}
                                                </p>
                                            )}
                                            {changes(item)}
                                        </>
                                    }
                                />
                            )}
                    </div>
                ))}
                <Pagination items={history} />
            </section>
        </>
    );
}
