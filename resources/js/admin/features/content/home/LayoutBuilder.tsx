import { Fragment, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import {
    ArrowClockwiseIcon,
    ArrowCounterClockwiseIcon,
    ArrowLeftIcon,
    BrowserIcon,
    CalendarBlankIcon,
    ClockCounterClockwiseIcon,
    DesktopIcon,
    DeviceMobileIcon,
    DeviceTabletIcon,
    EyeIcon,
    LockSimpleIcon,
    RowsIcon,
    SlidersHorizontalIcon,
    WarningCircleIcon,
    WarningIcon,
    WifiSlashIcon,
} from '@phosphor-icons/react';
import { can, useMe, type Me } from '@/lib/auth';
import { useI18n } from '@/i18n/I18nProvider';
import type { Crumb } from '@/components/shell/ContentHeader';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { IconButton, iconButtonClass } from '@/components/ui/IconButton';
import { QueryError } from '@/components/ui/QueryError';
import { segmentGroupClass } from '@/components/ui/SegmentedControl';
import { useToast } from '@/components/ui/Toast';
import { formatDhakaDateTime, formatDhakaDayMonth } from '@/features/content/shared/dhaka';
import { useEditorDraft, usePreviewToken, type BlockType, type LayoutBase } from './api';
import type { MediaThumb } from './BlockForm';
import type { VideoLengthInfo } from './SectionForms';
import { blockTitle, typeLabel } from './content';
import { openTabs } from './editor/backup';
import { Band } from './editor/Band';
import { ConflictDialog } from './editor/ConflictDialog';
import { duplicateBlock, insertAt, moveTo, newBlock, newUuid, patchBlock, removeBlock, reorder } from './editor/document';
import { applyInlineEdit, focusPath, type InlineSession } from './editor/inlineEdit';
import { tooLong } from './editor/overLimit';
import type { FromCanvas } from './editor/protocol';
import type { EditorBlock, EditorProblem, FieldFocus, LayoutDraftState } from './editor/types';
import { useLayoutEditor, type LayoutEditor } from './editor/useLayoutEditor';
import { useLayoutLock } from './editor/useLayoutLock';
import { useLeaveGuard } from './editor/useLeaveGuard';
import { useCancelSchedule } from './panels/api';
import { usePendingDates } from './panels/pendingDates';
import { ProblemList } from './panels/ProblemList';
import { PublishDialog } from './panels/PublishDialog';
import { PreviewCanvas, type CanvasHandle, type Device } from './PreviewCanvas';
import { SectionList } from './SectionList';
import { SettingsPanel, type PanelTab } from './SettingsPanel';
import { VersionHistoryDialog } from './VersionHistoryDialog';

/** The words that differ between the homepage and a static page; everything else is shared. */
export type LayoutCopy = {
    back: string;
    readOnly: string;
    canvas: string;
    failed: string;
    published: (version: number) => string;
};

type Props = {
    /** The layout's endpoints: `/content/home` or `/content/pages/{id}/layout`. */
    base: LayoutBase;
    title: string;
    /** Above the title (a page's "Store / Pages / About us"); the homepage has none. */
    breadcrumb?: Crumb[];
    /** Beside the title — a page's state chip. */
    titleAddon?: ReactNode;
    /** Before Preview — a page's "Page settings" link. */
    actions?: ReactNode;
    backTo: string;
    copy: LayoutCopy;
};

/** Below `lg` one part shows at a time. */
type Pane = 'sections' | 'page' | 'details';

const DEVICES = [
    ['desktop', DesktopIcon],
    ['tablet', DeviceTabletIcon],
    ['mobile', DeviceMobileIcon],
] as const satisfies ReadonlyArray<readonly [Device, unknown]>;
const PANES = [
    ['sections', RowsIcon],
    ['page', BrowserIcon],
    ['details', SlidersHorizontalIcon],
] as const satisfies ReadonlyArray<readonly [Pane, unknown]>;

const segmentClass = 'rounded-xs px-2.5 py-1.25 text-fg-secondary aria-pressed:bg-surface aria-pressed:text-fg-primary aria-pressed:shadow-e1';

/**
 * Section builder — Figma B · 26 Page builder (241:44102), Theme B. One builder for every
 * layout: the homepage and, since the owner decision of 2026-11-16, each static page (About,
 * Delivery, FAQ …), which is built from the same sections. Full height, no topbar and no
 * sidebar (owner request 2027-01-01; Figma draws the rail): the Editor bar, whose back arrow and
 * breadcrumb lead out, then Sections (328) · live Canvas · Settings (340).
 *
 * Page Builder v2: the sections are edited in the browser and the whole draft autosaves after a
 * short pause (editor/useLayoutEditor), so undo covers every change, adding and deleting
 * included. Publish checks the draft and freezes it into a new version, now or at a set time.
 * The canvas is the storefront in draft mode behind a signed, 10-minute preview token — never an
 * API credential in the browser (rule 28).
 */
export function LayoutBuilder(props: Props) {
    const { base } = props;
    const { t } = useI18n();
    const { data: me } = useMe();
    const draft = useEditorDraft(base);
    const others = useOtherTabs(base);

    return (
        <div className="relative flex h-dvh overflow-hidden bg-canvas text-fg-primary">
            <main id="content" className="flex min-w-0 flex-1 flex-col">
                {me && draft.data && draft.isFetchedAfterMount && others ? (
                    <Editor key={base} {...props} me={me} draft={draft.data} others={others} />
                ) : (
                    <>
                        <div className="flex shrink-0 flex-wrap items-center gap-3 border-b border-line-default bg-surface px-4 py-2.5">
                            <BuilderTitle {...props} />
                        </div>
                        <div className="p-6">
                            {draft.isError ? <QueryError error={draft.error} onRetry={() => void draft.refetch()} /> : <p className="t-admin-body text-fg-secondary">{t('homeBuilder.loading')}</p>}
                        </div>
                    </>
                )}
            </main>
        </div>
    );
}

/** The other tabs open when this layout was opened; null until the browser has said. */
function useOtherTabs(base: LayoutBase): ReadonlySet<string> | null {
    const [found, setFound] = useState<{ base: LayoutBase; tabs: ReadonlySet<string> } | null>(null);
    useEffect(() => {
        let live = true;
        void openTabs().then((tabs) => live && setFound({ base, tabs }));
        return () => {
            live = false;
        };
    }, [base]);
    return found?.base === base ? found.tabs : null;
}

function BuilderTitle({ backTo, copy, breadcrumb, title, titleAddon, children }: Pick<Props, 'backTo' | 'copy' | 'breadcrumb' | 'title' | 'titleAddon'> & { children?: ReactNode }) {
    const { t } = useI18n();
    return (
        <>
            <Link to={backTo} aria-label={copy.back} className={iconButtonClass('ghost')}>
                <ArrowLeftIcon size={18} aria-hidden />
            </Link>
            <div className="flex min-w-0 flex-col">
                {breadcrumb && breadcrumb.length > 0 && (
                    <nav aria-label={t('shell.breadcrumb')}>
                        <ol className="flex flex-wrap items-center gap-1 t-admin-caption text-fg-tertiary">
                            {breadcrumb.map((crumb, index) => (
                                <Fragment key={`${crumb.label}-${index}`}>
                                    {index > 0 && (
                                        <li aria-hidden className="select-none">
                                            /
                                        </li>
                                    )}
                                    <li className="min-w-0 truncate">
                                        {crumb.to ? (
                                            <Link to={crumb.to} className="hover:text-fg-primary hover:underline">
                                                {crumb.label}
                                            </Link>
                                        ) : (
                                            <span aria-current={index === breadcrumb.length - 1 ? 'page' : undefined}>{crumb.label}</span>
                                        )}
                                    </li>
                                </Fragment>
                            ))}
                        </ol>
                    </nav>
                )}
                <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                    <h1 className="t-admin-body-strong truncate text-fg-primary">{title}</h1>
                    {titleAddon}
                </div>
                {children}
            </div>
        </>
    );
}

/** `draft` is the last answer of the server: status, media and the live version. The sections on screen are the editor's. */
function Editor({ base, actions, me, draft, others, ...heading }: Props & { me: Me; draft: LayoutDraftState; others: ReadonlySet<string> }) {
    const { copy, title } = heading;
    const { t, locale } = useI18n();
    const toast = useToast();
    const canManage = can(me, 'content.manage');

    const editor = useLayoutEditor({ base, userId: me.id, draft, canManage, others });
    const { blocks, readOnly, problems: found, state, conflict, recovery, edit, undo, redo, flush } = editor;
    const dates = usePendingDates(blocks);
    /** What is known here to stop a publish, before the server is asked. */
    const blockers = useMemo(() => {
        const long = blocks.flatMap((b) => tooLong(b).map(({ path, max, over }): EditorProblem => ({ uuid: b.uuid, path, severity: 'error', label: b.label || blockTitle(b) || t(typeLabel(b.type)), message: t('homeBuilder.editor.tooLong', { max, over }) })));
        return [...dates.problems, ...long];
    }, [dates.problems, blocks, t]);
    const problems = useMemo(() => [...blockers, ...found], [blockers, found]);
    const lock = useLayoutLock(base, draft.lock, canManage, { onGained: editor.gain, onLost: editor.lose, onKept: editor.sync, onFollow: editor.follow });
    const guard = useLeaveGuard(editor.unsaved, flush);

    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [tab, setTab] = useState<PanelTab>('content');
    const [focus, setFocus] = useState<FieldFocus | null>(null);
    const [device, setDevice] = useState<Device>('desktop');
    const [pane, setPane] = useState<Pane>('page');
    const [previewLocale, setPreviewLocale] = useState<'en' | 'bn'>(locale === 'bn' ? 'bn' : 'en');
    // The language of the text fields. It follows the preview's, but choosing it does not reload the preview.
    const [language, setLanguage] = useState(previewLocale);
    const [historyOpen, setHistoryOpen] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const [problemsOpen, setProblemsOpen] = useState(false);
    const [puttingBack, setPuttingBack] = useState(false);
    const [waiting, setWaiting] = useState(false);
    const [dragging, setDragging] = useState(false);
    const canvas = useRef<CanvasHandle>(null);
    /** The library item the canvas was asked to place. */
    const dropped = useRef<BlockType | null>(null);
    /** A new section to scroll to once the canvas has drawn it. */
    const toReveal = useRef<string | null>(null);
    const typing = useRef<InlineSession | null>(null);

    const cancelSchedule = useCancelSchedule(base);
    const token = usePreviewToken(base, previewLocale, true);
    const selected = blocks.find((b) => b.uuid === selectedId) ?? blocks[0] ?? null;
    // The section shown without having been chosen (the first) is a choice from here on: moving it must not pass
    // the settings, and the Delete button under them, to whichever section comes first then.
    if (selected && selected.uuid !== selectedId) setSelectedId(selected.uuid);
    const nameOf = (block: EditorBlock) => block.label || blockTitle(block) || t(typeLabel(block.type));

    // Thumbnails of every image seen so far: undo can bring back one the last answer no longer lists.
    const seenMedia = useRef(new Map<number, MediaThumb>());
    const media: ReadonlyMap<number, MediaThumb> = useMemo(() => {
        for (const item of draft.media ?? []) seenMedia.current.set(item.id, item);
        return new Map(seenMedia.current);
    }, [draft.media]);
    const videoLengths: ReadonlyMap<string, VideoLengthInfo> = useMemo(
        () => new Map((draft.video_lengths ?? []).map((v): [string, VideoLengthInfo] => [v.url, { seconds: v.seconds, status: v.status }])),
        [draft.video_lengths],
    );
    // Canvas outline names: the section type, then the name the section list shows ("Product rail · Best sellers").
    const labels = useMemo(
        () =>
            Object.fromEntries(
                blocks.map((b): [string, string] => {
                    const type = t(typeLabel(b.type));
                    const name = b.label || blockTitle(b);
                    return [b.uuid, name ? `${type} · ${name}` : type];
                }),
            ),
        [blocks, t],
    );
    const order = useMemo(() => blocks.map((b) => b.uuid), [blocks]);

    // A newer version was saved. If that was somebody who took over, the lock says so and decides.
    const { check: checkLock } = lock;
    useEffect(() => {
        if (conflict) void checkLock();
    }, [conflict, checkLock]);

    const select = (uuid: string, path?: string) => {
        setSelectedId(uuid);
        setProblemsOpen(false);
        setFocus(path ? { path, at: Date.now() } : null);
        setTab('content');
    };

    const add = (type: BlockType, at?: number) => {
        if (readOnly) return;
        const block = newBlock(type, draft.block_types.find((entry) => entry.type === type)?.defaults as Record<string, unknown> | undefined);
        const current = editor.current();
        edit((now) => insertAt(now, block, at ?? (selected ? current.findIndex((b) => b.uuid === selected.uuid) + 1 : current.length)));
        toReveal.current = block.uuid;
        select(block.uuid);
        setPane('page');
    };

    const duplicate = (uuid: string) => {
        if (readOnly) return;
        const copyUuid = newUuid();
        edit((now) => duplicateBlock(now, uuid, copyUuid));
        toReveal.current = copyUuid;
        select(copyUuid);
    };

    const remove = (uuid: string) => {
        const current = editor.current();
        const at = current.findIndex((b) => b.uuid === uuid);
        const block = current[at];
        if (!block || readOnly) return;
        edit((now) => removeBlock(now, uuid));
        if (selected?.uuid === uuid) {
            setSelectedId((current[at + 1] ?? current[at - 1])?.uuid ?? null);
            setFocus(null);
        }
        toast.notify(t('homeBuilder.editor.removed', { name: nameOf(block) }), 'info');
    };

    const toggle = (uuid: string) => edit((now) => patchBlock(now, uuid, { is_enabled: !now.find((b) => b.uuid === uuid)?.is_enabled }));

    const onCanvas = (message: Exclude<FromCanvas, { type: 'ready' }>) => {
        const current = editor.current();
        const indexOf = (uuid: string) => current.findIndex((b) => b.uuid === uuid);
        switch (message.type) {
            case 'select': {
                const block = current[indexOf(message.id)];
                if (block) select(block.uuid, message.path && focusPath(block.content, message.path, previewLocale));
                return;
            }
            case 'change': {
                const block = current[indexOf(message.id)];
                if (!block) return;
                const result = readOnly ? null : applyInlineEdit(block.content, message, previewLocale, typing.current);
                if (!result) {
                    // No certain field for this text: open the section, and let the page show the draft again.
                    select(block.uuid);
                    editor.redraw();
                    return;
                }
                typing.current = result.session;
                edit((now) => patchBlock(now, block.uuid, { content: result.content }), `${block.uuid}:content.${result.session.target}`);
                return;
            }
            case 'action': {
                const at = indexOf(message.id);
                if (at < 0) return;
                if (message.action === 'up') edit((now) => moveTo(now, message.id, at - 1));
                else if (message.action === 'down') edit((now) => moveTo(now, message.id, at + 2));
                else if (message.action === 'duplicate') duplicate(message.id);
                else if (message.action === 'toggle') toggle(message.id);
                else remove(message.id);
                return;
            }
            case 'move':
                edit((now) => moveTo(now, message.id, message.to));
                return;
            case 'insert':
                if (dropped.current) add(dropped.current, message.to);
                dropped.current = null;
                return;
            case 'key':
                if (message.key === 'save') void flush();
                else (message.key === 'undo' ? undo : redo)();
                return;
            case 'rendered': {
                const uuid = toReveal.current;
                // The draft on the server has it and the page shows that draft.
                if (uuid && message.rev === editor.revision && draft.blocks.some((b) => b.uuid === uuid)) {
                    toReveal.current = null;
                    canvas.current?.reveal(uuid);
                }
            }
        }
    };

    const onKey = (event: KeyboardEvent) => {
        if (!(event.metaKey || event.ctrlKey) || event.altKey || document.querySelector('dialog[open]')) return;
        const key = event.key.toLowerCase();
        if (key === 's') {
            event.preventDefault();
            void flush();
            return;
        }
        if (key !== 'z' && !(key === 'y' && !event.metaKey)) return;
        // A rich-text editor has its own undo; a search box is not part of the draft.
        const target = event.target instanceof Element ? event.target : null;
        if (target?.closest('[contenteditable="true"], input[type="search"]')) return;
        event.preventDefault();
        (key === 'y' || event.shiftKey ? redo : undo)();
    };
    const keyHandler = useRef(onKey);
    keyHandler.current = onKey;
    useEffect(() => {
        const listener = (event: KeyboardEvent) => keyHandler.current(event);
        window.addEventListener('keydown', listener);
        return () => window.removeEventListener('keydown', listener);
    }, []);

    const openProblem = (uuid: string | null, path: string | null) => {
        if (!uuid) return;
        select(uuid, path ?? undefined);
        setPane('details');
        canvas.current?.reveal(uuid, path ?? undefined);
    };
    const showProblems = () => {
        setProblemsOpen(true);
        setPane('details');
    };

    /** Saves first, so what follows works with what is on the screen. */
    const afterSaving = async (next: () => void) => {
        setWaiting(true);
        const saved = await flush();
        setWaiting(false);
        if (saved) next();
        else toast.notify(t('homeBuilder.editor.flushFailed'), 'danger');
    };

    /** The only way to the publish dialog, which also schedules. */
    const publish = () => (blockers.length > 0 ? showProblems() : void afterSaving(() => setPublishing(true)));

    const takeOver = async () => {
        setWaiting(true);
        if (!(await lock.takeOver())) toast.notify(t('homeBuilder.editor.takeOverFailed'), 'danger');
        setWaiting(false);
    };

    const live = draft.live;
    const liveLine = live ? t('homeBuilder.status.live', { version: live.version, date: live.published_at ? formatDhakaDayMonth(live.published_at, locale) : '' }) : t('homeBuilder.status.neverLive');
    const showPane = (name: Pane) => (pane === name ? '' : 'max-lg:hidden');

    return (
        <>
            <div className="flex shrink-0 flex-wrap items-center gap-3 border-b border-line-default bg-surface px-4 py-2.5">
                <BuilderTitle {...heading}>
                    <p className="t-admin-caption text-fg-tertiary">
                        <span aria-live="polite">
                            <SaveStatus editor={editor} draft={draft} canManage={canManage} />
                        </span>
                        {' · '}
                        <button type="button" onClick={() => setHistoryOpen(true)} className="underline-offset-2 hover:text-fg-primary hover:underline">
                            {liveLine}
                            {/* Visually hidden, not aria-label: the visible line stays part of the name (WCAG 2.5.3). */}
                            <span className="sr-only"> — {t('homeBuilder.history')}</span>
                        </button>
                    </p>
                </BuilderTitle>
                <div className="min-w-0 flex-1" />
                {problems.length > 0 && !problemsOpen && (
                    <Button variant="ghost" size="sm" onClick={showProblems}>
                        <WarningCircleIcon size={16} aria-hidden className="text-feedback-danger" />
                        {t('homeBuilder.editor.problems', { count: problems.length })}
                    </Button>
                )}
                <div role="group" aria-label={t('homeBuilder.device')} className={segmentGroupClass}>
                    {DEVICES.map(([value, DeviceIcon]) => (
                        <button key={value} type="button" aria-pressed={device === value} aria-label={t(`homeBuilder.device.${value}`)} onClick={() => setDevice(value)} className={segmentClass}>
                            <DeviceIcon size={16} aria-hidden />
                        </button>
                    ))}
                </div>
                <div role="group" aria-label={t('homeBuilder.language')} className={segmentGroupClass}>
                    {(['en', 'bn'] as const).map((l) => (
                        <button key={l} type="button" lang={l} aria-pressed={previewLocale === l} onClick={() => {
                                setPreviewLocale(l);
                                setLanguage(l);
                            }} className={`${segmentClass} t-admin-button-sm`}>
                            {l === 'en' ? 'EN' : 'বাং'}
                        </button>
                    ))}
                </div>
                <IconButton aria-label={t('homeBuilder.undo')} disabled={readOnly || !editor.canUndo} onClick={undo}>
                    <ArrowCounterClockwiseIcon size={18} aria-hidden />
                </IconButton>
                <IconButton aria-label={t('homeBuilder.redo')} disabled={readOnly || !editor.canRedo} onClick={redo}>
                    <ArrowClockwiseIcon size={18} aria-hidden />
                </IconButton>
                {actions}
                {token.data?.url ? (
                    <a
                        href={token.data.url}
                        target="_blank"
                        rel="noopener"
                        onClick={() => void flush()}
                        className="inline-flex h-9 items-center gap-2 rounded-sm border border-line-default bg-surface px-3.5 t-admin-button text-fg-primary hover:bg-subtle"
                    >
                        <EyeIcon size={16} aria-hidden />
                        {t('homeBuilder.preview')}
                    </a>
                ) : (
                    <Button variant="outline" disabled>
                        <EyeIcon size={16} aria-hidden />
                        {t('homeBuilder.preview')}
                    </Button>
                )}
                <Button
                    variant="outline"
                    disabled={!selected}
                    onClick={() => {
                        setTab('visibility');
                        setPane('details');
                    }}
                >
                    <CalendarBlankIcon size={16} aria-hidden />
                    {t('homeBuilder.schedule')}
                </Button>
                <Button disabled={readOnly || waiting || (!draft.has_unpublished_changes && state.kind === 'saved' && blockers.length === 0)} onClick={publish}>
                    {t('homeBuilder.publish')}
                </Button>
            </div>

            {!canManage && <p className="border-b border-line-default bg-subtle px-4 py-2 t-admin-caption text-fg-secondary">{copy.readOnly}</p>}
            {canManage && editor.locked && (
                <Band
                    icon={LockSimpleIcon}
                    tone="warning"
                    actions={
                        <Button variant="outline" size="sm" disabled={waiting} onClick={() => void takeOver()}>
                            {t('homeBuilder.editor.takeOver')}
                        </Button>
                    }
                >
                    {lock.holder === me.name ? t('homeBuilder.editor.lockedOwn') : t('homeBuilder.editor.locked', { name: lock.holder ?? t('homeBuilder.editor.someone') })}
                </Band>
            )}
            {!editor.locked && state.kind === 'invalid' && (
                <Band
                    icon={WarningIcon}
                    tone="danger"
                    actions={
                        <Button variant="outline" size="sm" onClick={showProblems}>
                            {t('homeBuilder.editor.showProblems')}
                        </Button>
                    }
                >
                    {t('homeBuilder.editor.invalid')}
                </Band>
            )}
            {!editor.locked && state.kind === 'held' && (
                <Band
                    icon={WarningIcon}
                    actions={
                        <Button variant="outline" size="sm" onClick={showProblems}>
                            {t('homeBuilder.editor.problems', { count: problems.length })}
                        </Button>
                    }
                >
                    {t('homeBuilder.editor.held')}
                </Band>
            )}
            {!editor.locked && (state.kind === 'offline' || state.kind === 'error') && (
                <Band
                    icon={state.kind === 'offline' ? WifiSlashIcon : WarningIcon}
                    tone={state.kind === 'offline' ? 'warning' : 'danger'}
                    actions={
                        <Button variant="outline" size="sm" onClick={() => void flush()}>
                            {t('homeBuilder.editor.saveAgain')}
                        </Button>
                    }
                >
                    {state.kind === 'offline' ? t('homeBuilder.editor.offline') : t('homeBuilder.editor.refused', { message: state.message })}
                </Band>
            )}
            {recovery && (
                <Band
                    icon={ClockCounterClockwiseIcon}
                    actions={
                        recovery.kind === 'restored' ? (
                            <Button variant="outline" size="sm" onClick={editor.dismissRecovery}>
                                {t('homeBuilder.editor.ok')}
                            </Button>
                        ) : (
                            <>
                                <Button variant="outline" size="sm" disabled={readOnly} onClick={() => setPuttingBack(true)}>
                                    {t('homeBuilder.editor.putBack')}
                                </Button>
                                <Button variant="ghost" size="sm" disabled={readOnly} onClick={editor.dismissRecovery}>
                                    {t('homeBuilder.editor.discard')}
                                </Button>
                            </>
                        )
                    }
                >
                    {t(recovery.kind === 'restored' ? 'homeBuilder.editor.restored' : 'homeBuilder.editor.outdated', { time: formatDhakaDateTime(recovery.backup.at, locale) })}
                </Band>
            )}
            {canManage && !draft.schedule && draft.schedule_failure && (
                <Band icon={WarningCircleIcon} tone="danger">
                    {t('homeBuilder.editor.scheduleFailed', { time: formatDhakaDateTime(draft.schedule_failure.publish_at, locale), reason: draft.schedule_failure.reason })}
                </Band>
            )}
            {canManage && draft.schedule && (
                <Band
                    icon={CalendarBlankIcon}
                    actions={
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={readOnly || cancelSchedule.isPending}
                            onClick={() => cancelSchedule.mutate(undefined, { onSuccess: ({ cancelled }) => toast.notify(t(cancelled ? 'homeBuilder.editor.scheduleCancelled' : 'homeBuilder.editor.scheduleGone'), 'info'), onError: () => toast.notify(t('homeBuilder.editor.cancelFailed'), 'danger') })}
                        >
                            {t('builder.schedule.cancel')}
                        </Button>
                    }
                >
                    {t('homeBuilder.editor.scheduled', { time: formatDhakaDateTime(draft.schedule.publish_at, locale) })}
                </Band>
            )}

            <div className="flex min-h-0 flex-1">
                <div className={`w-82 shrink-0 max-lg:w-full ${showPane('sections')}`}>
                    <SectionList
                        blocks={blocks}
                        selectedId={selected?.uuid ?? null}
                        readOnly={readOnly}
                        problems={problems}
                        onSelect={(uuid) => {
                            // Chosen already: the canvas hears of no change, and may have been scrolled away since.
                            if (uuid === selected?.uuid) canvas.current?.reveal(uuid);
                            select(uuid);
                            setPane('details');
                        }}
                        onReorder={(uuids) => edit((now) => reorder(now, uuids))}
                        onToggle={toggle}
                        onDuplicate={duplicate}
                        onRemove={remove}
                        onAdd={add}
                        onLibraryDrag={(point, type) => {
                            setDragging(point !== null);
                            canvas.current?.drag(point, t(typeLabel(type)));
                        }}
                        onLibraryDrop={(point, type) => {
                            setDragging(false);
                            const landed = canvas.current?.drop(point) ?? 'outside';
                            dropped.current = landed === 'asked' ? type : null;
                            if (landed === 'plain') add(type);
                        }}
                    />
                </div>
                <div className={`flex min-w-0 flex-1 ${showPane('page')}`}>
                    <PreviewCanvas
                        ref={canvas}
                        title={copy.canvas}
                        subject={`${base}:${previewLocale}`}
                        url={token.data?.url}
                        loading={token.isPending}
                        device={device}
                        revision={editor.revision}
                        pending={editor.pending}
                        selectedId={selected?.uuid ?? null}
                        labels={labels}
                        order={order}
                        problems={problems}
                        readOnly={readOnly}
                        dragging={dragging}
                        onMessage={onCanvas}
                    />
                </div>
                <div className={`w-85 shrink-0 max-lg:w-full ${showPane('details')}`}>
                    {problemsOpen && problems.length > 0 ? (
                        <ProblemList problems={problems} onOpen={openProblem} onClose={() => setProblemsOpen(false)} />
                    ) : selected ? (
                        <SettingsPanel
                            block={selected}
                            tab={tab}
                            onTab={setTab}
                            language={language}
                            onLanguage={setLanguage}
                            readOnly={readOnly}
                            problems={problems}
                            media={media}
                            videoLengths={videoLengths}
                            focus={focus}
                            dates={dates}
                            onChange={(uuid, patch, group) => edit((now) => patchBlock(now, uuid, patch), group)}
                            onDelete={remove}
                            onDuplicate={duplicate}
                        />
                    ) : (
                        <p className="h-full border-s border-line-default bg-surface p-4 t-admin-body text-fg-secondary">{t('homeBuilder.panel.empty')}</p>
                    )}
                </div>
            </div>

            <nav aria-label={t('homeBuilder.pane')} className="grid shrink-0 grid-cols-3 border-t border-line-default bg-surface lg:hidden">
                {PANES.map(([value, PaneIcon]) => (
                    <button
                        key={value}
                        type="button"
                        aria-pressed={pane === value}
                        onClick={() => setPane(value)}
                        className="flex h-14 flex-col items-center justify-center gap-0.5 t-admin-caption-strong text-fg-secondary aria-pressed:text-fg-brand"
                    >
                        <PaneIcon size={20} aria-hidden />
                        {t(`homeBuilder.pane.${value}`)}
                    </button>
                ))}
            </nav>

            {publishing && (
                <PublishDialog
                    base={base}
                    title={title}
                    lockVersion={editor.version}
                    onOutdated={editor.reload}
                    onClose={() => setPublishing(false)}
                    onPublished={(version) => {
                        setPublishing(false);
                        editor.showChecked([]);
                        toast.notify(copy.published(version.version), 'success');
                    }}
                    onScheduled={(schedule) => {
                        setPublishing(false);
                        editor.showChecked([]);
                        toast.notify(t('homeBuilder.editor.scheduledToast', { time: formatDhakaDateTime(schedule.publish_at, locale) }), 'success');
                    }}
                    // The dialog says what stops it; closing it leaves the list to work through.
                    onProblems={(errors) => {
                        editor.showChecked(errors);
                        showProblems();
                    }}
                />
            )}
            <VersionHistoryDialog
                base={base}
                open={historyOpen}
                onClose={() => setHistoryOpen(false)}
                canManage={canManage && !readOnly}
                failedMessage={copy.failed}
                unpublished={draft.has_unpublished_changes || editor.unsaved}
                onReplace={editor.replaceDraft}
            />
            {conflict && !editor.locked && <ConflictDialog conflict={conflict} mine={blocks} userId={me.id} onLoadTheirs={() => editor.loadTheirs(conflict.theirs)} onKeepMine={() => void editor.keepMine()} />}
            <ConfirmDialog
                open={puttingBack && recovery !== null}
                title={t('homeBuilder.editor.putBackTitle')}
                body={t('homeBuilder.editor.putBackBody', { time: recovery ? formatDhakaDateTime(recovery.backup.at, locale) : '' })}
                confirmLabel={t('homeBuilder.editor.putBack')}
                onConfirm={() => {
                    setPuttingBack(false);
                    if (recovery) editor.putBack(recovery.backup);
                }}
                onClose={() => setPuttingBack(false)}
            />
            <ConfirmDialog
                open={guard.asking}
                title={t('homeBuilder.editor.leaveTitle')}
                body={t('homeBuilder.editor.leaveBody')}
                confirmLabel={t('homeBuilder.editor.leave')}
                cancelLabel={t('homeBuilder.editor.stay')}
                onConfirm={guard.leave}
                onClose={guard.stay}
            />
        </>
    );
}

function SaveStatus({ editor, draft, canManage }: { editor: LayoutEditor; draft: LayoutDraftState; canManage: boolean }) {
    const { t, locale } = useI18n();
    if (canManage && editor.locked) return t('homeBuilder.status.locked');
    switch (editor.state.kind) {
        case 'saving':
            return t('homeBuilder.status.saving');
        case 'dirty':
            return t('homeBuilder.status.dirty');
        case 'offline':
            return t('homeBuilder.status.offline');
        case 'conflict':
            return t('homeBuilder.status.conflict');
        case 'invalid':
            return t('homeBuilder.status.saveFailed');
        case 'held':
        case 'error':
            return t('homeBuilder.status.notSaved');
        default:
            // After a publish there is nothing left to publish, whenever it was saved.
            if (!draft.has_unpublished_changes) return t('homeBuilder.status.clean');
            // Nothing saved in this visit yet: say what the draft is instead of when it was saved.
            if (editor.savedHere && draft.saved_at) {
                const time = new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', { timeStyle: 'short', timeZone: 'Asia/Dhaka', numberingSystem: 'latn' }).format(new Date(draft.saved_at));
                return t('homeBuilder.status.saved', { time });
            }
            return t('homeBuilder.status.unpublished');
    }
}
