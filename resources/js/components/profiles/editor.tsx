import { router, usePage } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { Profile, ProfileKind } from '@/types/profiles';
import { useProfileWrite } from './actions';

function tutorFields(profile: Profile) {
    const {
        version,
        headline,
        biography,
        rate,
        unit,
        timezone,
        experience,
        pairs,
        teaching_language,
        method,
        format,
        accommodation,
        availability,
    } = profile;
    return {
        version,
        headline,
        biography,
        rate,
        unit,
        timezone,
        experience,
        pairs,
        teaching_language,
        method,
        format,
        accommodation,
        availability,
        area: format.includes('formatInPerson')
            ? profile.area.filter((code) => code !== 'areaNationwide')
            : [],
        qualifications: profile.qualifications.map(
            ({ id, title, institution, field, completed_on }) => ({
                ...(id !== null ? { id } : {}),
                title,
                institution,
                field,
                completed_on,
            }),
        ),
    };
}

export function useDraft(profile: Profile) {
    const { t } = useLanguage();
    const { errors } = usePage().props;
    const [draft, setDraft] = useState<Profile | null>(null);
    const data = draft ?? profile;
    const dirty =
        draft !== null && JSON.stringify(profile) !== JSON.stringify(draft);
    const conflict = !!errors.version || data.version !== profile.version;

    // Keep a failed save paired with its original revision and local values.
    useEffect(() => {
        if (!dirty) return;
        function warn(e: BeforeUnloadEvent) {
            if (document.documentElement.style.visibility !== 'hidden')
                e.preventDefault();
        }
        const stop = router.on('before', (e) => {
            const { method, only } = e.detail.visit;
            if (
                method === 'get' &&
                !only.length &&
                !window.confirm(t('contentLeave'))
            )
                e.preventDefault();
        });
        window.addEventListener('beforeunload', warn);
        return () => {
            stop();
            window.removeEventListener('beforeunload', warn);
        };
    }, [dirty, t]);

    function change(fields: Partial<Profile>) {
        setDraft((current) => ({ ...(current ?? profile), ...fields }));
    }
    return { data, dirty, change, conflict, cancel: () => setDraft(null) };
}

export type Draft = ReturnType<typeof useDraft>;

export function Editor({
    draft,
    kind,
    children,
}: {
    draft: Draft;
    kind: ProfileKind;
    children: ReactNode;
}) {
    const { data, dirty, conflict, cancel } = draft;
    const { version, display_name, introduction } = data;
    const { busy, send } = useProfileWrite();
    const { t } = useLanguage();
    const disabled = busy || conflict || (!dirty && version > 0);
    const save = () => {
        if (disabled) return;
        if (kind === 'basic')
            send('/profile', { version, display_name, introduction });
        else send('/profile/tutor', tutorFields(data));
    };
    const controls = (
        <div className="flex flex-wrap items-center gap-3">
            <Button
                type="submit"
                data-test={kind + '-save'}
                aria-busy={busy}
                disabled={disabled}
            >
                <Save aria-hidden />
                {t('save')}
            </Button>
            {dirty && (
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={cancel}
                >
                    {t('cancel')}
                </Button>
            )}
        </div>
    );
    return (
        <form
            noValidate
            onSubmit={(e) => {
                e.preventDefault();
                save();
            }}
            className="space-y-5"
        >
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                <div
                    role="status"
                    className="min-w-0 flex-1 basis-44 text-sm font-medium"
                >
                    <p>
                        {t('revision')}{' '}
                        <span data-test="profile-version">{version}</span>
                    </p>
                    <p className="font-semibold text-link">
                        {t(
                            busy
                                ? 'loading'
                                : dirty
                                  ? 'contentUnsaved'
                                  : conflict
                                    ? 'contentStale'
                                    : version
                                      ? 'vSaved'
                                      : 'prDraft',
                        )}
                    </p>
                </div>
                {controls}
            </div>
            <fieldset disabled={busy} className="space-y-5">
                <legend className="sr-only">
                    {t(kind === 'basic' ? 'prBasic' : 'prTutor')}
                </legend>
                {children}
            </fieldset>
            {kind === 'tutor' && (
                <div className="flex flex-wrap justify-end gap-3">
                    <Button type="submit" disabled={disabled} aria-busy={busy}>
                        <Save aria-hidden />
                        {t('save')}
                    </Button>
                </div>
            )}
        </form>
    );
}
