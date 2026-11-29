import { DownloadSimpleIcon, WarningCircleIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import type { InboxMessage } from './api';
import { AttachmentView } from './savedReplies/MediaMessage';

type Media = NonNullable<InboxMessage['inbound_media']>[number];

/**
 * F1c: the photos, videos, voice notes and files a customer sent. The server copies each to our own private
 * storage first (Meta's links expire) and says how it may be shown (`show`, from the file's real content);
 * anything that is not a plain photo, video or sound is only ever a download.
 */
export function InboundMedia({ media }: { media: Media[] }) {
    return (
        <ul className="flex flex-col gap-2">
            {media.map((m) => (
                <li key={m.id}>
                    <One media={m} />
                </li>
            ))}
        </ul>
    );
}

function One({ media: m }: { media: Media }) {
    const { t } = useI18n();

    if (m.status === 'pending') {
        return (
            <p role="status" className="t-admin-body text-fg-secondary italic">
                {t(`inboxMedia.inbound.pending.${m.type}` as MessageKey)}
            </p>
        );
    }
    if (m.status === 'failed' || !m.url) {
        return (
            <p className="flex items-start gap-2 t-admin-body text-fg-secondary">
                <WarningCircleIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-warning" />
                {t(
                    m.failure === 'too_large'
                        ? 'inboxMedia.inbound.tooLarge'
                        : m.failure === 'expired'
                          ? 'inboxMedia.inbound.expired'
                          : (`inboxMedia.inbound.failed.${m.type}` as MessageKey),
                )}
            </p>
        );
    }
    if (m.show === 'image') {
        return (
            <a href={m.url} target="_blank" rel="noreferrer" aria-label={t('inboxMedia.thread.open')} className="inline-block">
                <AttachmentView type="image" url={m.url} name={m.name ?? ''} />
            </a>
        );
    }
    if (m.show === 'video' || m.show === 'audio') return <AttachmentView type={m.show} url={m.url} name={m.name ?? ''} />;

    return (
        <a href={m.url} download className="inline-flex max-w-full items-center gap-2 t-admin-body text-fg-brand underline">
            <DownloadSimpleIcon size={16} aria-hidden className="shrink-0" />
            <span className="min-w-0 truncate">{m.name ?? t('inboxMedia.inbound.file')}</span>
            {m.size_bytes !== null && <span className="shrink-0 t-admin-caption tabular">{t('inboxMedia.file.size', { size: (m.size_bytes / 1048576).toFixed(1) })}</span>}
        </a>
    );
}
