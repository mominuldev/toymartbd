import { ApiError, ensureCsrfCookie } from '@/lib/api';
import { isSavedFormOf, sameValue, toEditorBlocks } from './document';
import { holdBack } from './overLimit';
import { fromApiErrors } from './problems';
import type { EditorBlock, EditorProblem, LayoutDraftState, SaveDraftInput } from './types';

/*
 * Autosave without React: one save in flight, the newest work always wins over an answer, and
 * nothing is ever written over a version this browser has not seen.
 */

export type SaveState =
    | { kind: 'saved' | 'dirty' | 'saving' | 'conflict' }
    /** All is saved but sections with a text that is too long (see `holdBack`). */
    | { kind: 'held' }
    /** The server cannot be reached for now; it is tried again on its own. */
    | { kind: 'offline' }
    /** The server refused the content; the problems say where. Sent again after the next edit. */
    | { kind: 'invalid'; problems: EditorProblem[] }
    /** Refused for a reason an edit does not fix (no permission, the page is gone). */
    | { kind: 'error'; message: string };

export interface Conflict {
    theirs: LayoutDraftState;
    /** The draft both people started from. */
    base: EditorBlock[];
}

export interface AutosaveOptions {
    draft: LayoutDraftState;
    /** What is on screen at the start, when it differs from the draft (work put back from this browser). */
    blocks?: EditorBlock[];
    userId: number;
    put: (input: SaveDraftInput) => Promise<LayoutDraftState>;
    load: () => Promise<LayoutDraftState>;
    onState: (state: SaveState) => void;
    /** Everything the server derives (saved_at, media, video lengths …). Never the content on screen. */
    onSaved: (draft: LayoutDraftState) => void;
    onConflict: (conflict: Conflict | null) => void;
    /** The copy in this browser: the work and the version it builds on, or null when all is saved. */
    keep: (blocks: EditorBlock[] | null, lockVersion: number) => void;
}

export const AUTOSAVE_MS = 800;
const RETRY_MS = [3_000, 6_000, 12_000, 30_000] as const;

/** `more`: saved, but the page changed meanwhile and the rest still has to go. */
type Outcome = 'saved' | 'more' | 'failed';

export type Autosave = ReturnType<typeof createAutosave>;

export function createAutosave(options: AutosaveOptions) {
    const { userId, put, load, onState, onSaved, onConflict, keep } = options;

    let version = options.draft.lock_version;
    /** The draft as the server returned it, and the same draft as this browser sent it. */
    let server = toEditorBlocks(options.draft.blocks);
    let saved = server;
    let current = options.blocks ?? server;
    /** Sent without a clear answer: the server may hold any of these. */
    let unanswered: EditorBlock[][] = [];
    let conflict: Conflict | null = null;
    let paused = false;
    let stopped = false;
    let failures = 0;
    let running: Promise<Outcome> | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;

    const dirty = () => current !== saved && !sameValue(current, saved);

    function schedule(ms: number) {
        clearTimeout(timer);
        timer = undefined;
        if (!paused && !stopped) timer = setTimeout(() => void run(), ms);
    }

    function settle() {
        clearTimeout(timer);
        timer = undefined;
        keep(null, version);
        onState({ kind: 'saved' });
    }

    /** Nothing is left to send. */
    function rest(): Outcome {
        if (!dirty()) {
            settle();
            return 'saved';
        }
        keep(current, version);
        onState({ kind: 'held' });
        return 'failed';
    }

    function accept(draft: LayoutDraftState, sent: EditorBlock[]) {
        version = draft.lock_version;
        server = toEditorBlocks(draft.blocks);
        saved = sent;
        unanswered = [];
        failures = 0;
        onSaved(draft);
    }

    /** A newer version than ours. True when it holds nothing we have not seen, so saving may go on. */
    async function catchUp(error: ApiError, sent: EditorBlock[]): Promise<boolean> {
        const theirs = draftIn(error) ?? (await load());
        const blocks = toEditorBlocks(theirs.blocks);
        // Our own save whose answer was lost.
        const ours = theirs.saved_by === null || theirs.saved_by.id === userId ? [sent, ...unanswered].find((attempt) => isSavedFormOf(blocks, attempt)) : undefined;
        if (ours) {
            accept(theirs, ours);
            return true;
        }
        // Somebody saved and ended where we started: only the number moved.
        if (sameValue(blocks, server)) {
            version = theirs.lock_version;
            return true;
        }
        conflict = { theirs, base: server };
        onState({ kind: 'conflict' });
        onConflict(conflict);
        return false;
    }

    async function send(): Promise<Outcome> {
        // A moving version is caught up with a few times at most; then it waits like a failure.
        for (let attempt = 0; attempt < 4; attempt++) {
            if (paused || conflict) return 'failed';
            // With an answer missing the server may hold something else than `saved`, so it is asked.
            const whole = current;
            const sent = holdBack(whole, saved);
            if (sameValue(sent, saved) && unanswered.length === 0) return rest();
            onState({ kind: 'saving' });
            try {
                accept(await put({ lock_version: version, blocks: sent }), sent);
                if (current === whole || !dirty()) return rest();
                // Typed while it was in flight: still unsaved, and built on the new version.
                keep(current, version);
                onState({ kind: 'dirty' });
                if (timer === undefined) schedule(AUTOSAVE_MS);
                return 'more';
            } catch (reason) {
                try {
                    if (reason instanceof ApiError && reason.is('draft-conflict')) {
                        if (await catchUp(reason, sent)) continue;
                        return 'failed';
                    }
                } catch {
                    return later(sent);
                }
                const status = reason instanceof ApiError ? reason.status : 0;
                if (reason instanceof ApiError && status === 422) {
                    onState({ kind: 'invalid', problems: fromApiErrors(reason.problem.errors ?? [{ field: '', message: reason.problem.detail ?? reason.problem.title }], sent) });
                    // Typed while it was in flight: that may be the fix.
                    if (current !== whole && timer === undefined) schedule(AUTOSAVE_MS);
                    return 'failed';
                }
                // The session's CSRF token ran out; a new one and the same save go together.
                if (status === 419) await ensureCsrfCookie().catch(() => undefined);
                if (status === 0 || status === 408 || status === 419 || status === 429 || status >= 500) return later(sent);
                onState({ kind: 'error', message: reason instanceof ApiError ? (reason.problem.detail ?? reason.problem.title) : '' });
                return 'failed';
            }
        }
        return later(holdBack(current, saved));
    }

    function later(sent: EditorBlock[]): Outcome {
        unanswered = [sent, ...unanswered].slice(0, 5);
        onState({ kind: 'offline' });
        schedule(RETRY_MS[Math.min(failures++, RETRY_MS.length - 1)]!);
        return 'failed';
    }

    /** One at a time: a call during a save gets that save's outcome. */
    function run(): Promise<Outcome> {
        clearTimeout(timer);
        timer = undefined;
        running ??= send().finally(() => {
            running = null;
        });
        return running;
    }

    /** Saves until nothing is left, also what is typed meanwhile. */
    async function drain(): Promise<boolean> {
        if (running) await running;
        let outcome = await run();
        for (let round = 0; outcome === 'more' && round < 5; round++) outcome = await run();
        return outcome === 'saved';
    }

    return {
        /** The page on screen changed. Kept in this browser at once, sent after a short pause. */
        change(blocks: EditorBlock[]) {
            if (blocks === current) return;
            current = blocks;
            if (paused) return;
            if (conflict) return keep(current, version);
            if (!running && unanswered.length === 0 && !dirty()) return settle(); // undone back to what is saved
            keep(current, version);
            if (!running) onState({ kind: 'dirty' });
            schedule(AUTOSAVE_MS);
        },

        /** Saves now. True when the server has everything on screen. */
        flush: drain,

        /** Lost the lock: nothing more is sent. Resolves once a save already under way is over. */
        async pause(): Promise<void> {
            paused = true;
            clearTimeout(timer);
            if (running) await running;
        },
        /** Undoes `pause` and sends what waited. */
        resume() {
            paused = false;
            if (dirty() && !conflict) schedule(AUTOSAVE_MS);
        },

        /** Continues from a draft of the server; what was on screen is the caller's to keep. */
        adopt(draft: LayoutDraftState): EditorBlock[] {
            clearTimeout(timer);
            accept(draft, toEditorBlocks(draft.blocks));
            current = saved;
            if (conflict) onConflict(null);
            conflict = null;
            settle();
            return current;
        },

        /** The person chose their own version over the one that won: save it on top. */
        overwrite(): Promise<boolean> {
            if (!conflict) return drain();
            const { theirs } = conflict;
            conflict = null;
            accept(theirs, toEditorBlocks(theirs.blocks));
            onConflict(null);
            keep(current, version);
            return drain();
        },

        /** Timers start on mount and stop on unmount (twice under StrictMode). */
        start() {
            stopped = false;
            if (!dirty() || paused || conflict) return;
            keep(current, version);
            schedule(AUTOSAVE_MS);
        },
        stop() {
            stopped = true;
            clearTimeout(timer);
        },

        isDirty: dirty,
        /** Nothing to save, and no save whose end is unknown: a newer version can only be somebody else's. */
        isIdle: () => !dirty() && running === null && unanswered.length === 0 && conflict === null,
        blocks: () => current,
        version: () => version,
    };
}

/** The `draft` member of a 409 `draft-conflict`. */
function draftIn(error: ApiError): LayoutDraftState | null {
    const draft = (error.problem as { draft?: unknown }).draft;
    return typeof draft === 'object' && draft !== null && 'lock_version' in draft && 'blocks' in draft ? (draft as LayoutDraftState) : null;
}
