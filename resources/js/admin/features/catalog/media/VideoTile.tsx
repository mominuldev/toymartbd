import { useState, type ComponentProps } from 'react';
import { ArrowsClockwiseIcon, DotsSixVerticalIcon, LinkSimpleIcon, TrashIcon, VideoCameraIcon, WarningCircleIcon } from '@phosphor-icons/react';
import { Button } from '@/components/ui/Button';
import { IconButton } from '@/components/ui/IconButton';
import { Input } from '@/components/ui/Input';
import { useI18n } from '@/i18n/I18nProvider';

/** The product's one video, shown as a tile of the image list. */
export interface VideoSlot {
    /** The uploaded file (or, before the product exists, the one waiting to be uploaded). It plays instead of a link. */
    file: { name: string; url: string | null } | null;
    /** The saved product has a video file, also while the form holds a replacement or its removal. */
    stored?: boolean;
    /** A YouTube, Facebook, Instagram or .mp4 / .webm link: part of the product document, saved with the form. */
    link: string;
    linkError?: string;
    /** How many images come before it; null or omitted: after them all. */
    position?: number | null;
    onLinkChange: (link: string) => void;
}

/** QuickTime too: with H.264 inside (CapCut, iPhone "most compatible") the server takes it as MP4. */
export const VIDEO_TYPES = ['video/mp4', 'video/webm', 'video/quicktime', 'video/x-m4v'] as const;
export const MAX_VIDEO_BYTES = 50 * 1024 * 1024;

export const hasVideo = (video: VideoSlot): boolean => video.file !== null || video.link !== '';

/** Why this file cannot be the product's video (UX only; the server checks the bytes), or null. */
export function videoProblem(file: File): 'images.videoWrongType' | 'images.videoTooLarge' | null {
    if (!(VIDEO_TYPES as readonly string[]).includes(file.type)) return 'images.videoWrongType';
    return file.size > MAX_VIDEO_BYTES ? 'images.videoTooLarge' : null;
}

type TileProps = {
    video: VideoSlot;
    disabled: boolean;
    onRemove: () => void;
    /** Opens the file chooser; the new upload takes this video's place. */
    onReplace?: () => void;
    className?: string;
    lifted?: boolean;
    /** Drag, drop and selection, from the uploader. */
    item?: ComponentProps<'li'>;
    /** The reorder handle; omitted where the list has no order yet (a new product). */
    handle?: ComponentProps<typeof IconButton>;
};

export function VideoTile({ video, disabled, onRemove, onReplace, className = '', lifted = false, item, handle }: TileProps) {
    const { t } = useI18n();
    const label = video.file?.name ?? video.link;
    return (
        <li className={`flex min-w-0 flex-col gap-2 ${className}`} {...item}>
            <div className={`relative aspect-square overflow-hidden rounded-sm border bg-subtle ${video.linkError && !video.file ? 'border-line-danger' : 'border-line-default'} ${lifted ? 'shadow-e3' : ''}`}>
                {video.file?.url ? (
                    <video src={video.file.url} controls playsInline preload="metadata" aria-label={t('images.videoPreview')} className="h-[calc(100%-2.25rem)] w-full object-contain" />
                ) : (
                    <span className="grid h-[calc(100%-2.25rem)] w-full place-items-center">
                        <VideoCameraIcon size={28} aria-hidden className="text-fg-tertiary" />
                    </span>
                )}
                <span className="pointer-events-none absolute start-1.5 top-1.5 rounded-xs bg-surface px-2 py-0.5 t-admin-caption-strong text-fg-primary shadow-e1">{t('images.video')}</span>
                <div className="absolute inset-x-0 bottom-0 flex h-9 justify-center gap-0.5 bg-surface p-1">
                    {handle && (
                        <IconButton {...handle} aria-label={handle['aria-label']} size="sm" className="cursor-grab">
                            <DotsSixVerticalIcon size={16} aria-hidden />
                        </IconButton>
                    )}
                    {onReplace && (
                        <IconButton size="sm" aria-label={t('images.videoReplace')} title={t('images.videoReplace')} disabled={disabled} onClick={onReplace}>
                            <ArrowsClockwiseIcon size={16} aria-hidden />
                        </IconButton>
                    )}
                    <IconButton size="sm" aria-label={t('images.videoRemove')} disabled={disabled} onClick={onRemove}>
                        <TrashIcon size={16} aria-hidden />
                    </IconButton>
                </div>
            </div>
            <p className="truncate t-admin-caption text-fg-secondary" title={label}>
                {label}
            </p>
            {video.linkError && !video.file && (
                <p role="alert" className="flex items-start gap-1 t-admin-caption text-fg-primary">
                    <WarningCircleIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-danger" />
                    {video.linkError}
                </p>
            )}
        </li>
    );
}

/** "Add a video link" under the add tile: opens one input in place. Not a <form> — it sits inside the product form. */
export function VideoLinkAdder({ onAdd }: { onAdd: (link: string) => void }) {
    const { t } = useI18n();
    const [value, setValue] = useState<string | null>(null);
    if (value === null) {
        return (
            <Button variant="ghost" size="sm" onClick={() => setValue('')}>
                <LinkSimpleIcon size={16} aria-hidden />
                {t('images.videoLinkAdd')}
            </Button>
        );
    }
    const link = value.trim();
    const add = () => {
        if (link === '') return;
        onAdd(link);
        setValue(null);
    };
    return (
        <div className="flex flex-col gap-2">
            <Input
                size="sm"
                type="url"
                autoFocus
                aria-label={t('images.videoLink')}
                placeholder={t('images.videoLinkHint')}
                value={value}
                onChange={(event) => setValue(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault(); // never submits the product form
                        add();
                    } else if (event.key === 'Escape') setValue(null);
                }}
            />
            <div className="flex gap-2">
                <Button variant="outline" size="sm" disabled={link === ''} onClick={add}>
                    {t('images.videoLinkSave')}
                </Button>
                <Button variant="ghost" size="sm" onClick={() => setValue(null)}>
                    {t('common.cancel')}
                </Button>
            </div>
        </div>
    );
}
