import { usePage } from '@inertiajs/react';
import { FileCheck2, FileUp, Upload } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { Profile } from '@/types/profiles';
import { ConfirmProfile, useProfileWrite } from './actions';
import { Section } from './fields';

function UploadDocument({
    entry,
    version,
    disabled,
}: {
    entry: Profile['qualifications'][number];
    version: number;
    disabled: boolean;
}) {
    const { t, format } = useLanguage();
    const { errors } = usePage().props;
    const [file, setFile] = useState<File>();
    const { busy, progress, send } = useProfileWrite();
    const url = '/profile/qualifications/' + entry.id + '/evidence';
    const heading = 'document-' + entry.id;
    const label = entry.evidence_uuid ? t('prReplace') : t('prUpload');
    const tooLarge = file && file.size > 2 * 1024 * 1024;
    function save() {
        if (!file || disabled || tooLarge) return;
        const upload = new FormData();
        upload.set('version', String(version));
        upload.set('evidence', file);
        send(url, upload);
    }
    return (
        <li className="space-y-3 pt-4">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <h3
                    id={heading}
                    tabIndex={-1}
                    className="inline-flex items-center gap-2 font-semibold"
                >
                    {entry.evidence_uuid ? (
                        <FileCheck2
                            aria-hidden
                            className="size-5 shrink-0 text-success"
                        />
                    ) : (
                        <FileUp
                            aria-hidden
                            className="size-5 shrink-0 text-link"
                        />
                    )}
                    <bdi>
                        {entry.title} · {entry.institution}
                    </bdi>
                </h3>
                {entry.evidence_uuid && (
                    <a
                        href={'/profile/evidence/' + entry.evidence_uuid}
                        className="action-link py-3"
                        data-test="open-evidence"
                        target="_blank"
                        rel="noreferrer"
                    >
                        {t('prOpenEvidence')}
                        <span className="sr-only"> {entry.title}</span>
                    </a>
                )}
            </div>
            <form
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    save();
                }}
                aria-labelledby={heading}
            >
                <fieldset
                    disabled={busy || disabled}
                    className="flex flex-wrap items-center gap-3"
                >
                    <label className="relative flex min-h-12 min-w-0 flex-1 basis-52 cursor-pointer items-center gap-2 rounded-md border border-dashed border-input bg-muted px-3 py-2 text-sm font-medium focus-within:outline-2 focus-within:outline-link">
                        <Upload className="size-4 shrink-0" aria-hidden />
                        {file ? <bdi>{file.name}</bdi> : label}
                        <input
                            name="evidence"
                            type="file"
                            accept=".jpg,.jpeg,.png,.pdf"
                            className="absolute inset-0 size-full cursor-pointer opacity-0"
                            aria-label={label + ' · ' + entry.title}
                            aria-describedby="evidence-types"
                            aria-invalid={!!tooLarge || !!errors.evidence}
                            onChange={(e) => setFile(e.target.files?.[0])}
                        />
                    </label>
                    <Button
                        type="submit"
                        data-test="upload-evidence"
                        disabled={!file || tooLarge}
                        aria-busy={busy}
                    >
                        {label}
                    </Button>
                    {entry.evidence_uuid && (
                        <ConfirmProfile
                            url={url}
                            payload={{ version }}
                            label={t('prRemoveEvidence')}
                            hint={t('prMaterial')}
                            test="remove-evidence"
                            disabled={busy || disabled}
                            remove
                            danger
                        >
                            <bdi>{entry.title}</bdi>
                        </ConfirmProfile>
                    )}
                </fieldset>
            </form>
            {tooLarge && (
                <p role="alert" className="text-destructive-foreground">
                    {t('evidenceFileHint')}
                </p>
            )}
            {busy && (
                <div
                    role="status"
                    className="flex flex-wrap items-center gap-3 text-sm"
                >
                    <progress
                        aria-label={label}
                        className="max-w-full"
                        max={100}
                        value={progress}
                    />
                    {progress === 100
                        ? t('photoProcessing')
                        : format.percent(progress / 100)}
                </div>
            )}
        </li>
    );
}

export default function Evidence({
    profile,
    disabled,
}: {
    profile: Profile;
    disabled: boolean;
}) {
    const { t } = useLanguage();
    return (
        <Section id="pr-evidence" title={t('prEvidence')}>
            <p className="text-sm text-muted-foreground" id="evidence-types">
                {t('evidenceFileHint')}
            </p>
            {disabled || !profile.qualifications.length ? (
                <p>{t('prSaveFirst')}</p>
            ) : (
                <ul className="space-y-5 divide-y">
                    {profile.qualifications.map((entry) => (
                        <UploadDocument
                            key={entry.id}
                            entry={entry}
                            version={profile.version}
                            disabled={disabled}
                        />
                    ))}
                </ul>
            )}
        </Section>
    );
}
