import { useEffect, useMemo, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { ApiError } from '@/lib/api';
import { layoutKeys, loadDraft, useSaveDraft, type LayoutBase } from '../api';
import { createAutosave, type Autosave, type Conflict, type SaveState } from './autosave';
import { dropBackup, isDraft, isOwnDraft, keepDraft, openTabs, pruneBackups, readBackups, setAside, type Backup } from './backup';
import { isSavedFormOf, problemsAfterEdit, toEditorBlocks } from './document';
import { historyReducer, startHistory, type History, type HistoryAction } from './history';
import type { EditorBlock, EditorProblem, LayoutDraftState, ReplaceOutcome } from './types';

/**
 * Work of this browser that was not on the server. `restored`: put back on the page. `outdated`:
 * the draft has moved on (or somebody else edits), so it waits for a decision.
 */
export type Recovery = { kind: 'restored' | 'outdated'; backup: Backup };
/** `waiting`: everything that needs a decision, newest first; they are offered one at a time. */
type Found = { restored: Backup | null; waiting: Backup[] };

type Options = {
    base: LayoutBase;
    userId: number;
    /** As just read from the server; later answers arrive through autosave. */
    draft: LayoutDraftState;
    canManage: boolean;
    /** The other tabs open now: their copies are theirs. */
    others: ReadonlySet<string>;
};

/** What to open: the draft, or this browser's unsent work on top of it. */
export function openDraft(draft: LayoutDraftState, copies: Backup[]): Found & { history: History } {
    const server = toEditorBlocks(draft.blocks);
    const unsent = copies.filter((copy) => !isSavedFormOf(server, copy.blocks));
    // Nobody saved in between and nobody else edits: it goes back in place, and undo returns to the saved draft.
    const restored = (draft.lock === null && unsent.find((copy) => isDraft(copy) && copy.lockVersion === draft.lock_version)) || null;
    return { history: restored ? startHistory(restored.blocks, [server]) : startHistory(server), restored, waiting: unsent.filter((copy) => copy !== restored) };
}

/**
 * The draft in this browser: the sections on screen, undo, autosave, conflicts, and a copy for
 * lost connections. The sections live here and not in the query cache: an answer of the server
 * must never replace what was typed while it was on its way.
 */
export function useLayoutEditor({ base, userId, draft, canManage, others }: Options) {
    const client = useQueryClient();
    const owner = useMemo(() => ({ userId, base }), [userId, base]);
    const { mutateAsync: put } = useSaveDraft(base);
    const [copies] = useState(() => (canManage ? readBackups(owner, others) : []));
    const [start] = useState(() => openDraft(draft, copies));

    const [history, setHistory] = useState(start.history);
    const [found, showFound] = useState<Found>(start);
    const [state, setState] = useState<SaveState>({ kind: start.restored ? 'dirty' : 'saved' });
    const [conflict, setConflict] = useState<Conflict | null>(null);
    /** Somebody else holds the lock. */
    const [locked, setLocked] = useState(draft.lock !== null);
    const [loading, setLoading] = useState(false);
    /** A save of this visit got through. */
    const [savedHere, setSavedHere] = useState(false);
    /** Counts what the canvas has to draw again. */
    const [revision, setRevision] = useState(0);
    const [refused, setRefused] = useState<EditorProblem[]>([]);
    const [checked, setChecked] = useState<EditorProblem[]>([]);

    // Written synchronously, so two canvas messages in one tick build on each other.
    const now = useRef(start.history);
    const flags = useRef({ locked: draft.lock !== null, loading: false, replacing: false });
    const reloading = useRef<Promise<void> | null>(null);
    const offered = useRef<Found>(start);

    const [autosave] = useState<Autosave>(() =>
        createAutosave({
            draft,
            blocks: start.history.now,
            userId,
            put: async (input) => {
                const saved = await put(input);
                setSavedHere(true);
                return saved;
            },
            load: () => loadDraft(base),
            onState: (next) => {
                setState(next);
                if (next.kind === 'invalid') setRefused(next.problems);
                else if (next.kind === 'saved' || next.kind === 'held') setRefused([]);
            },
            onSaved: (saved) => {
                client.setQueryData(layoutKeys.draft(base), saved);
                setRevision((n) => n + 1);
            },
            onConflict: setConflict,
            keep: (blocks, lockVersion) => void keepDraft(owner, blocks && { blocks, lockVersion, at: new Date().toISOString() }),
        }),
    );

    const [actions] = useState(() => {
        const mayEdit = () => canManage && !flags.current.locked && !flags.current.loading;
        const show = (next: History) => {
            now.current = next;
            setHistory(next);
        };
        const apply = (action: HistoryAction) => {
            const before = now.current;
            const next = historyReducer(before, action);
            if (next === before) return;
            show(next);
            const prune = (problems: EditorProblem[]) => problemsAfterEdit(problems, before.now, next.now);
            setRefused(prune);
            setChecked(prune);
            autosave.change(next.now);
            // Typed on the canvas and taken back before a save: none will follow to draw the page again.
            if (action.type !== 'edit' || !autosave.isDirty()) setRevision((n) => n + 1);
        };
        const offer = (next: Partial<Found>) => {
            offered.current = { ...offered.current, ...next };
            showFound(offered.current);
        };
        const putAside = () => {
            const backup = setAside(owner, { blocks: now.current.now, lockVersion: autosave.version(), at: new Date().toISOString() });
            offer({ restored: null, waiting: [backup, ...offered.current.waiting] });
        };
        /** Another document has nothing before it to undo into, unless this person chose to replace theirs. */
        const showDraft = (saved: LayoutDraftState, undoable = false) => {
            const before = now.current;
            const blocks = autosave.adopt(saved);
            show(undoable ? historyReducer(before, { type: 'edit', change: () => blocks, at: Date.now() }) : startHistory(blocks));
            setChecked([]);
        };
        const read = async (undoable: boolean) => {
            flags.current.loading = true;
            setLoading(true);
            try {
                await autosave.pause();
                const saved = await loadDraft(base);
                if (autosave.isDirty()) putAside();
                showDraft(saved, undoable);
            } finally {
                flags.current.loading = false;
                setLoading(false);
                reloading.current = null;
                if (!flags.current.locked) autosave.resume();
            }
        };

        /** Starts again from the saved draft. Work that is not in it is set aside, never dropped. */
        const reload = (): Promise<void> => (reloading.current ??= read(false));

        const settleOffer = (backup: Backup) => {
            dropBackup(backup);
            offer({ restored: null, waiting: offered.current.waiting.filter((other) => other !== backup) });
        };
        /** Only for the tab that edits: of the copies it read, drops those on the page or on the server; and old ones. */
        const tidy = (read: Backup[], open: ReadonlySet<string>) => {
            const { restored, waiting } = offered.current;
            const kept = readBackups(owner, open).some((copy) => isOwnDraft(owner, copy));
            for (const copy of read) {
                if (isOwnDraft(owner, copy) || waiting.some((other) => other.key === copy.key)) continue;
                // What was put back must be in this page's own copy before the old one goes.
                if (copy.key !== restored?.key || kept) dropBackup(copy);
            }
            pruneBackups(owner, open);
        };

        return {
            edit: (change: (blocks: EditorBlock[]) => EditorBlock[], group?: string) => mayEdit() && apply({ type: 'edit', change, group, at: Date.now() }),
            undo: () => mayEdit() && apply({ type: 'undo' }),
            redo: () => mayEdit() && apply({ type: 'redo' }),
            /** What is on screen this very moment, ahead of the next render. */
            current: () => now.current.now,
            /** Saves now. True when the server has everything on screen. */
            flush: () => (canManage && !flags.current.locked ? autosave.flush() : Promise.resolve(!autosave.isDirty())),
            reload,

            /**
             * Lets `send` replace the draft on the server (an old version comes back), then shows it.
             * What was on the page is one undo step away.
             */
            replaceDraft: async (send: (lockVersion: number) => Promise<unknown>): Promise<ReplaceOutcome> => {
                if (!mayEdit() || !(await autosave.flush())) return 'unsaved';
                flags.current.replacing = true;
                try {
                    await send(autosave.version());
                    await reloading.current?.catch(() => undefined);
                    return await (reloading.current = read(true)).then(
                        () => 'done' as const,
                        () => 'unread' as const,
                    );
                } catch (error) {
                    if (!(error instanceof ApiError && error.is('draft-conflict'))) throw error;
                    await reload().catch(() => undefined);
                    return 'outdated';
                } finally {
                    flags.current.replacing = false;
                }
            },

            /** Somebody else edits now: nothing more is sent from here. */
            lose: () => {
                flags.current.locked = true;
                setLocked(true);
                // Unreachable for now: what is on screen stays, and its copy in this browser too.
                void reload().catch(() => undefined);
            },
            /** The other person saved: show it. */
            follow: (version: number) => {
                if (version > autosave.version()) void reload().catch(() => undefined);
            },
            /** The lock is still ours. A newer version was saved while it had lapsed: show it, unless work here would meet it as a conflict. */
            sync: (version: number) => {
                if (version > autosave.version() && autosave.isIdle() && !flags.current.replacing) void reload().catch(() => undefined);
            },
            /** This tab edits now, from the saved draft of `version` on. */
            gain: async (version: number) => {
                await reloading.current?.catch(() => undefined);
                if (version > autosave.version()) await reload();
                // The tab that edited until now may have closed and left its work.
                const open = await openTabs();
                flags.current.locked = false;
                setLocked(false);
                autosave.resume();
                // Nobody saved since this browser's work was set aside: it still fits, so it goes back in place.
                const unstored = offered.current.waiting.filter((backup) => !backup.key);
                const stored = readBackups(owner, open);
                const waiting = [...unstored, ...stored].filter((backup) => !isOwnDraft(owner, backup) && !isSavedFormOf(now.current.now, backup.blocks));
                const mine = autosave.isDirty() ? undefined : waiting.find((backup) => backup.lockVersion === autosave.version());
                if (mine) {
                    show(startHistory(mine.blocks, [now.current.now]));
                    autosave.change(mine.blocks);
                }
                offer({ restored: mine ?? null, waiting: waiting.filter((backup) => backup !== mine) });
                tidy(stored, open);
            },
            /** Before autosave starts: it overwrites the copy of this page, so older work in it moves aside. */
            makeRoom: () => {
                const waiting = offered.current.waiting.map((backup) => {
                    if (!isOwnDraft(owner, backup)) return backup;
                    const moved = setAside(owner, backup);
                    dropBackup(backup);
                    return moved;
                });
                if (waiting.some((backup, index) => backup !== offered.current.waiting[index])) offer({ waiting });
            },
            /** Once autosave keeps its own copy of what was put back. */
            tidyUp: () => {
                if (!flags.current.locked) tidy(copies, others);
            },

            loadTheirs: (theirs: LayoutDraftState) => {
                putAside();
                showDraft(theirs);
            },
            keepMine: () => autosave.overwrite(),

            /** Puts work that was set aside on the page, as one step undo can take back. */
            putBack: (backup: Backup) => {
                if (!mayEdit()) return;
                apply({ type: 'edit', change: () => backup.blocks, at: Date.now() });
                settleOffer(backup);
            },
            /** Seen, or not wanted any more. Only the tab that edits may throw work away. */
            dismissRecovery: () => {
                if (offered.current.restored) offer({ restored: null });
                else if (mayEdit() && offered.current.waiting[0]) settleOffer(offered.current.waiting[0]);
            },
            /** The errors the publish check found. */
            showChecked: setChecked,
            /** The canvas shows something the draft does not hold: draw it again. */
            redraw: () => setRevision((n) => n + 1),
        };
    });

    useEffect(() => {
        if (!canManage) return;
        actions.makeRoom();
        autosave.start();
        actions.tidyUp();
        const online = () => void (autosave.isDirty() && autosave.flush());
        window.addEventListener('online', online);
        return () => {
            window.removeEventListener('online', online);
            autosave.stop();
        };
    }, [autosave, actions, canManage]);

    const problems = useMemo(() => {
        const seen = new Set<string>();
        return [...refused, ...checked].filter((p) => {
            const key = `${p.uuid}|${p.path}|${p.message}`;
            return !seen.has(key) && seen.add(key);
        });
    }, [refused, checked]);

    const offeredNow = found.restored ?? found.waiting[0];
    const recovery: Recovery | null = offeredNow ? { kind: found.restored ? 'restored' : 'outdated', backup: offeredNow } : null;

    return {
        ...actions,
        blocks: history.now,
        canUndo: history.past.length > 0,
        canRedo: history.future.length > 0,
        state,
        conflict,
        recovery,
        problems,
        locked,
        loading,
        readOnly: !canManage || locked || loading,
        revision,
        savedHere,
        /** Changes that are still to be saved. Not a text that is too long: no save brings that to the page. */
        pending: state.kind !== 'saved' && state.kind !== 'held',
        /** The version of the draft on screen. */
        version: autosave.version(),
        /** Work this browser would lose sight of when the page closes. */
        unsaved: canManage && !locked && state.kind !== 'saved',
    };
}

export type LayoutEditor = ReturnType<typeof useLayoutEditor>;
