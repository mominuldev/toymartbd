import { useId, useRef, useState, type ReactNode } from 'react';
import { FilmStripIcon, ImageIcon, MicrophoneIcon, TrashIcon, UploadSimpleIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { IconButton } from '@/components/ui/IconButton';
import { ApiError } from '@/lib/api';
import { MediaPickerModal, type InsertFailure } from '@/features/media/picker';
import type { Media } from '@/features/media/api';
import { blockedChannels, useUploadMediaFile, type InboxMediaFile, type MediaChannels } from './api';
import { VoiceRecorder } from './VoiceRecorder';

/** A library photo as the editor holds it. */
export type PickedPhoto = { id: number; url: string | null; filename: string };
/** An uploaded voice note or video as the editor holds it. */
export type PickedFile = Pick<InboxMediaFile, 'id' | 'kind' | 'url' | 'mime' | 'filename' | 'size_bytes' | 'duration_ms' | 'channels'>;

const duration = (ms: number | null | undefined): string | null => {
    if (ms == null) return null;
    const total = Math.round(ms / 1000);
    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
};

function Frame({ title, error, onRemove, removeLabel, children }: { title: string; error?: string; onRemove: () => void; removeLabel: string; children: ReactNode }) {
    return (
        <div className="flex flex-col rounded-sm border border-line-default bg-surface">
            <div className="flex items-center gap-2 border-b border-line-default bg-subtle px-3 py-1.5">
                <span className="flex-1 t-admin-caption-strong text-fg-secondary">{title}</span>
                <IconButton type="button" size="sm" aria-label={removeLabel} onClick={onRemove}>
                    <TrashIcon size={16} aria-hidden />
                </IconButton>
            </div>
            <div className="flex flex-col gap-2 p-3">
                {children}
                {error && <p className="t-admin-caption text-feedback-danger">{error}</p>}
            </div>
        </div>
    );
}

/** F1b: a photo message — one raster image from the media library (an SVG or PDF cannot go in a chat). */
export function PhotoMessage({ n, photo, error, onPick, onRemove }: { n: number; photo: PickedPhoto | null; error?: string; onPick: (p: PickedPhoto) => void; onRemove: () => void }) {
    const { t } = useI18n();
    const [picking, setPicking] = useState(false);

    const insert = async (picked: Media[]): Promise<InsertFailure[]> => {
        const media = picked[0];
        if (!media) return [];
        if (media.processing_status !== 'ready') return [{ media, reason: t('inboxMedia.image.notReady') }];
        onPick({ id: media.id, url: media.urls.medium ?? media.urls.thumb, filename: media.filename });
        setPicking(false);
        return [];
    };

    return (
        <Frame title={t('inboxMedia.message.image', { n })} error={error} onRemove={onRemove} removeLabel={t('savedReplies.message.remove', { n })}>
            <div className="flex flex-wrap items-center gap-3">
                <span className="grid size-20 shrink-0 place-items-center overflow-hidden rounded-sm border border-line-default bg-subtle">
                    {photo?.url ? <img src={photo.url} alt="" className="size-full object-cover" /> : <ImageIcon size={24} aria-hidden className="text-fg-tertiary" />}
                </span>
                <span className="flex min-w-0 flex-1 flex-col gap-1">
                    {photo && <span className="truncate t-admin-body-strong text-fg-primary">{photo.filename}</span>}
                    <span className="t-admin-caption text-fg-tertiary">{t('inboxMedia.image.hint')}</span>
                </span>
                <Button type="button" size="sm" variant="outline" onClick={() => setPicking(true)}>
                    {photo ? t('inboxMedia.image.change') : t('inboxMedia.image.choose')}
                </Button>
            </div>
            {picking && (
                <MediaPickerModal
                    context={{ title: t('inboxMedia.image.pickerTitle'), multiple: false, max: 1, kinds: ['image'], defaultFolder: null, allowSvg: false }}
                    onInsert={insert}
                    onClose={() => setPicking(false)}
                />
            )}
        </Frame>
    );
}

/** The channels this file cannot reach, as one sentence; nothing when it reaches all of them. */
export function ChannelWarning({ channels }: { channels: MediaChannels }) {
    const { t } = useI18n();
    const blocked = blockedChannels(channels);
    if (blocked.length === 0) return null;
    return (
        <p className="rounded-xs bg-warning-subtle px-3 py-2 t-admin-caption text-fg-primary">
            {t('inboxMedia.channels.not', { channels: blocked.map((c) => t(`inboxMedia.channel.${c}` as MessageKey)).join(', ') })}
        </p>
    );
}

/**
 * F1b: a video or voice-note message — an uploaded file, or (voice note) one recorded here. The server checks
 * the type by content and says which channels take it; a warning names the ones that do not.
 */
export function FileMessage({ n, kind, file, error, onChange, onRemove }: { n: number; kind: 'audio' | 'video'; file: PickedFile | null; error?: string; onChange: (f: PickedFile) => void; onRemove: () => void }) {
    const { t } = useI18n();
    const inputId = useId();
    const input = useRef<HTMLInputElement>(null);
    const upload = useUploadMediaFile();
    const [failure, setFailure] = useState<string | null>(null);

    const send = (blob: Blob, durationMs: number | null, recorded: boolean) => {
        setFailure(null);
        upload.mutate(
            { kind, file: blob, durationMs, recorded },
            {
                onSuccess: (stored) => onChange(stored),
                onError: (e) => setFailure(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.detail ?? t('inboxMedia.file.failed')) : t('inboxMedia.file.failed')),
            },
        );
    };

    const length = duration(file?.duration_ms);

    return (
        <Frame title={t(kind === 'audio' ? 'inboxMedia.message.audio' : 'inboxMedia.message.video', { n })} error={failure ?? error} onRemove={onRemove} removeLabel={t('savedReplies.message.remove', { n })}>
            {file && (
                <div className="flex flex-col gap-2">
                    {kind === 'audio' ? (
                        <audio controls preload="none" src={file.url} className="w-full" aria-label={file.filename} />
                    ) : (
                        <video controls preload="metadata" src={file.url} className="max-h-48 w-full rounded-sm bg-subtle" aria-label={file.filename} />
                    )}
                    <p className="t-admin-caption text-fg-secondary tabular">
                        {file.filename} · {t('inboxMedia.file.size', { size: (file.size_bytes / 1048576).toFixed(1) })}
                        {length ? ` · ${length}` : ''}
                    </p>
                    <ChannelWarning channels={file.channels} />
                </div>
            )}
            <div className="flex flex-wrap items-center gap-2">
                <input
                    ref={input}
                    id={inputId}
                    type="file"
                    className="sr-only"
                    accept={kind === 'audio' ? 'audio/*,.m4a,.mp3,.aac,.ogg,.webm,.wav,.amr' : 'video/mp4,.mp4'}
                    onChange={(e) => {
                        const picked = e.target.files?.[0];
                        if (picked) send(picked, null, false);
                        e.target.value = '';
                    }}
                />
                <Button type="button" size="sm" variant="outline" disabled={upload.isPending} onClick={() => input.current?.click()}>
                    <UploadSimpleIcon size={16} aria-hidden />
                    {file ? t('inboxMedia.file.replace') : t(kind === 'audio' ? 'inboxMedia.file.upload.audio' : 'inboxMedia.file.upload.video')}
                </Button>
                {upload.isPending && (
                    <span role="status" className="t-admin-caption text-fg-secondary">
                        {t('inboxMedia.file.uploading')}
                    </span>
                )}
            </div>
            <p className="t-admin-caption text-fg-tertiary">{t(kind === 'audio' ? 'inboxMedia.file.hint.audio' : 'inboxMedia.file.hint.video')}</p>
            {kind === 'audio' && <VoiceRecorder disabled={upload.isPending} onRecorded={(blob, ms) => send(blob, ms, true)} />}
        </Frame>
    );
}

/** A file in the preview, the `/` picker or a thread bubble: the photo, a player, or an icon line when there is no URL. */
export function AttachmentView({ type, url, name }: { type: 'image' | 'video' | 'audio'; url: string | null; name: string }) {
    const { t } = useI18n();
    const label = t(`inboxMedia.preview.${type}` as MessageKey);
    if (url && type === 'image') return <img src={url} alt={label} className="max-h-48 max-w-full rounded-sm object-contain" />;
    if (url && type === 'video') return <video controls preload="metadata" src={url} className="max-h-48 max-w-full rounded-sm" aria-label={name || label} />;
    if (url && type === 'audio') return <audio controls preload="none" src={url} className="w-64 max-w-full" aria-label={name || label} />;
    const Icon = type === 'image' ? ImageIcon : type === 'video' ? FilmStripIcon : MicrophoneIcon;
    return (
        <span className="flex items-center gap-2 t-admin-body text-fg-primary">
            <Icon size={16} aria-hidden className="text-fg-brand" />
            {label}
        </span>
    );
}
