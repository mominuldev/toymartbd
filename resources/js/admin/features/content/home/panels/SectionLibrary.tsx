import { useEffect, useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';
import { useI18n } from '@/i18n/I18nProvider';
import { SearchField } from '@/components/ui/SearchField';
import type { BlockType } from '../api';
import { typeLabel } from '../content';
import type { Point } from '../editor/types';
import { LIBRARY_GROUPS, matchesSearch, typeAbout } from './library';
import { Schematic } from './Schematic';
import { typeIcons } from './typeIcons';
import { countText } from './count';

type Props = {
    onAdd: (type: BlockType) => void;
    /** The pointer while a section is dragged; `null` when the drag is called off. */
    onDrag: (point: Point | null, type: BlockType) => void;
    onDrop: (point: Point, type: BlockType) => void;
};

/** Less than this is a click with an unsteady hand. */
const DRAG_AFTER = 6;

function LibraryItem({ type, onAdd, onDrag, onDrop }: Props & { type: BlockType }) {
    const { t } = useI18n();
    const start = useRef<(Point & { moved: boolean }) | null>(null);
    const dragged = useRef(false);
    const [ghost, setGhost] = useState<Point | null>(null);
    const latest = useRef(onDrag);
    latest.current = onDrag;
    const dragging = ghost !== null;
    const TypeIcon = typeIcons[type];

    useEffect(() => {
        if (!dragging) return;
        const cancel = () => {
            start.current = null;
            setGhost(null);
            latest.current(null, type);
        };
        const onKey = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            event.preventDefault();
            cancel();
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [dragging, type]);

    // The list can close mid-drag (another tab, read-only): the canvas must not keep its line.
    useEffect(
        () => () => {
            if (start.current?.moved) latest.current(null, type);
        },
        [type],
    );

    const end = (event: ReactPointerEvent, cancelled: boolean) => {
        const from = start.current;
        start.current = null;
        setGhost(null);
        if (!from?.moved) return;
        if (cancelled) onDrag(null, type);
        else onDrop({ x: event.clientX, y: event.clientY }, type);
    };

    return (
        <>
            <button
                type="button"
                aria-label={t('homeBuilder.addType', { type: t(typeLabel(type)) })}
                aria-describedby={`about-${type}`}
                title={t(typeAbout(type))}
                onPointerDown={(event) => {
                    dragged.current = false;
                    // Touch scrolls the list; there a tap adds the section.
                    if (event.button !== 0 || event.pointerType === 'touch') return;
                    start.current = { x: event.clientX, y: event.clientY, moved: false };
                    // Captured, the pointer keeps reporting here while it is over the canvas's iframe.
                    event.currentTarget.setPointerCapture?.(event.pointerId);
                }}
                onPointerMove={(event) => {
                    const from = start.current;
                    if (!from) return;
                    const point = { x: event.clientX, y: event.clientY };
                    if (!from.moved && Math.hypot(point.x - from.x, point.y - from.y) < DRAG_AFTER) return;
                    from.moved = true;
                    dragged.current = true;
                    setGhost(point);
                    onDrag(point, type);
                }}
                onPointerUp={(event) => end(event, false)}
                onPointerCancel={(event) => end(event, true)}
                onClick={(event) => {
                    // A drag ends with a click on the same button; one from the keyboard has no detail.
                    const ended = dragged.current && event.detail > 0;
                    dragged.current = false;
                    if (!ended) onAdd(type);
                }}
                className="flex size-full cursor-grab touch-manipulation flex-col gap-1.5 rounded-sm border border-line-default bg-surface p-1.5 text-start hover:border-line-strong"
            >
                <Schematic type={type} />
                <span className="flex items-start gap-1.5 px-0.5 pb-0.5 t-admin-caption-strong text-fg-primary">
                    <TypeIcon size={14} aria-hidden className="mt-px shrink-0 text-fg-secondary" />
                    <span className="min-w-0">{t(typeLabel(type))}</span>
                </span>
            </button>
            <span id={`about-${type}`} className="sr-only">
                {t(typeAbout(type))}
            </span>
            {ghost && (
                <span aria-hidden style={{ left: ghost.x, top: ghost.y }} className="pointer-events-none fixed z-50 flex translate-x-3 -translate-y-1/2 items-center gap-2 rounded-sm border border-brand bg-surface-raised px-3 py-2 t-admin-body-strong text-fg-primary shadow-e3">
                    <TypeIcon size={16} />
                    {t(typeLabel(type))}
                </span>
            )}
        </>
    );
}

/** Every section type with a picture of its shape: click to add it, or drag it to its place on the page. */
export function SectionLibrary({ onAdd, onDrag, onDrop }: Props) {
    const { t, locale } = useI18n();
    const [search, setSearch] = useState('');
    const groups = LIBRARY_GROUPS.map((group) => ({ key: group.key, types: group.types.filter((type) => matchesSearch(type, search, locale)) })).filter((group) => group.types.length > 0);
    const found = groups.reduce((sum, group) => sum + group.types.length, 0);

    return (
        <div className="flex flex-col gap-4">
            <SearchField label={t('builder.library.search')} placeholder={t('builder.library.search')} value={search} onChange={(e) => setSearch(e.target.value)} />
            <p role="status" className={found === 0 ? 't-admin-body text-fg-secondary' : 'sr-only'}>
                {search.trim() === '' ? '' : found === 0 ? t('builder.library.none') : countText(t, 'builder.library.found', found)}
            </p>
            {groups.map((group) => (
                <section key={group.key} aria-labelledby={`library-${group.key}`} className="flex flex-col gap-2">
                    <h3 id={`library-${group.key}`} className="t-admin-body-strong text-fg-primary">
                        {t(`builder.library.${group.key}`)}
                    </h3>
                    <ul className="grid grid-cols-2 gap-2">
                        {group.types.map((type) => (
                            <li key={type} className="min-w-0">
                                <LibraryItem type={type} onAdd={onAdd} onDrag={onDrag} onDrop={onDrop} />
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
            <p className="t-admin-caption text-fg-secondary">{t('builder.library.hint')}</p>
        </div>
    );
}
