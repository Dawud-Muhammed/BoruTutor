import { router, usePage } from '@inertiajs/react';
import { PencilLine, Save } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import SiteSuggestion from '@/components/assistant/site-suggestion';
import BrandingEditor from '@/components/content/branding-editor';
import TranslationDesk from '@/components/content/translation-desk';
import ReleaseGroup from '@/components/content/release-group';
import type {
    BrandDraft,
    Desk,
    Suggestions,
} from '@/components/content/reviews';
import Fields from '@/components/content/fields';
import type {
    Edition,
    FieldOptions,
    Values,
} from '@/components/content/fields';
import Publication from '@/components/content/publication';
import type { Release } from '@/components/content/publication';
import { Button } from '@/components/ui/button';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { languages } from '@/lib/translations';
import type { Locale } from '@/lib/translations';
import { content } from '@/routes/owner';
import { draft } from '@/routes/owner/content';
import type { LabelKey, Page } from '@/types/workspace';

type Props = FieldOptions & {
    translationDesk: Desk;
    suggestions: Suggestions;
    brandingEditor: BrandDraft;
    edition: Edition;
    publishedLocales: Locale[];
    history: Page<Release>;
    feedback?: LabelKey | null;
};

function changed(edition: Edition, values: Values) {
    return (
        Object.keys(values.fields).some(
            (key) => values.fields[key] !== edition.fields[key],
        ) || edition.popular.join() !== values.popular.join()
    );
}

export default function Content({
    translationDesk,
    suggestions,
    brandingEditor,
    edition: latest,
    publishedLocales,
    history,
    feedback,
    ...options
}: Props) {
    const { t, format } = useLanguage();
    const { errors } = usePage().props;
    const [processing, setProcessing] = useState(false);
    // A rejected save can return a newer revision. Keep the original language,
    // version and local text together so a retry cannot overwrite that revision.
    const [edits, setEdits] = useState<{
        base: Edition;
        data: Values;
        sourceVersion: number;
    } | null>(null);
    const edition = edits?.base ?? latest;
    const { locale, version } = edition;
    const data = edits?.data ?? {
        fields: edition.fields,
        popular: edition.popular.filter((code) =>
            options.subjects.includes(code),
        ),
    };
    const [brandDirty, setBrandDirty] = useState(false);
    const [reviewDirty, setReviewDirty] = useState(false);
    const currentSource = translationDesk.editions.en?.version ?? 0;
    const sourceVersion = edits?.sourceVersion ?? currentSource;
    const dirty = changed(edition, data);
    const conflict =
        !!errors.version ||
        sourceVersion !== currentSource ||
        (locale === latest.locale && version !== latest.version);
    const saveDisabled =
        brandDirty ||
        reviewDirty ||
        processing ||
        conflict ||
        (!dirty && !!edition.id);
    const missing = Object.keys(data.fields).filter(
        (key) => !options.optional.includes(key) && !data.fields[key].trim(),
    );
    const status = useRef<HTMLParagraphElement>(null);
    const message = dirty
        ? 'contentUnsaved'
        : (feedback ??
          (edition.draft
              ? 'contentDraftSaved'
              : edition.live
                ? 'active'
                : 'contentMissing'));

    useEffect(() => {
        if (feedback) status.current?.focus();
    }, [feedback, version]);
    useEffect(() => {
        if (!dirty) return;
        const warn = (event: BeforeUnloadEvent) => {
            // useWorkspace hides private pages before forced access checks.
            if (document.documentElement.style.visibility !== 'hidden')
                event.preventDefault();
        };
        const stop = router.on('before', (event) => {
            if (
                event.detail.visit.method === 'get' &&
                !window.confirm(t('contentLeave'))
            )
                event.preventDefault();
        });
        window.addEventListener('beforeunload', warn);
        return () => {
            stop();
            window.removeEventListener('beforeunload', warn);
        };
    }, [dirty, t]);

    function save() {
        if (saveDisabled) return;
        setProcessing(true);
        router.post(
            draft.url(locale),
            { ...data, version, sourceVersion },
            {
                preserveScroll: true,
                preserveState: 'errors',
                onFinish: () => setProcessing(false),
                onError: (issues) => {
                    const key = Object.keys(issues)[0];
                    const invalid = document.getElementById('content-' + key);
                    const section = invalid?.closest('details');
                    if (section) section.open = true;
                    // Wait for Inertia to finish re-enabling the fieldset.
                    requestAnimationFrame(() => invalid?.focus());
                },
            },
        );
    }

    return (
        <Frame title={t('publicContent')} hint={t('contentHint')}>
            <div className="workspace-surface flex flex-wrap items-center gap-4 p-[var(--surface-gap)]">
                <label className="grid min-w-0 flex-1 basis-52 gap-2 text-sm font-semibold">
                    {t('contentLocale')}
                    <select
                        className="workspace-input"
                        data-test="content-locale"
                        value={locale}
                        disabled={processing}
                        onChange={(event) =>
                            router.get(content.url(), {
                                locale: event.target.value,
                            })
                        }
                    >
                        {(Object.keys(languages) as Locale[]).map((code) => (
                            <option key={code} value={code}>
                                {languages[code].native} ·{' '}
                                {t(
                                    publishedLocales.includes(code)
                                        ? 'active'
                                        : 'contentMissing',
                                )}
                            </option>
                        ))}
                    </select>
                </label>
                <div className="min-w-0 flex-1 basis-52 text-sm">
                    <p>
                        <PencilLine
                            className="me-2 inline size-4"
                            aria-hidden
                        />
                        {t('revision')}{' '}
                        <span data-test="content-version">{version}</span> ·{' '}
                        {t('language')} {format.number(publishedLocales.length)}{' '}
                        / {format.number(Object.keys(languages).length)}
                    </p>
                    <p
                        data-test="content-status"
                        ref={status}
                        role="status"
                        tabIndex={-1}
                        className="mt-2 font-semibold text-link"
                    >
                        {t(message)}
                    </p>
                </div>
                <Button
                    type="submit"
                    form="content-form"
                    data-test="content-save"
                    aria-busy={processing}
                    disabled={saveDisabled}
                >
                    <Save aria-hidden />
                    {t('contentSave')}
                </Button>
            </div>
            <details
                className="workspace-surface px-[var(--surface-gap)]"
                data-test="branding-panel"
            >
                <summary className="workspace-heading cursor-pointer py-4">
                    {t('cmsBrand')}
                </summary>
                <fieldset
                    disabled={dirty || reviewDirty || processing}
                    className="min-w-0 pb-5"
                >
                    <BrandingEditor
                        locale={locale}
                        blocked={dirty || reviewDirty}
                        onDirty={setBrandDirty}
                    />
                </fieldset>
            </details>
            <TranslationDesk
                desk={translationDesk}
                locale={locale}
                sections={options.sections}
                suggestions={suggestions}
                blocked={brandDirty || dirty || processing || conflict}
                dirty={reviewDirty}
                onDirty={setReviewDirty}
            />
            <ReleaseGroup
                desk={translationDesk}
                locale={locale}
                brand={brandingEditor}
                sections={options.sections}
                blocked={
                    brandDirty || dirty || processing || conflict || reviewDirty
                }
            />
            {locale !== 'en' && <SiteSuggestion target={locale} />}
            <form
                id="content-form"
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
                className="space-y-3"
            >
                {missing.length !== 0 && (
                    <p role="status">
                        {t('contentIncomplete')} (
                        {format.number(missing.length)})
                    </p>
                )}
                {Object.keys(errors).some((key) =>
                    Object.hasOwn(data.fields, key),
                ) && (
                    <p role="alert" className="text-destructive-foreground">
                        {t('contentInvalid')}
                    </p>
                )}
                <fieldset
                    disabled={processing || reviewDirty || brandDirty}
                    className="min-w-0 space-y-3"
                >
                    <Fields
                        suggestions={edition.marketplace}
                        {...options}
                        data={data}
                        update={(next) =>
                            setEdits(
                                changed(edition, next)
                                    ? {
                                          base: edition,
                                          data: next,
                                          sourceVersion,
                                      }
                                    : null,
                            )
                        }
                        locale={locale}
                    />
                </fieldset>
                <Button type="submit" variant="outline" disabled={saveDisabled}>
                    {t('contentSave')}
                </Button>
            </form>
            {!conflict && locale === latest.locale && (
                <Publication
                    edition={edition}
                    history={history}
                    sections={options.sections}
                    blocked={brandDirty || dirty || processing || reviewDirty}
                    sourceVersion={sourceVersion}
                    states={translationDesk.editions[locale]?.states ?? {}}
                    incomplete={missing.length > 0}
                />
            )}
        </Frame>
    );
}
