import { useEffect, useLayoutEffect, useRef, useState, type Dispatch, type DragEvent, type KeyboardEvent, type PointerEvent, type ReactNode, type SetStateAction } from 'react';
import {
    ArrowLeftIcon,
    ArrowRightIcon,
    ArrowsClockwiseIcon,
    CropIcon,
    DotsSixVerticalIcon,
    ImageIcon,
    StarIcon,
    TrashIcon,
    WarningCircleIcon,
    WarningIcon,
} from '@phosphor-icons/react';
import { Button } from '@/components/ui/Button';
import { IconButton } from '@/components/ui/IconButton';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { useI18n } from '@/i18n/I18nProvider';
import { ApiError } from '@/lib/api';
import {
    ACCEPTED_TYPES,
    MAX_BYTES,
    MAX_IMAGES,
    imageEditCount,
    noImageEdits,
    patchVideo,
    uploadImage,
    uploadVideo,
    useCropImage,
    useInvalidateImages,
    useProductImages,
    useUpdateImage,
    type ImageEdits,
    type TileId,
    type ProductImage,
} from './api';
import { useQueryClient } from '@tanstack/react-query';
import { CropDialog } from './CropDialog';
import { hasVideo, videoProblem, VideoLinkAdder, VideoTile, VIDEO_TYPES, type VideoSlot } from './VideoTile';

export interface ImageUploaderProps {
    productId: number;
    variants: Array<{ id: number; label: string }>;
    disabled?: boolean;
    /** Used for the auto-composed alt placeholder ("{product} — image {n}"). */
    productName?: string;
    /** Rendered beside the title — the product form puts "Choose from library" here. */
    headerAction?: ReactNode;
    /** Deleted and replaced images, saved with the product: the parent holds them until then. */
    edits: ImageEdits;
    onEditsChange: Dispatch<SetStateAction<ImageEdits>>;
    /** Opens the media library to choose what takes this tile's place. */
    onReplace: (target: number | 'video') => void;
    /** The product's one video: a tile after the images, added through the same drop area. Omitted: images only. */
    video?: VideoSlot;
}

type Upload = { key: string; kind: 'image' | 'video'; file: File; loaded: number; error: string | null };

/** Five actions share the bar: full size when there is room, narrower on a small tile. */
const tileButton = 'min-w-0 max-w-8 flex-1';

/** After a delete the next tile slides under the pointer: a double click must not take that one too. */
const DELETE_GUARD_MS = 500;

/** These tiles in the wanted order; one it does not know follows at the end. */
const arrange = (tiles: TileId[], wanted: TileId[] | null): TileId[] => (wanted ? [...wanted.filter((id) => tiles.includes(id)), ...tiles.filter((id) => !wanted.includes(id))] : tiles);

/** How long the tiles take to slide aside; the next one waits for it, so nothing jitters under the pointer. */
const SLIDE_MS = 180;
const SLIDE_ID = 'tile-slide';

const refusal = (error: unknown): string => (error instanceof ApiError ? (error.fieldError('file') ?? error.problem.detail ?? error.problem.title) : String(error));

const megabytes = (bytes: number) => `${(bytes / 1048576).toFixed(1)} MB`;

export function hasCompleteAlt(image: Pick<ProductImage, 'alt_text' | 'alt_text_bn'>): boolean {
    return Boolean(image.alt_text?.trim()) && Boolean(image.alt_text_bn?.trim());
}

/**
 * Figma ImageUploader 201:1035 (spec A8, P4-CAT-06). Owns its queries
 * (`['products', id, 'images']`) and invalidates `['products', id]` after every write.
 *
 * Reorder: drag a tile (the others make room while it moves), or focus its handle and use Space / arrow keys / Space; below
 * `lg` the Figma 768 "Move left / Move right" buttons act on the selected tile.
 * Alt text saves on blur. Order, Delete and Replace wait for the product's save (`edits`). Uploads go one request per file, with progress. A video dropped or
 * picked with the images becomes the product's one video, a tile that moves among them (`video`).
 */
export function ImageUploader({ productId, variants, disabled = false, productName, headerAction, edits, onEditsChange, onReplace, video }: ImageUploaderProps) {
    const { t } = useI18n();
    const query = useProductImages(productId);
    const client = useQueryClient();
    const invalidate = useInvalidateImages(productId);
    const update = useUpdateImage(productId);
    const crop = useCropImage(productId);

    const stored = [...(query.data ?? [])].sort((a, b) => a.position - b.position);
    // Every tile in display order: the images by position, the video after `video.position` of them,
    // then as the form has moved them since.
    const order: TileId[] = stored.map((i) => i.id);
    if (video && hasVideo(video)) order.splice(Math.min(video.position ?? order.length, order.length), 0, 'video');
    const saved = order.filter((id) => id === 'video' || !edits.removed.includes(id));
    const tiles = arrange(saved, edits.order);
    const images = tiles.flatMap((id) => stored.find((i) => i.id === id) ?? []);
    // As the server will do it: without its primary image, the first one left leads.
    const primaryId = (images.find((i) => i.is_primary) ?? images[0])?.id;
    const [uploads, setUploads] = useState<Upload[]>([]);
    const [dragOver, setDragOver] = useState(false);
    const [dragId, setDragId] = useState<TileId | null>(null);
    /** The order shown while a tile is dragged; the drop puts it into `edits`. */
    const [preview, setPreview] = useState<TileId[] | null>(null);
    const dragging = useRef<TileId | null>(null);
    const lastShift = useRef(-Infinity);
    const items = useRef(new Map<TileId, HTMLLIElement>());
    const places = useRef(new Map<TileId, { x: number; y: number }>());
    const shownOrder = useRef('');
    const [lifted, setLifted] = useState<TileId | null>(null);
    const [selected, setSelected] = useState<TileId | null>(null);
    const [announcement, setAnnouncement] = useState('');
    const [cropping, setCropping] = useState<ProductImage | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const lastDelete = useRef(-Infinity);
    const handles = useRef(new Map<TileId, HTMLButtonElement>());

    const pending = uploads.filter((u) => u.kind === 'image' && u.error === null).length;
    const hasOne = video !== undefined && hasVideo(video);
    // A new video takes the place of the one there; only one goes up at a time.
    const videoFree = video !== undefined && edits.video === null && !uploads.some((u) => u.kind === 'video' && u.error === null);
    // An image waiting to be deleted still holds its place on the server.
    const room = MAX_IMAGES - stored.length - pending;
    const edited = imageEditCount(edits);
    const editNotes: string[] = [];
    if (edits.removed.length > 0) editNotes.push(t('images.willDelete', { count: edits.removed.length }));
    const swapped = Object.keys(edits.replaced).length;
    if (swapped > 0) editNotes.push(t('images.willReplace', { count: swapped }));
    if (edits.order) editNotes.push(t('images.willReorder'));
    if (edits.video) editNotes.push(t('images.willReplaceVideo'));
    if (edits.videoRemoved) editNotes.push(t('images.willDeleteVideo'));
    editNotes.push(t('images.untilSaved'));
    const full = room <= 0;
    if (full && edits.removed.length > 0) editNotes.push(t('images.saveForRoom'));
    const missingAlt = images.filter((i) => !hasCompleteAlt(i)).length;

    const shown = arrange(tiles, preview);

    // When the order changes, every tile slides from its old place to the new one.
    useLayoutEffect(() => {
        const moved = shownOrder.current !== '' && shownOrder.current !== shown.join();
        shownOrder.current = shown.join();
        const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;
        for (const id of places.current.keys()) if (!items.current.has(id)) places.current.delete(id);
        for (const [id, node] of items.current) {
            const from = places.current.get(id);
            const to = { x: node.offsetLeft, y: node.offsetTop };
            places.current.set(id, to);
            if (!moved || still || !from || (from.x === to.x && from.y === to.y)) continue;
            node.animate?.([{ transform: `translate(${from.x - to.x}px, ${from.y - to.y}px)` }, { transform: 'none' }], { id: SLIDE_ID, duration: SLIDE_MS, easing: 'ease-out' });
        }
    });

    // Keep keyboard focus on the moved tile's handle after the list re-renders.
    const imageOrder = tiles.join();
    useEffect(() => {
        if (lifted !== null) handles.current.get(lifted)?.focus();
    }, [lifted, imageOrder]);

    async function sendVideo(id: number, file: File, onProgress: (loaded: number) => void) {
        const { video_file } = await uploadVideo(id, file, onProgress);
        patchVideo(client, id, { video_file });
        // The one marked for deletion is gone; the save must not delete the new one.
        onEditsChange((current) => ({ ...current, videoRemoved: false }));
    }

    /** Why this file cannot be a product image (UX only; the server checks the bytes), or null. */
    function imageProblem(file: File): string | null {
        if (file.type !== '' && !(ACCEPTED_TYPES as readonly string[]).includes(file.type)) return t('images.wrongType');
        return file.size > MAX_BYTES ? t('images.tooLarge', { size: megabytes(file.size) }) : null;
    }

    /** False for the second click of a double click: another tile is under the pointer by then. */
    function startDelete(id: TileId): boolean {
        const now = performance.now();
        if (now - lastDelete.current < DELETE_GUARD_MS) return false;
        lastDelete.current = now;
        const index = tiles.indexOf(id);
        // Focus stays in the list: on the neighbour's handle, never on another delete button.
        const neighbour = tiles[index + 1] ?? tiles[index - 1];
        if (neighbour !== undefined) handles.current.get(neighbour)?.focus();
        return true;
    }

    /** No confirmation (owner, 2027-01-02): the tile goes at once, the image itself when the product is saved. */
    function deleteImage(id: number) {
        if (!startDelete(id)) return;
        setAnnouncement(t('images.deleted', { n: images.findIndex((i) => i.id === id) + 1 }));
        const { [id]: _media, ...replaced } = edits.replaced;
        onEditsChange({ ...edits, removed: [...edits.removed, id], replaced });
    }

    /** The video likewise: an uploaded or library file goes with the save, and a link is a field of the form. */
    function deleteVideo() {
        if (!video || !startDelete('video')) return;
        setAnnouncement(t('images.willDeleteVideo'));
        if (!video.file) return video.onLinkChange('');
        // Its place goes with it; images left in their saved order are no change.
        const kept = edits.order?.filter((id) => id !== 'video') ?? null;
        const order = kept?.join() === saved.filter((id) => id !== 'video').join() ? null : kept;
        onEditsChange({ ...edits, video: null, videoRemoved: video.stored === true, order });
    }

    function addFiles(files: File[]) {
        if (disabled) return;
        let free = room;
        let freeVideo = videoFree;
        const next: Upload[] = files.map((file) => {
            if (video && file.type.startsWith('video/')) {
                const problem = videoProblem(file);
                const error = problem ? t(problem, { size: megabytes(file.size) }) : freeVideo ? null : t('images.videoOnlyOne');
                if (error === null) freeVideo = false;
                return { key: crypto.randomUUID(), kind: 'video', file, loaded: 0, error };
            }
            const error = imageProblem(file) ?? (free <= 0 ? t('images.tooMany', { max: MAX_IMAGES }) : null);
            if (error === null) free -= 1;
            return { key: crypto.randomUUID(), kind: 'image', file, loaded: 0, error };
        });
        setUploads((current) => [...current, ...next]);

        for (const item of next.filter((u) => u.error === null)) {
            const send = item.kind === 'video' ? sendVideo : uploadImage;
            send(productId, item.file, (loaded) => setUploads((cur) => cur.map((u) => (u.key === item.key ? { ...u, loaded } : u))))
                .then(() => {
                    if (item.kind === 'image') void invalidate();
                    setUploads((cur) => cur.filter((u) => u.key !== item.key));
                })
                .catch((error: unknown) => {
                    setUploads((cur) => cur.map((u) => (u.key === item.key ? { ...u, error: refusal(error) } : u)));
                });
        }
    }

    function move(id: TileId, by: number) {
        const from = tiles.indexOf(id);
        const to = Math.max(0, Math.min(tiles.length - 1, from + by));
        if (from < 0 || from === to) return;
        const next = tiles.filter((i) => i !== id);
        next.splice(to, 0, id);
        // Moved back to where everything was: nothing to save.
        onEditsChange({ ...edits, order: next.join() === saved.join() ? null : next });
        setAnnouncement(t(id === 'video' ? 'images.videoMoved' : 'images.moved', { from: from + 1, to: to + 1, total: tiles.length }));
    }

    function onHandleKey(event: KeyboardEvent<HTMLButtonElement>, id: TileId) {
        if (event.key === ' ' || event.key === 'Enter') {
            event.preventDefault();
            const index = tiles.indexOf(id);
            if (lifted === id) {
                setLifted(null);
                setAnnouncement(t('images.dropped', { to: index + 1 }));
            } else {
                setLifted(id);
                setAnnouncement(t(id === 'video' ? 'images.videoLifted' : 'images.lifted', { n: index + 1, total: tiles.length }));
            }
        } else if (lifted === id && (event.key === 'ArrowLeft' || event.key === 'ArrowUp')) {
            event.preventDefault();
            move(id, -1);
        } else if (lifted === id && (event.key === 'ArrowRight' || event.key === 'ArrowDown')) {
            event.preventDefault();
            move(id, 1);
        } else if (event.key === 'Escape' && lifted !== null) {
            setLifted(null);
        }
    }

    /** The dragged tile takes this tile's place, at once; the others close up around it. */
    function shiftTo(target: TileId): TileId[] {
        const id = dragging.current;
        if (id === null || id === target) return shown;
        const next = shown.filter((i) => i !== id);
        next.splice(shown.indexOf(target), 0, id);
        setPreview(next);
        return next;
    }

    function makeRoom(event: DragEvent, target: TileId) {
        if (dragging.current === null) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        const now = performance.now();
        // A tile still sliding away under the pointer is not one the user moved to: it would flip back.
        const sliding = (items.current.get(target)?.getAnimations?.() ?? []).some((a) => a.id === SLIDE_ID);
        if (dragging.current === target || sliding || now - lastShift.current < SLIDE_MS) return;
        lastShift.current = now;
        shiftTo(target);
    }

    /** Dropped on a tile, or (no target) elsewhere in the panel: what is shown is what is saved. */
    function drop(event: DragEvent, target?: TileId) {
        const id = dragging.current;
        if (id === null) return;
        event.preventDefault();
        event.stopPropagation();
        // What is shown counts: a neighbour may still be sliding away under the pointer.
        const by = (target === undefined || preview !== null ? shown : shiftTo(target)).indexOf(id) - tiles.indexOf(id);
        dragging.current = null;
        setDragId(null);
        setPreview(null);
        move(id, by);
    }

    function saveAlt(image: ProductImage, key: 'alt_text' | 'alt_text_bn', value: string) {
        const next = value.trim() === '' ? null : value.trim();
        if (next === (image[key] ?? null)) return;
        update.mutate({ id: image.id, patch: { [key]: next } });
    }

    /** What makes a tile draggable, selectable and a drop target; image and video alike. */
    const tileProps = (id: TileId) => ({
        draggable: !disabled,
        ref: (node: HTMLLIElement | null) => {
            if (node) items.current.set(id, node);
            else items.current.delete(id);
        },
        onDragStart: (event: DragEvent) => {
            dragging.current = id;
            event.dataTransfer.effectAllowed = 'move';
            // After the browser has taken its picture of the tile: the faded look is for the gap it leaves.
            requestAnimationFrame(() => setDragId(dragging.current));
        },
        // Without a drop (Escape, or let go outside the list) everything goes back.
        onDragEnd: () => {
            if (dragging.current !== null) setPreview(null);
            dragging.current = null;
            setDragId(null);
        },
        // A text field is for selecting text, never for picking the tile up.
        onPointerDownCapture: (event: PointerEvent<HTMLLIElement>) => {
            event.currentTarget.draggable = !disabled && (event.target as Element).closest('input, select, textarea') === null;
        },
        // On entering too: over a text field the browser sends the first dragover late.
        onDragEnter: (event: DragEvent) => makeRoom(event, id),
        onDragOver: (event: DragEvent) => makeRoom(event, id),
        onDrop: (event: DragEvent) => drop(event, id),
        onFocusCapture: () => setSelected(id),
        onClick: () => setSelected(id),
        'aria-current': selected === id ? ('true' as const) : undefined,
    });

    const handleProps = (id: TileId) => ({
        ref: (node: HTMLButtonElement | null) => {
            if (node) handles.current.set(id, node);
            else handles.current.delete(id);
        },
        'aria-pressed': lifted === id,
        disabled: disabled || tiles.length < 2,
        onKeyDown: (event: KeyboardEvent<HTMLButtonElement>) => onHandleKey(event, id),
        onBlur: () => lifted === id && setLifted(null),
    });

    const isFileDrag = (event: DragEvent) => Array.from(event.dataTransfer.types).includes('Files');

    return (
        <section
            aria-label={t('images.region')}
            className="flex flex-col gap-4 rounded-md border border-line-default bg-surface p-5 shadow-e1"
            // The whole panel takes a dragged tile, on entering too: let go while a tile slides from under
            // the pointer, or just outside the list, the browser would otherwise cancel the drop.
            onDragEnter={(event) => {
                if (dragging.current !== null) event.preventDefault();
            }}
            onDragOver={(event) => {
                if (dragging.current !== null) event.preventDefault();
                else if (!disabled && isFileDrag(event)) {
                    event.preventDefault();
                    setDragOver(true);
                }
            }}
            onDragLeave={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setDragOver(false);
            }}
            onDrop={(event) => {
                if (dragging.current !== null) return drop(event);
                if (!isFileDrag(event)) return;
                event.preventDefault();
                setDragOver(false);
                addFiles(Array.from(event.dataTransfer.files));
            }}
        >
            <div className="flex items-center gap-2">
                <h2 className="min-w-0 flex-1 t-admin-section text-fg-primary">{t('images.title', { count: images.length, max: MAX_IMAGES })}</h2>
                {headerAction}
            </div>

            <div className="@container">
                <ul
                    className="grid grid-cols-2 gap-4 @md:grid-cols-3 @2xl:grid-cols-4"
                >
                    {shown.map((tile) => {
                        if (tile === 'video') {
                            return (
                                video && (
                                    <VideoTile
                                        key="video"
                                        video={video}
                                        disabled={disabled}
                                        onRemove={deleteVideo}
                                        onReplace={() => onReplace('video')}
                                        className={`${dragId === 'video' ? 'opacity-40' : ''}`}
                                        lifted={lifted === 'video'}
                                        item={tileProps('video')}
                                        handle={{ ...handleProps('video'), 'aria-label': t('images.videoReorder') }}
                                    />
                                )
                            );
                        }
                        const index = images.findIndex((i) => i.id === tile);
                        const image = images[index];
                        if (!image) return null;
                        const n = index + 1;
                        const newMedia = edits.replaced[image.id];
                        const isPrimary = image.id === primaryId;
                        const complete = hasCompleteAlt(image);
                        const missingLang = !image.alt_text?.trim() ? t('images.lang.en') : t('images.lang.bn');
                        return (
                            <li
                                key={image.id}
                                className={`flex min-w-0 flex-col gap-2 ${dragId === image.id ? 'opacity-40' : ''}`}
                                {...tileProps(image.id)}
                            >
                                <div
                                    className={`relative aspect-square overflow-hidden rounded-sm bg-subtle ${
                                        isPrimary ? 'border-2 border-brand' : 'border border-line-default'
                                    } ${lifted === image.id ? 'shadow-e3' : ''}`}
                                >
                                    {newMedia ? (
                                        newMedia.urls.thumb ? (
                                            <img src={newMedia.urls.thumb} alt={newMedia.alt_text ?? newMedia.filename} draggable={false} className="size-full object-cover" />
                                        ) : (
                                            <span className="grid size-full place-items-center t-admin-caption text-fg-tertiary">{t('images.processing')}</span>
                                        )
                                    ) : image.processing_status === 'ready' && image.urls.thumb ? (
                                        <picture>
                                            {image.srcset.avif && <source type="image/avif" srcSet={image.srcset.avif} sizes="(min-width: 1024px) 11rem, 50vw" />}
                                            <img
                                                src={image.urls.thumb}
                                                srcSet={image.srcset.webp ?? undefined}
                                                sizes="(min-width: 1024px) 11rem, 50vw"
                                                width={image.width ?? undefined}
                                                height={image.height ?? undefined}
                                                alt={image.alt_text ?? ''}
                                                draggable={false}
                                                className="size-full object-cover"
                                            />
                                        </picture>
                                    ) : (
                                        <div className="grid size-full place-items-center p-2 text-center">
                                            {image.processing_status === 'failed' ? (
                                                <span className="flex flex-col items-center gap-1 t-admin-caption text-fg-primary">
                                                    <WarningCircleIcon size={20} aria-hidden className="text-feedback-danger" />
                                                    {t('images.failed')}
                                                </span>
                                            ) : (
                                                <span className="t-admin-caption text-fg-tertiary" role="status">
                                                    {image.processing_status === 'processing' ? t('images.processing') : ''}
                                                    {image.processing_status !== 'processing' && <ImageIcon size={28} aria-hidden className="text-fg-tertiary" />}
                                                </span>
                                            )}
                                        </div>
                                    )}

                                    {isPrimary && (
                                        <span className="absolute start-1.5 top-1.5 rounded-xs bg-brand px-2 py-0.5 t-admin-caption-strong text-fg-on-brand">
                                            {t('images.primary')}
                                        </span>
                                    )}
                                    {!complete && (
                                        <span
                                            className="absolute end-2 top-2 rounded-full bg-surface p-1"
                                            title={t('images.altMissing', { lang: missingLang })}
                                        >
                                            <WarningIcon size={16} aria-hidden className="text-feedback-warning" />
                                            <span className="sr-only">{t('images.altMissing', { lang: missingLang })}</span>
                                        </span>
                                    )}

                                    {newMedia && (
                                        <span className="absolute start-1.5 bottom-10.5 rounded-xs bg-surface px-2 py-0.5 t-admin-caption-strong text-fg-primary shadow-e1">{t('images.notSaved')}</span>
                                    )}
                                    <div className="absolute inset-x-0 bottom-0 flex h-9 justify-center gap-0.5 bg-surface p-1">
                                        <IconButton
                                            size="sm"
                                            aria-label={t('images.crop', { n })}
                                            disabled={disabled || newMedia !== undefined || image.processing_status !== 'ready'}
                                            className={tileButton}
                                            onClick={() => setCropping(image)}
                                        >
                                            <CropIcon size={16} aria-hidden />
                                        </IconButton>
                                        <IconButton
                                            size="sm"
                                            aria-label={isPrimary ? t('images.isPrimary', { n }) : t('images.makePrimary', { n })}
                                            aria-pressed={isPrimary}
                                            className={tileButton}
                                            disabled={disabled}
                                            onClick={() => !isPrimary && update.mutate({ id: image.id, patch: { is_primary: true } })}
                                        >
                                            <StarIcon size={16} aria-hidden />
                                        </IconButton>
                                        <IconButton
                                            {...handleProps(image.id)}
                                            size="sm"
                                            aria-label={t('images.reorder', { n })}
                                            className={`cursor-grab ${tileButton}`}
                                        >
                                            <DotsSixVerticalIcon size={16} aria-hidden />
                                        </IconButton>
                                        <IconButton
                                            size="sm"
                                            aria-label={t('images.replace', { n })}
                                            title={t('images.replace', { n })}
                                            disabled={disabled}
                                            className={tileButton}
                                            onClick={() => onReplace(image.id)}
                                        >
                                            <ArrowsClockwiseIcon size={16} aria-hidden />
                                        </IconButton>
                                        <IconButton
                                            size="sm"
                                            aria-label={t('images.delete', { n })}
                                            title={t('images.delete', { n })}
                                            disabled={disabled}
                                            className={tileButton}
                                            onClick={() => deleteImage(image.id)}
                                        >
                                            <TrashIcon size={16} aria-hidden />
                                        </IconButton>
                                    </div>
                                </div>

                                <Input
                                    key={`en-${image.id}-${image.alt_text ?? ''}`}
                                    size="sm"
                                    aria-label={t('images.altEn', { n })}
                                    aria-invalid={!image.alt_text?.trim() || undefined}
                                    defaultValue={image.alt_text ?? ''}
                                    placeholder={t('images.altPlaceholder', { product: productName ?? '', n }).replace(/^ — /, '')}
                                    maxLength={255}
                                    className="text-ellipsis"
                                    disabled={disabled}
                                    onBlur={(event) => saveAlt(image, 'alt_text', event.target.value)}
                                />
                                <Input
                                    key={`bn-${image.id}-${image.alt_text_bn ?? ''}`}
                                    size="sm"
                                    lang="bn"
                                    aria-label={t('images.altBn', { n })}
                                    aria-invalid={!image.alt_text_bn?.trim() || undefined}
                                    defaultValue={image.alt_text_bn ?? ''}
                                    placeholder={t('images.altBnMissing')}
                                    maxLength={255}
                                    className="text-ellipsis"
                                    disabled={disabled}
                                    onBlur={(event) => saveAlt(image, 'alt_text_bn', event.target.value)}
                                />
                                {variants.length > 0 && (
                                    <Select
                                        size="sm"
                                        aria-label={t('images.variant', { n })}
                                        value={image.variant_id ?? ''}
                                        disabled={disabled}
                                        onChange={(event) =>
                                            update.mutate({ id: image.id, patch: { variant_id: event.target.value === '' ? null : Number(event.target.value) } })
                                        }
                                    >
                                        <option value="">{t('images.variantAll')}</option>
                                        {variants.map((variant) => (
                                            <option key={variant.id} value={variant.id}>
                                                {variant.label}
                                            </option>
                                        ))}
                                    </Select>
                                )}
                            </li>
                        );
                    })}

                    {uploads.map((item) => {
                        const percent = Math.round((item.loaded / Math.max(item.file.size, 1)) * 100);
                        return (
                            <li key={item.key} className="flex min-w-0 flex-col gap-2">
                                <div
                                    className={`relative grid aspect-square place-items-center overflow-hidden rounded-sm bg-subtle p-2 text-center ${
                                        item.error ? 'border border-line-danger' : 'border border-line-default'
                                    }`}
                                >
                                    {item.error ? (
                                        <div className="flex flex-col items-center gap-1" role="alert">
                                            <WarningCircleIcon size={20} aria-hidden className="text-feedback-danger" />
                                            <p className="t-admin-caption text-fg-primary">{item.error}</p>
                                            <p className="truncate t-admin-caption text-fg-tertiary">{item.file.name}</p>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setUploads((cur) => cur.filter((u) => u.key !== item.key))}
                                            >
                                                {t('images.remove')}
                                            </Button>
                                        </div>
                                    ) : (
                                        <>
                                            <p className="t-admin-caption text-fg-primary" role="status">
                                                {t('images.uploading', { percent, size: megabytes(item.file.size) })}
                                            </p>
                                            <div
                                                role="progressbar"
                                                aria-valuemin={0}
                                                aria-valuemax={100}
                                                aria-valuenow={percent}
                                                aria-label={item.file.name}
                                                className="absolute inset-x-0 bottom-0 h-1 bg-line-default"
                                            >
                                                <div className="h-full bg-brand transition-[width]" style={{ width: `${percent}%` }} />
                                            </div>
                                        </>
                                    )}
                                </div>
                            </li>
                        );
                    })}

                    {!disabled && (room > 0 || videoFree) && (
                        <li className={`flex flex-col gap-2 ${images.length + uploads.length === 0 ? 'col-span-full' : ''}`}>
                            <button
                                type="button"
                                onClick={() => fileInput.current?.click()}
                                className={`flex w-full flex-col items-center justify-center gap-1.5 rounded-sm border-(length:--tm-border-width-control) px-2 py-3 transition-colors duration-150 ease-standard ${
                                    images.length + uploads.length === 0 ? 'h-45' : ''
                                } ${dragOver ? 'border-solid border-brand bg-brand-subtle' : 'border-dashed border-line-strong bg-subtle hover:bg-brand-subtle'}`}
                            >
                                <ImageIcon size={28} aria-hidden className="text-fg-secondary" />
                                <span className="t-admin-body-strong text-fg-primary">{dragOver ? t('images.dropActive') : t(!videoFree ? 'images.add' : !hasOne ? 'images.addWithVideo' : room > 0 ? 'images.addOrReplaceVideo' : 'images.videoReplace')}</span>
                                <span className="t-admin-caption text-fg-tertiary">{t('images.drop')}</span>
                            </button>
                            <input
                                ref={fileInput}
                                type="file"
                                multiple
                                accept={[...ACCEPTED_TYPES, ...(videoFree ? VIDEO_TYPES : [])].join(',')}
                                className="sr-only"
                                tabIndex={-1}
                                aria-hidden
                                data-testid="image-file-input"
                                onChange={(event) => {
                                    addFiles(Array.from(event.target.files ?? []));
                                    event.target.value = '';
                                }}
                            />
                            {video && videoFree && !hasOne && <VideoLinkAdder onAdd={video.onLinkChange} />}
                        </li>
                    )}
                </ul>
            </div>

            {edited > 0 && (
                <div className="flex flex-wrap items-center gap-2 rounded-sm border border-line-default bg-subtle px-3 py-2" role="status">
                    <p className="min-w-0 flex-1 t-admin-caption text-fg-primary">
                        {editNotes.join(' ')}
                    </p>
                    <Button variant="ghost" size="sm" disabled={disabled} onClick={() => onEditsChange(noImageEdits)}>
                        {t('images.undoEdits')}
                    </Button>
                </div>
            )}

            {tiles.length > 1 && !disabled && (
                <div className="flex flex-wrap items-center gap-2 lg:hidden">
                    <Button variant="outline" size="sm" disabled={selected === null || tiles[0] === selected} onClick={() => selected !== null && move(selected, -1)}>
                        <ArrowLeftIcon size={16} aria-hidden />
                        {t('images.moveLeft')}
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={selected === null || tiles[tiles.length - 1] === selected}
                        onClick={() => selected !== null && move(selected, 1)}
                    >
                        <ArrowRightIcon size={16} aria-hidden />
                        {t('images.moveRight')}
                    </Button>
                    <span className="t-admin-caption text-fg-tertiary">{t('images.touchHint')}</span>
                </div>
            )}

            {missingAlt > 0 && (
                <p className="flex items-start gap-1 t-admin-caption text-fg-primary" data-testid="alt-required">
                    <WarningIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-warning" />
                    {t('images.altRequired', { count: missingAlt })}
                </p>
            )}
            <p className="t-admin-caption text-fg-tertiary">{t('images.help')}</p>
            {video && <p className="t-admin-caption text-fg-tertiary">{t('images.videoHelp')}</p>}

            <p className="sr-only" aria-live="polite">
                {announcement}
            </p>

            {cropping && (
                <CropDialog
                    image={cropping}
                    pending={crop.isPending}
                    onClose={() => setCropping(null)}
                    onApply={(rect) => crop.mutate({ id: cropping.id, rect }, { onSuccess: () => setCropping(null) })}
                />
            )}
        </section>
    );
}
