import { useEffect, useRef, useState } from 'react';
import { useBlocker } from 'react-router';

/**
 * Leaving with unsaved work first saves it. Only when that fails does the person decide. An
 * expired session goes to /login unasked: the work is kept in this browser.
 */
export function useLeaveGuard(unsaved: boolean, flush: () => Promise<boolean>) {
    const [asking, setAsking] = useState(false);
    const save = useRef(flush);
    save.current = flush;

    const blocker = useBlocker(({ currentLocation, nextLocation }) => unsaved && currentLocation.pathname !== nextLocation.pathname && nextLocation.pathname !== '/login');
    const latest = useRef(blocker);
    latest.current = blocker;

    useEffect(() => {
        if (blocker.state !== 'blocked') return;
        let live = true;
        void save.current().then((saved) => {
            if (!live) return;
            if (saved) latest.current.proceed?.();
            else setAsking(true);
        });
        return () => {
            live = false;
        };
    }, [blocker.state]);

    useEffect(() => {
        if (!unsaved) return;
        const onUnload = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', onUnload);
        return () => window.removeEventListener('beforeunload', onUnload);
    }, [unsaved]);

    return {
        asking: asking && blocker.state === 'blocked',
        leave: () => {
            setAsking(false);
            blocker.proceed?.();
        },
        stay: () => {
            setAsking(false);
            blocker.reset?.();
        },
    };
}
