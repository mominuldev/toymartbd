import { useCallback, useEffect, useImperativeHandle, useMemo, useRef, useState, type Ref } from 'react';
import { ArrowClockwiseIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { BRIDGE_SOURCE, originOf, PROTOCOL, readMessage, type FromCanvas, type ToCanvas } from './editor/protocol';
import { canvasPath } from './editor/problems';
import type { EditorProblem, Point } from './editor/types';

export type Device = 'desktop' | 'tablet' | 'mobile';

/** The storefront layouts the canvas shows: the 1440 design at its 1280 content width, 768 and 390. */
const FRAME_WIDTH: Record<Device, number> = { desktop: 1280, tablet: 768, mobile: 390 };
/** A storefront that has not reported by then needs a word and a way to try again. */
const SILENT_MS = 20_000;

export type CanvasHandle = {
    /** Scrolls to a section, or a field of it, and flashes it. */
    reveal: (uuid: string, path?: string) => void;
    /** A library item is dragged over the window; the page shows where it would land. */
    drag: (point: Point | null, label: string) => void;
    /**
     * `asked`: the page answers with `insert`. `plain`: dropped on a canvas that cannot tell the
     * place (an older storefront, or still loading). `outside`: not on the canvas.
     */
    drop: (point: Point) => 'asked' | 'plain' | 'outside';
};

type Props = {
    ref?: Ref<CanvasHandle>;
    /** The iframe's accessible name ("Live preview of the draft homepage"). */
    title: string;
    /** What the frame shows. Only a new subject opens a new page; a new `url` for the same one renews its access. */
    subject: string;
    url: string | null | undefined;
    loading: boolean;
    device: Device;
    /** Changes whenever the saved draft changed; the frame re-renders in place to show it. */
    revision: number;
    /** The builder holds changes that will still be saved. */
    pending: boolean;
    /** The section open in the settings panel, by uuid (the id the storefront payload uses). */
    selectedId: string | null;
    /** Section names by uuid, shown on the canvas outlines. */
    labels: Record<string, string>;
    /** Every section of the draft in order, also those the page does not show. */
    order: string[];
    problems: EditorProblem[];
    readOnly: boolean;
    /** A library item is being dragged: the frame must not swallow the pointer. */
    dragging: boolean;
    onMessage: (message: Exclude<FromCanvas, { type: 'ready' }>) => void;
};

/** Asks the storefront for its editing canvas: placeholders for hidden and unfinished sections, and the tools. */
function editorUrl(url: string): string {
    const address = new URL(url);
    address.searchParams.set('editor', '1');
    return address.toString();
}

/**
 * Figma B · 26 "Canvas" (241:44161): the live storefront on bg/canvas, framed like a page
 * (radius/md, e2). It is the real storefront in Next.js draft mode — an iframe of
 * `/api/preview/home?token=…` (the route checks the signed token with the API, server-side,
 * then shows the draft). Desktop, tablet and mobile render it at 1280, 768 and 390, scaled down
 * to the column when that is narrower.
 *
 * The frame and the builder talk over postMessage, origin-checked both ways (editor/protocol).
 * After each autosave the frame re-renders in place instead of reloading, so scroll, selection
 * and a text being edited survive. The preview token lives 10 minutes: its replacement is opened
 * once in a hidden frame, which renews the storefront's cookie while the canvas stays as it is.
 */
export function PreviewCanvas({ ref, title, subject, url, loading, device, revision, pending, selectedId, labels, order, problems, readOnly, dragging, onMessage }: Props) {
    const { t } = useI18n();
    const box = useRef<HTMLDivElement>(null);
    const frame = useRef<HTMLIFrameElement>(null);
    const [size, setSize] = useState({ width: 0, height: 0 });

    // The address the frame was opened with. Not `url`, which changes with every token.
    const [opened, setOpened] = useState<{ subject: string; url: string; attempt: number } | null>(null);
    if (url && opened?.subject !== subject) setOpened({ subject, url, attempt: 0 });
    const page = opened?.subject === subject ? opened : null;
    const src = page?.url ?? null;
    const origin = originOf(src);
    const [renewed, setRenewed] = useState<string | null>(null);
    const renewal = url && src && url !== src && url !== renewed ? url : null;

    /** The protocol the page in the frame speaks; 0 until it has reported. */
    const [version, setVersion] = useState(0);
    const [silent, setSilent] = useState(false);
    const v2 = version >= PROTOCOL;

    const width = FRAME_WIDTH[device];
    const scale = size.width > 0 ? Math.min(1, size.width / width) : 1;
    const height = size.height > 0 ? size.height / scale : 900;

    const viewKey = JSON.stringify({
        readOnly,
        // The page draws its tools at their own size however small the frame is shown.
        zoom: Math.round(scale * 100) / 100,
        // The page names a field without its language.
        problems: problems.flatMap((p) => (p.uuid ? [{ id: p.uuid, path: canvasPath(p.path) ?? '', message: p.message.slice(0, 300) }] : [])),
        order,
    });
    // The selection made on the canvas itself must not scroll the canvas.
    const fromCanvas = useRef<string | null>(null);
    /** What the page in the frame was last asked to show. */
    const shown = useRef({ revision, pending: false });
    const latest = useRef({ onMessage, selectedId, labels, revision, pending, viewKey });
    latest.current = { onMessage, selectedId, labels, revision, pending, viewKey };

    // Stable per origin: it reads the frame through a ref.
    const post = useCallback(
        (message: ToCanvas) => {
            const target = frame.current?.contentWindow;
            if (target && origin) target.postMessage({ source: BRIDGE_SOURCE, ...message }, origin);
        },
        [origin],
    );

    const postView = useCallback((key: string) => post({ type: 'view', ...(JSON.parse(key) as Omit<Extract<ToCanvas, { type: 'view' }>, 'type'>) }), [post]);

    const refresh = useCallback(() => {
        const now = latest.current;
        shown.current = { revision: now.revision, pending: now.pending };
        post({ type: 'refresh', rev: now.revision, pending: now.pending });
    }, [post]);

    useEffect(() => {
        const el = box.current;
        if (!el || typeof ResizeObserver === 'undefined') return;
        const observer = new ResizeObserver(([entry]) => entry && setSize({ width: entry.contentRect.width, height: entry.contentRect.height }));
        observer.observe(el);
        return () => observer.disconnect();
    }, []);

    // A newly opened page shows the draft as it is now; wait for its bridge before talking to it.
    useEffect(() => {
        setVersion(0);
        setSilent(false);
        shown.current = { revision: latest.current.revision, pending: false };
        if (!page) return;
        const timer = window.setTimeout(() => setSilent(true), SILENT_MS);
        return () => window.clearTimeout(timer);
    }, [page]);

    useEffect(() => {
        if (!origin) return;
        const listener = (event: MessageEvent) => {
            const message = readMessage(event, frame.current?.contentWindow, origin);
            if (!message) return;
            if (message.type === 'ready') {
                setVersion(message.v);
                setSilent(false);
                const now = latest.current;
                post({ type: 'labels', labels: now.labels });
                // Said again each time: a page that reloaded itself has forgotten it, and without it stays read-only.
                if (message.v >= PROTOCOL) postView(now.viewKey);
                post({ type: 'select', id: now.selectedId, scroll: true });
                // Saved while the page was loading: it may have been drawn from the draft before.
                if (shown.current.revision !== now.revision) refresh();
                return;
            }
            if (message.type === 'select') fromCanvas.current = message.id;
            latest.current.onMessage(message);
        };
        window.addEventListener('message', listener);
        return () => window.removeEventListener('message', listener);
    }, [origin, post, postView, refresh]);

    const ready = version > 0;
    useEffect(() => {
        // A page told to wait is told again as soon as there is nothing to wait for, whatever the reason:
        // saved, undone, replaced by another draft, or held back.
        if (ready && (shown.current.revision !== revision || (shown.current.pending && !pending))) refresh();
    }, [revision, pending, ready, refresh]);

    useEffect(() => {
        if (!ready) return;
        const clicked = fromCanvas.current === selectedId;
        fromCanvas.current = null;
        post({ type: 'select', id: selectedId, scroll: !clicked });
    }, [selectedId, ready, post]);

    // `labels` is a new object after every edit; its serialised content is the real dependency.
    const labelKey = JSON.stringify(labels);
    useEffect(() => {
        if (ready) post({ type: 'labels', labels: JSON.parse(labelKey) as Record<string, string> });
    }, [labelKey, ready, post]);

    useEffect(() => {
        if (v2) postView(viewKey);
    }, [viewKey, v2, postView]);

    const handle = useMemo((): CanvasHandle => {
        /** Where a point of the window is in the frame, in the frame's own pixels. */
        const inside = ({ x, y }: Point): number | null => {
            const rect = frame.current?.getBoundingClientRect();
            if (!rect || x <= rect.left || x >= rect.right || y <= rect.top || y >= rect.bottom) return null;
            return Math.round((y - rect.top) / scale);
        };
        return {
            reveal: (id, path) => {
                const field = canvasPath(path);
                if (v2) post({ type: 'reveal', id, ...(field ? { path: field } : {}) });
            },
            drag: (point, label) => v2 && post({ type: 'drag', y: point && inside(point), label: label.slice(0, 80) }),
            drop: (point) => {
                const y = inside(point);
                if (v2) post(y === null ? { type: 'drag', y: null, label: '' } : { type: 'drop', y });
                return y === null ? 'outside' : v2 ? 'asked' : 'plain';
            },
        };
    }, [post, scale, v2]);
    useImperativeHandle(ref, () => handle, [handle]);

    return (
        <div ref={box} className="relative h-full min-w-0 flex-1 overflow-hidden bg-canvas p-4">
            {page ? (
                <div className="mx-auto overflow-hidden rounded-md bg-surface shadow-e2" style={{ width: width * scale, height: height * scale }}>
                    <iframe
                        ref={frame}
                        key={`${page.url}#${page.attempt}`}
                        title={title}
                        src={editorUrl(page.url)}
                        width={width}
                        height={height}
                        style={{ transform: `scale(${scale})`, transformOrigin: '0 0', border: 0, pointerEvents: dragging ? 'none' : undefined }}
                    />
                </div>
            ) : (
                <p className="grid h-full place-items-center t-admin-body text-fg-secondary">{loading ? t('homeBuilder.canvasLoading') : t('homeBuilder.canvasUnavailable')}</p>
            )}
            {renewal && (
                <iframe
                    key={renewal}
                    hidden
                    aria-hidden
                    tabIndex={-1}
                    src={editorUrl(renewal)}
                    onLoad={() => {
                        setRenewed(renewal);
                        // A refresh while the old token had already run out could not draw the draft.
                        if (ready) refresh();
                    }}
                />
            )}
            {page && silent && (
                <div role="status" className="absolute inset-x-6 top-6 mx-auto flex max-w-md items-center gap-3 rounded-sm border border-line-default bg-surface p-3 shadow-e3">
                    <p className="min-w-0 flex-1 t-admin-body text-fg-primary">{t('homeBuilder.editor.canvasSilent')}</p>
                    <Button variant="outline" size="sm" onClick={() => setOpened({ subject, url: url ?? page.url, attempt: page.attempt + 1 })}>
                        <ArrowClockwiseIcon size={16} aria-hidden />
                        {t('homeBuilder.editor.canvasReload')}
                    </Button>
                </div>
            )}
        </div>
    );
}
