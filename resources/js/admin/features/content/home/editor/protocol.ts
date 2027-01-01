/*
 * Messages between the builder and the storefront page in the canvas (protocol v2). The storefront
 * keeps the matching half in toymartbd-storefront/lib/content/preview-bridge.ts: change both
 * together. An older storefront sends `ready` without `v` and understands only refresh, select
 * and labels.
 */

export const BRIDGE_SOURCE = 'tm-home-builder';
export const PROTOCOL = 2;
/** The longest text an inline edit may carry. */
export const MAX_INLINE = 2000;

export type CanvasAction = 'up' | 'down' | 'duplicate' | 'remove' | 'toggle';
export type CanvasKey = 'undo' | 'redo' | 'save';

/** Storefront → admin. Paths are content paths as the resolved payload names them. */
export type FromCanvas =
    | { type: 'ready'; v: number }
    | { type: 'select'; id: string; path?: string }
    | { type: 'change'; id: string; path: string; before: string; value: string }
    | { type: 'action'; id: string; action: CanvasAction }
    /** `to` is the gap in the full list, counted before the move. */
    | { type: 'move'; id: string; to: number }
    | { type: 'insert'; to: number }
    | { type: 'key'; key: CanvasKey }
    | { type: 'rendered'; rev: number };

export type CanvasProblem = { id: string; path: string; message: string };

/** Admin → storefront. */
export type ToCanvas =
    /**
     * `pending`: the builder holds changes that are not in the saved draft and are still to be saved.
     * The page then waits for the next refresh instead of showing older text, so one must always follow.
     */
    | { type: 'refresh'; rev: number; pending: boolean }
    | { type: 'select'; id: string | null; scroll: boolean }
    | { type: 'labels'; labels: Record<string, string> }
    /** `zoom`: the scale the frame is shown at. */
    | { type: 'view'; readOnly: boolean; zoom: number; problems: CanvasProblem[]; order: string[] }
    | { type: 'reveal'; id: string; path?: string }
    | { type: 'drag'; y: number | null; label: string }
    | { type: 'drop'; y: number };

const ID = /^[A-Za-z0-9-]{1,64}$/;
/** Keys and indexes only, so a path can never name a prototype member. */
const PATH = /^(?:[a-z][a-z0-9_]{0,39}|\d{1,3})(?:\.(?:[a-z][a-z0-9_]{0,39}|\d{1,3})){0,7}$/;
const ACTIONS: readonly string[] = ['up', 'down', 'duplicate', 'remove', 'toggle'];
const KEYS: readonly string[] = ['undo', 'redo', 'save'];

const isId = (value: unknown): value is string => typeof value === 'string' && ID.test(value);
const isPath = (value: unknown): value is string => typeof value === 'string' && PATH.test(value);
const isText = (value: unknown): value is string => typeof value === 'string' && value.length <= MAX_INLINE;
const isCount = (value: unknown): value is number => typeof value === 'number' && Number.isInteger(value) && value >= 0;

/** A message of the canvas in the agreed shape, or null. Nothing else of the data is passed on. */
export function parseFromCanvas(data: unknown): FromCanvas | null {
    if (typeof data !== 'object' || data === null) return null;
    const m = data as Record<string, unknown>;
    if (m.source !== BRIDGE_SOURCE) return null;
    switch (m.type) {
        case 'ready':
            return { type: 'ready', v: isCount(m.v) && m.v > 0 ? m.v : 1 };
        case 'select':
            // A path we cannot read still selects the section.
            return isId(m.id) ? { type: 'select', id: m.id, ...(isPath(m.path) ? { path: m.path } : {}) } : null;
        case 'change':
            return isId(m.id) && isPath(m.path) && isText(m.before) && isText(m.value) ? { type: 'change', id: m.id, path: m.path, before: m.before, value: m.value } : null;
        case 'action':
            return isId(m.id) && typeof m.action === 'string' && ACTIONS.includes(m.action) ? { type: 'action', id: m.id, action: m.action as CanvasAction } : null;
        case 'move':
            return isId(m.id) && isCount(m.to) ? { type: 'move', id: m.id, to: m.to } : null;
        case 'insert':
            return isCount(m.to) ? { type: 'insert', to: m.to } : null;
        case 'key':
            return typeof m.key === 'string' && KEYS.includes(m.key) ? { type: 'key', key: m.key as CanvasKey } : null;
        case 'rendered':
            return isCount(m.rev) ? { type: 'rendered', rev: m.rev } : null;
        default:
            return null;
    }
}

/** The message, only when it came from this window at the storefront's address, in the agreed shape. */
export function readMessage(event: MessageEvent, frame: Window | null | undefined, origin: string): FromCanvas | null {
    return frame && event.origin === origin && event.source === frame ? parseFromCanvas(event.data) : null;
}

export function originOf(url: string | null | undefined): string | null {
    if (!url) return null;
    try {
        return new URL(url).origin;
    } catch {
        return null;
    }
}
