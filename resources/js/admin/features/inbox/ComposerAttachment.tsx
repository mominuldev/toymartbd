import { useRef, useState } from 'react';
import { MicrophoneIcon, PaperclipIcon, XIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { IconButton } from '@/components/ui/IconButton';
import { ApiError } from '@/lib/api';
import type { Channel } from './api';
import { useUploadMediaFile, type InboxMediaFile } from './savedReplies/api';
import { AttachmentView } from './savedReplies/MediaMessage';
import { VoiceRecorder } from './savedReplies/VoiceRecorder';

type Kind = InboxMediaFile['kind'];

/** What the picked file is sent as; null when a chat cannot carry it. The server checks the real content. */
export function kindOf(file: Pick<File, 'name' | 'type'>): Kind | null {
    const type = file.type.toLowerCase();
    if (type.startsWith('image/')) return 'image';
    if (type.startsWith('video/')) return 'video';
    if (type.startsWith('audio/') || /\.(m4a|mp3|aac|ogg|webm|wav|amr)$/i.test(file.name)) return 'audio';
    return null;
}

/** The server's answer for this chat's channel (`channels`): the send endpoint refuses the same files. */
export const canCarry = (file: InboxMediaFile, channel: Channel): boolean => channel !== 'web_form' && file.channels[channel];

/**
 * F1c: attach one photo, video or voice note to a reply, or record one. It is uploaded at once through the
 * saved replies' upload endpoint and sent with the reply; a format this chat's channel cannot carry is
 * refused here, and again by the server before anything is queued. Mount with `key={conversation id}`: an
 * upload still running when staff open another chat must never land there.
 */
export function ComposerAttachment({
    channel,
    file,
    uploading,
    onFile,
    onUploading,
}: {
    channel: Channel;
    file: InboxMediaFile | null;
    uploading: boolean;
    onFile: (file: InboxMediaFile | null) => void;
    onUploading: (uploading: boolean) => void;
}) {
    const { t } = useI18n();
    const input = useRef<HTMLInputElement>(null);
    const upload = useUploadMediaFile();
    const [recording, setRecording] = useState(false);
    const [failure, setFailure] = useState<string | null>(null);

    const send = (kind: Kind | null, blob: Blob, durationMs: number | null, recorded: boolean) => {
        if (kind === null) {
            setFailure(t('inboxMedia.compose.wrongType'));
            return;
        }
        setFailure(null);
        onUploading(true);
        upload.mutate(
            { kind, file: blob, durationMs, recorded },
            {
                onSuccess: (stored) => {
                    setRecording(false);
                    onFile(stored);
                },
                onError: (e) => setFailure(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.detail ?? t('inboxMedia.file.failed')) : t('inboxMedia.file.failed')),
                onSettled: () => onUploading(false),
            },
        );
    };

    return (
        <div className="flex flex-col gap-2">
            {file ? (
                <div className="flex flex-col gap-2 rounded-sm bg-subtle px-3 py-2">
                    <div className="flex items-center gap-2">
                        <span className="min-w-0 flex-1 truncate t-admin-caption-strong text-fg-primary">{file.filename}</span>
                        <IconButton type="button" size="sm" aria-label={t('inboxMedia.compose.remove')} onClick={() => onFile(null)}>
                            <XIcon size={14} aria-hidden />
                        </IconButton>
                    </div>
                    <AttachmentView type={file.kind} url={file.url} name={file.filename} />
                    {!canCarry(file, channel) && (
                        <p role="alert" className="t-admin-caption text-feedback-danger">
                            {t('inboxMedia.compose.refused', { channel: t((channel === 'web_form' ? 'inbox.channel.web_form' : `inboxMedia.channel.${channel}`) as MessageKey) })}
                        </p>
                    )}
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-1">
                    <input
                        ref={input}
                        type="file"
                        className="sr-only"
                        tabIndex={-1}
                        aria-label={t('inboxMedia.compose.attach')}
                        accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,audio/*,.m4a,.mp3,.aac,.ogg,.wav,.amr"
                        onChange={(e) => {
                            const picked = e.target.files?.[0];
                            if (picked) send(kindOf(picked), picked, null, false);
                            e.target.value = '';
                        }}
                    />
                    <Button type="button" size="sm" variant="ghost" disabled={uploading} onClick={() => input.current?.click()}>
                        <PaperclipIcon size={16} aria-hidden />
                        {t('inboxMedia.compose.attach')}
                    </Button>
                    <Button type="button" size="sm" variant="ghost" disabled={uploading} aria-expanded={recording} onClick={() => setRecording((open) => !open)}>
                        <MicrophoneIcon size={16} aria-hidden />
                        {t('inboxMedia.preview.audio')}
                    </Button>
                    {uploading && (
                        <span role="status" className="t-admin-caption text-fg-secondary">
                            {t('inboxMedia.file.uploading')}
                        </span>
                    )}
                </div>
            )}
            {recording && !file && <VoiceRecorder disabled={uploading} onRecorded={(blob, ms) => send('audio', blob, ms, true)} />}
            {failure && (
                <p role="alert" className="t-admin-caption text-feedback-danger">
                    {failure}
                </p>
            )}
        </div>
    );
}
