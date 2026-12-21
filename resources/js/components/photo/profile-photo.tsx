import { router, usePage } from '@inertiajs/react';
import { Camera, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';
import type { User } from '@/types';
import CropControls, { initialCrop } from './crop-controls';
import type { Selection } from './crop-controls';
import { photoFailure, sendPhoto } from './photo-request';
import ProfileAvatar from './profile-avatar';

export default function ProfilePhoto({
    user,
    children,
}: PropsWithChildren<{ user: User }>) {
    const { t, format } = useLanguage();
    const { workspace } = usePage().props;
    const [revision, setRevision] = useState<number | null>(null);
    const [selection, setSelection] = useState<Selection | null>(null);
    const [crop, setCrop] = useState(initialCrop);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setFailure] = useState<ReturnType<
        typeof photoFailure
    > | null>(null);
    const [notice, setNotice] = useState<'photoSaved' | 'photoRemoved' | null>(
        null,
    );
    const input = useRef<HTMLInputElement>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const request = useRef<XMLHttpRequest | null>(null);
    const preview = useRef<HTMLImageElement | null>(null);
    const busy = progress !== null;
    const stale = revision !== null && revision !== user.photoRevision;
    const failure = stale ? 'photoStale' : error;

    useEffect(
        () => () => {
            if (request.current) {
                request.current.onloadend = null;
                request.current.abort();
            }
            if (preview.current) {
                URL.revokeObjectURL(preview.current.src);
                preview.current = null;
            }
        },
        [],
    );

    function clear() {
        if (preview.current) URL.revokeObjectURL(preview.current.src);
        preview.current = null;
        setSelection(null);
        setCrop(initialCrop);
        setFailure(null);
        setNotice(null);
    }

    function close() {
        clear();
        setRevision(null);
        requestAnimationFrame(() => trigger.current?.focus());
    }

    function choose(file?: File) {
        if (!file) return;
        clear();
        if (file.size > 2 * 1024 * 1024) return setFailure('photoTooLarge');
        if (!['image/png', 'image/webp', 'image/jpeg'].includes(file.type))
            return setFailure('photoInvalid');
        const image = new Image();
        preview.current = image;
        image.onload = () => {
            if (preview.current !== image) return;
            const { naturalWidth: width, naturalHeight: height } = image;
            if (Math.max(width, height) > 8192 || width * height > 12000000)
                return setFailure('photoInvalid');
            setSelection({ file, url: image.src, width, height });
        };
        image.onerror = () => {
            if (preview.current === image) setFailure('photoInvalid');
        };
        image.src = URL.createObjectURL(file);
    }

    function save(version: number, remove: boolean) {
        if (request.current || (!selection && !remove)) return;
        setProgress(remove ? 100 : 0);
        setFailure(null);
        setNotice(null);
        request.current = sendPhoto(
            user.id,
            version,
            selection ? { file: selection.file, crop } : null,
            setProgress,
            (status) => {
                request.current = null;
                setProgress(null);
                if (status === 200 || status === 409) {
                    router.reload({ only: ['auth', 'unreadCount'] });
                }
                if (status !== 200) return setFailure(photoFailure(status));
                close();
                setNotice(remove ? 'photoRemoved' : 'photoSaved');
            },
        );
    }

    return (
        <section className="section">
            <Heading
                title={t('photoTitle')}
                description={t(
                    workspace?.category === 'member'
                        ? 'prPhotoHint'
                        : 'photoPrivacy',
                )}
            />
            <div className="flex flex-wrap items-center gap-3">
                <ProfileAvatar className="size-20 text-2xl" />
                <Button
                    type="button"
                    variant="outline"
                    data-test="photo-open"
                    ref={trigger}
                    aria-expanded={revision !== null}
                    disabled={busy || stale}
                    aria-describedby={
                        failure ? 'photo-formats photo-error' : 'photo-formats'
                    }
                    onClick={() => {
                        if (revision === null) {
                            clear();
                            setRevision(user.photoRevision);
                        }
                        input.current?.click();
                    }}
                >
                    <Camera aria-hidden />
                    {t(
                        revision !== null
                            ? 'photoChoose'
                            : user.photo
                              ? 'photoChange'
                              : 'photoAdd',
                    )}
                </Button>
                <input
                    ref={input}
                    hidden
                    type="file"
                    id="photo-file"
                    accept="image/jpeg,image/png,image/webp"
                    aria-label={t('photoChoose')}
                    aria-invalid={!!failure}
                    aria-describedby={failure ? 'photo-error' : 'photo-formats'}
                    onChange={(event) => {
                        choose(event.target.files?.[0]);
                        event.target.value = '';
                    }}
                />
                {user.photo && revision === null && (
                    <RemovePhoto
                        disabled={busy}
                        revision={user.photoRevision}
                        remove={(version) => save(version, true)}
                    />
                )}
            </div>
            <p id="photo-formats" className="text-sm text-muted-foreground">
                {t('photoFormats')}
            </p>
            {selection && (
                <CropControls
                    crop={crop}
                    selection={selection}
                    onChange={setCrop}
                    disabled={busy}
                />
            )}
            {failure && (
                <p
                    data-test="photo-error"
                    id="photo-error"
                    role="alert"
                    className="font-medium text-destructive-foreground"
                >
                    {t(failure)}
                </p>
            )}
            <div role="status" aria-atomic="true" className="empty:hidden">
                {notice && (
                    <span className="font-medium text-success">
                        {t(notice)}
                    </span>
                )}
                {progress !== null &&
                    (progress === 100 ? (
                        t('photoProcessing')
                    ) : (
                        <label className="flex flex-wrap items-center gap-2">
                            {t('photoUploading')}{' '}
                            {format.percent(progress / 100)}
                            <progress
                                className="max-w-full min-w-0"
                                value={progress}
                                max={100}
                            />
                        </label>
                    ))}
            </div>
            {revision !== null && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        data-test="photo-save"
                        disabled={
                            !selection ||
                            busy ||
                            revision !== user.photoRevision
                        }
                        onClick={() => save(revision, false)}
                    >
                        {t('photoSave')}
                    </Button>
                    <Button
                        type="button"
                        data-test="photo-cancel"
                        disabled={busy}
                        variant="outline"
                        onClick={close}
                    >
                        {t('cancel')}
                    </Button>
                </div>
            )}
            {revision === null && children}
        </section>
    );
}

function RemovePhoto({
    remove,
    revision,
    disabled,
}: {
    remove: (revision: number) => void;
    revision: number;
    disabled: boolean;
}) {
    const { t } = useLanguage();
    const version = useRef(revision);
    return (
        <Dialog
            onOpenChange={(open) => {
                if (open) version.current = revision;
            }}
        >
            <DialogTrigger asChild>
                <Button
                    data-test="photo-remove"
                    type="button"
                    variant="ghost"
                    className="text-destructive-foreground"
                    disabled={disabled}
                >
                    <Trash2 aria-hidden />
                    {t('photoRemove')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('photoRemove')}</DialogTitle>
                    <DialogDescription>{t('photoConfirm')}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline" type="button">
                            {t('cancel')}
                        </Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button
                            data-test="photo-confirm"
                            variant="destructive"
                            type="button"
                            onClick={() => remove(version.current)}
                        >
                            {t('photoRemove')}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
