import { useRef, useState, type DragEvent, type KeyboardEvent } from 'react';
import { ArrowDownIcon, ArrowUpIcon, ClockIcon, CopyIcon, DotsSixVerticalIcon, EyeIcon, EyeSlashIcon, TrashIcon, WarningCircleIcon, WarningIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { ActionMenu, type ActionMenuItem } from '@/components/ui/ActionMenu';
import { Button } from '@/components/ui/Button';
import { tabClass } from '@/components/ui/Tabs';
import { blockTitle, typeLabel } from './content';
import type { EditorBlock, SectionListProps } from './editor/types';
import { moved } from './fields';
import { SectionLibrary } from './panels/SectionLibrary';
import { typeIcons } from './panels/typeIcons';
import { blockSummary, isDormant } from './summary';
import { countText } from './panels/count';

type ListTab = 'outline' | 'add';

/**
 * Figma B · 26 "Sections" column (241:44127) in two tabs: the page's outline, and the library of
 * sections to add.
 */
export function SectionList(props: SectionListProps) {
    const { t } = useI18n();
    const [tab, setTab] = useState<ListTab>('outline');
    const outlineTab = useRef<HTMLButtonElement>(null);
    const shown: ListTab = props.readOnly ? 'outline' : tab;
    const tabs = [
        { key: 'outline', label: t('builder.outline') },
        { key: 'add', label: t('homeBuilder.addSection') },
    ] as const;

    return (
        <div className="relative flex h-full flex-col border-e border-line-default bg-surface">
            {!props.readOnly && (
                <div role="tablist" aria-label={t('builder.sectionTabs')} className="flex shrink-0 gap-0.5 border-b border-line-default px-4 pt-2">
                    {tabs.map(({ key, label }) => (
                        <button key={key} ref={key === 'outline' ? outlineTab : undefined} type="button" role="tab" id={`sections-tab-${key}`} aria-selected={shown === key} aria-controls="sections-panel" onClick={() => setTab(key)} className={tabClass(shown === key)}>
                            {label}
                        </button>
                    ))}
                </div>
            )}
            <div id="sections-panel" role={props.readOnly ? undefined : 'tabpanel'} aria-labelledby={props.readOnly ? undefined : `sections-tab-${shown}`} className="min-h-0 flex-1 overflow-y-auto p-4">
                {shown === 'outline' ? (
                    <Outline {...props} onLibrary={() => setTab('add')} />
                ) : (
                    <SectionLibrary
                        onAdd={(type) => {
                            props.onAdd(type);
                            // The new section is shown in the outline; the pressed button goes away with the library.
                            setTab('outline');
                            outlineTab.current?.focus();
                        }}
                        onDrag={props.onLibraryDrag}
                        onDrop={props.onLibraryDrop}
                    />
                )}
            </div>
        </div>
    );
}

function focusIn(root: HTMLElement | null, selector: string): void {
    root?.querySelector<HTMLElement>(selector)?.focus();
}

/**
 * PageBuilderSection rows (201:1716): drag handle, type icon on bg/subtle, name + summary, a badge
 * for problems, the visibility eye, and a menu with the other actions. Selected: bg/brand-subtle
 * with a 2px bg/brand border. A dormant row (off, not yet started, ended) is tertiary with
 * eye-slash and the clock glyph.
 *
 * Reorder by mouse (HTML5 drag and drop), from the row's menu, or by keyboard on the handle: Space
 * lifts, ↑/↓ move, Space drops (saved), Escape cancels — each step announced in a polite live region.
 */
function Outline({ blocks, selectedId, readOnly, problems, onSelect, onReorder, onToggle, onDuplicate, onRemove, onLibrary }: SectionListProps & { onLibrary: () => void }) {
    const { t, locale } = useI18n();
    const [lifted, setLifted] = useState<{ id: string; from: number; order: string[] } | null>(null);
    const [dragging, setDragging] = useState<string | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const [announcement, setAnnouncement] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);
    const list = useRef<HTMLOListElement>(null);

    const byId = new Map(blocks.map((b) => [b.uuid, b]));
    const ids = blocks.map((b) => b.uuid);
    // A section added or removed while one is lifted makes the lifted order stale: let go of it.
    const lift = lifted && lifted.order.length === ids.length && lifted.order.every((id) => byId.has(id)) ? lifted : null;
    const order = lift?.order ?? ids;
    const nameOf = (block: EditorBlock) => block.label || blockTitle(block) || t(typeLabel(block.type));

    function onHandleKey(event: KeyboardEvent<HTMLButtonElement>, block: EditorBlock) {
        if (readOnly) return;
        const total = order.length;
        const index = order.indexOf(block.uuid);
        const name = nameOf(block);

        if (event.key === ' ' || event.key === 'Enter') {
            event.preventDefault();
            if (!lift) {
                setLifted({ id: block.uuid, from: index, order });
                setAnnouncement(t('homeBuilder.lifted', { name, position: index + 1, total }));
            } else {
                const changed = lift.order.join() !== ids.join();
                setLifted(null);
                setAnnouncement(t('homeBuilder.dropped', { name, position: index + 1, total }));
                if (changed) onReorder(lift.order);
            }
            return;
        }
        if (!lift) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setLifted(null);
            setAnnouncement(t('homeBuilder.cancelled', { name, position: lift.from + 1 }));
            return;
        }
        const step = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;
        if (step === 0) return;
        event.preventDefault();
        const from = lift.order.indexOf(lift.id);
        const to = from + step;
        if (to < 0 || to >= total) return;
        setLifted({ ...lift, order: moved(order, from, to) });
        setAnnouncement(t('homeBuilder.moved', { name: nameOf(byId.get(lift.id) ?? block), position: to + 1, total }));
        // Moving the row in the page can drop the focus from its handle.
        const handle = event.currentTarget;
        requestAnimationFrame(() => handle.isConnected && handle.focus());
    }

    function onDrop(event: DragEvent<HTMLLIElement>, targetId: string) {
        event.preventDefault();
        const moving = dragging;
        setDragging(null);
        setOver(null);
        if (moving === null || moving === targetId) return;
        onReorder(moved(order, order.indexOf(moving), order.indexOf(targetId)));
    }

    const move = (block: EditorBlock, index: number, to: number) => {
        onReorder(moved(order, index, to));
        setAnnouncement(t('homeBuilder.moved', { name: nameOf(block), position: to + 1, total: order.length }));
        // The menu item is gone and the row has moved: back to the row's menu button, where it is now.
        requestAnimationFrame(() => focusIn(list.current, `[data-row="${block.uuid}"] [aria-haspopup="menu"]`));
    };
    const actions = (block: EditorBlock, index: number): ActionMenuItem[] => [
        ...(index > 0 ? [{ key: 'up', label: t('builder.moveUp'), icon: <ArrowUpIcon size={16} aria-hidden />, onSelect: () => move(block, index, index - 1) }] : []),
        ...(index < order.length - 1 ? [{ key: 'down', label: t('builder.moveDown'), icon: <ArrowDownIcon size={16} aria-hidden />, onSelect: () => move(block, index, index + 1) }] : []),
        { key: 'duplicate', label: t('homeBuilder.duplicate'), icon: <CopyIcon size={16} aria-hidden />, onSelect: () => onDuplicate(block.uuid) },
        {
            key: 'delete',
            label: t('homeBuilder.delete'),
            icon: <TrashIcon size={16} aria-hidden />,
            danger: true,
            onSelect: () => {
                onRemove(block.uuid);
                heading.current?.focus(); // the row, and the menu button in it, are gone
            },
        },
    ];

    return (
        <div className="flex flex-col gap-2">
            <h2 ref={heading} id="home-sections" tabIndex={-1} className="t-admin-overline text-fg-tertiary uppercase outline-none">
                {t('homeBuilder.sections', { count: blocks.length })}
            </h2>
            <p id="home-sections-hint" className="sr-only">
                {t('homeBuilder.reorderHint')}
            </p>
            <p aria-live="polite" className="sr-only">
                {announcement}
            </p>
            {blocks.length === 0 && <p className="t-admin-body text-fg-secondary">{t(readOnly ? 'builder.emptyReadOnly' : 'builder.empty')}</p>}
            <ol ref={list} aria-labelledby="home-sections" className="flex flex-col gap-2">
                {order.map((id, index) => {
                    const block = byId.get(id);
                    if (!block) return null;
                    const selected = id === selectedId;
                    const dormant = isDormant(block);
                    const TypeIcon = dormant && (block.starts_at || block.ends_at) ? ClockIcon : typeIcons[block.type];
                    const name = nameOf(block);
                    const own = problems.filter((p) => p.uuid === id);
                    const failing = own.some((p) => p.severity === 'error');
                    const target = over === id && dragging !== null && dragging !== id ? (order.indexOf(dragging) < index ? 'after' : 'before') : null;
                    return (
                        <li
                            key={id}
                            data-row={id}
                            draggable={!readOnly}
                            onDragStart={() => setDragging(id)}
                            onDragOver={(e) => {
                                if (readOnly || dragging === null) return;
                                e.preventDefault();
                                if (over !== id) setOver(id);
                            }}
                            onDrop={(e) => onDrop(e, id)}
                            onDragEnd={() => {
                                setDragging(null);
                                setOver(null);
                            }}
                            className={`relative flex items-center gap-2 rounded-sm py-2 ps-2 pe-1 ${selected ? 'border-2 border-brand bg-brand-subtle' : 'border border-line-default bg-surface'} ${lift?.id === id || dragging === id ? 'shadow-e3' : ''}`}
                        >
                            {target && <span aria-hidden className={`absolute inset-x-0 h-0.5 rounded-full bg-brand ${target === 'before' ? '-top-1.5' : '-bottom-1.5'}`} />}
                            <button
                                type="button"
                                aria-label={t('homeBuilder.dragHandle', { name })}
                                aria-describedby="home-sections-hint"
                                aria-pressed={lift?.id === id}
                                disabled={readOnly}
                                onKeyDown={(e) => onHandleKey(e, block)}
                                className="grid shrink-0 cursor-grab place-items-center rounded-xs text-fg-tertiary focus-visible:shadow-focus disabled:cursor-default"
                            >
                                <DotsSixVerticalIcon size={16} aria-hidden />
                            </button>
                            <span aria-hidden className="grid shrink-0 place-items-center rounded-xs bg-subtle p-1.5 text-fg-primary">
                                <TypeIcon size={18} />
                            </span>
                            <button type="button" aria-current={selected || undefined} onClick={() => onSelect(id)} className="flex min-w-0 flex-1 flex-col items-start text-start">
                                <span className={`w-full truncate t-admin-body-strong ${dormant ? 'text-fg-tertiary' : 'text-fg-primary'}`}>{name}</span>
                                <span className="w-full truncate t-admin-caption text-fg-tertiary">{blockSummary(block, t, locale)}</span>
                            </button>
                            {own.length > 0 && (
                                <span role="img" aria-label={countText(t, failing ? 'builder.sectionErrors' : 'builder.sectionWarnings', own.length)} title={own[0]!.message} className={`flex shrink-0 items-center gap-0.5 ${failing ? 'text-feedback-danger' : 'text-feedback-warning'}`}>
                                    {failing ? <WarningCircleIcon size={16} /> : <WarningIcon size={16} />}
                                    {own.length > 1 && <span className="t-admin-caption-strong text-fg-primary">{own.length}</span>}
                                </span>
                            )}
                            <button
                                type="button"
                                aria-label={block.is_enabled ? t('homeBuilder.hide', { name }) : t('homeBuilder.show', { name })}
                                disabled={readOnly}
                                onClick={() => onToggle(id)}
                                className="grid size-8 shrink-0 place-items-center rounded-xs text-fg-primary hover:text-fg-brand disabled:text-fg-disabled"
                            >
                                {dormant ? <EyeSlashIcon size={16} aria-hidden /> : <EyeIcon size={16} aria-hidden />}
                            </button>
                            {!readOnly && <ActionMenu label={t('builder.actionsFor', { name })} items={actions(block, index)} />}
                        </li>
                    );
                })}
            </ol>
            {!readOnly && (
                <Button variant="outline" size="sm" className="self-start" onClick={onLibrary}>
                    {t('builder.openLibrary')}
                </Button>
            )}
        </div>
    );
}
