import { useCallback, useEffect, useRef, useState } from 'react';
import { postLock, releaseLock, type LayoutBase } from '../api';
import { newUuid } from './document';
import type { LockState } from './types';

/** The server forgets a lock after 90 seconds without one of these. */
export const HEARTBEAT_MS = 30_000;

/**
 * Locks of this tab that could not be given back, because the session had ended: after signing in
 * again the same page goes on with its own lock instead of waiting for it to lapse. In memory, so
 * never another tab's.
 */
const unreleased = new Map<LayoutBase, string>();

/**
 * Releases of this tab still on their way. The next visit to the same page waits for it: asking first,
 * it would meet the lock of the visit before and call this very tab "another tab".
 */
const leaving = new Map<LayoutBase, Promise<void>>();

export interface LockEvents {
    /** This tab may edit from now on. Resolves once it shows the saved draft of `version`; a rejection leaves it locked. */
    onGained: (version: number) => Promise<void>;
    /** Someone else edits now; nothing may be saved from here any more. */
    onLost: () => void;
    /** Still this tab, and the draft is at `version`: newer than here when somebody saved while the lock had lapsed. */
    onKept: (version: number) => void;
    /** Someone else is editing and the draft is at `version`. */
    onFollow: (version: number) => void;
}

/**
 * "{name} is editing this page." The lock is advice: `lock_version` protects the data. So an
 * unreachable lock never stops anyone, and a tab nobody has contradicted may edit.
 */
export function useLayoutLock(base: LayoutBase, first: { name: string } | null, active: boolean, events: LockEvents) {
    const [holder, setHolder] = useState<string | null>(first?.name ?? null);
    const latest = useRef(events);
    latest.current = events;
    const locked = useRef(first !== null);
    const beat = useRef<(force?: boolean) => Promise<boolean>>(() => Promise.resolve(false));

    useEffect(() => {
        if (!active) return;
        // One token per visit: a duplicated tab copies sessionStorage and would pass for this one.
        let token: string | null = null;
        let asking: Promise<unknown> | null = null;
        let live = true;
        let last = 0;

        const ask = async (force = false): Promise<boolean> => {
            const turn = ++last;
            while (leaving.has(base)) await leaving.get(base);
            if (!live) return false;
            if (token === null) {
                token = unreleased.get(base) ?? newUuid();
                unreleased.delete(base);
            }
            let state: LockState;
            const sent = postLock(base, { token, ...(force ? { force } : {}) });
            asking = sent;
            try {
                state = await sent;
            } catch {
                return false; // the next one may get through
            } finally {
                if (asking === sent) asking = null;
            }
            // A slow answer must not undo what a later one said.
            if (!live || turn !== last) return false;
            if (state.mine) {
                if (locked.current) {
                    try {
                        await latest.current.onGained(state.lock_version);
                    } catch {
                        return false;
                    }
                    if (!live) return false;
                    locked.current = false;
                } else latest.current.onKept(state.lock_version);
                setHolder(null);
                return true;
            }
            setHolder(state.name);
            if (locked.current) latest.current.onFollow(state.lock_version);
            else {
                locked.current = true;
                latest.current.onLost();
            }
            return false;
        };
        beat.current = ask;

        void ask();
        const timer = window.setInterval(() => void ask(), HEARTBEAT_MS);
        const release = async (): Promise<void> => {
            const mine = token;
            if (mine === null) return; // never asked
            try {
                await releaseLock(base, mine);
                unreleased.delete(base);
            } catch {
                unreleased.set(base, mine);
            }
        };
        const hide = () => void release(); // at once: the page may not live to wait
        const leave = async (): Promise<void> => {
            // A release that overtook the request before it would leave the lock behind.
            if (asking) await asking.catch(() => undefined);
            await release();
        };
        // Back from the browser's page cache: the lock was given up on leaving.
        const restored = (event: PageTransitionEvent) => event.persisted && void ask();
        window.addEventListener('pagehide', hide);
        window.addEventListener('pageshow', restored);
        return () => {
            live = false;
            window.clearInterval(timer);
            window.removeEventListener('pagehide', hide);
            window.removeEventListener('pageshow', restored);
            if (token === null) return;
            const gone = leave().finally(() => {
                if (leaving.get(base) === gone) leaving.delete(base);
            });
            leaving.set(base, gone);
        };
    }, [base, active]);

    return {
        /** Who edits instead of this tab, or null. */
        holder,
        /** True when this tab edits now. */
        takeOver: useCallback(() => beat.current(true), []),
        /** Asks again at once, for example when a save met a newer version. */
        check: useCallback(() => beat.current(), []),
    };
}
