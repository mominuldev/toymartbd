import { StrictMode } from 'react';
import { cleanup, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { postLock, releaseLock } from '../api';
import { useLayoutLock, type LockEvents } from './useLayoutLock';

vi.mock('../api', () => ({ postLock: vi.fn(), releaseLock: vi.fn() }));
afterEach(cleanup);

const wait = (ms: number) => new Promise((done) => setTimeout(done, ms));

/** A server with one lock. A release arrives after the requests sent just behind it. */
function server() {
    const at = { token: null as string | null };
    vi.mocked(postLock).mockImplementation(async (_base, { token }) => {
        await wait(5);
        at.token ??= token;
        return { name: 'Karim', mine: at.token === token, lock_version: 1 };
    });
    vi.mocked(releaseLock).mockImplementation(async (_base, token) => {
        await wait(20);
        if (at.token === token) at.token = null;
    });
    return at;
}
const events = (): LockEvents => ({ onGained: vi.fn(() => Promise.resolve()), onLost: vi.fn(), onKept: vi.fn(), onFollow: vi.fn() });

describe('useLayoutLock', () => {
    it('does not meet its own lock when the page is left and opened again at once', async () => {
        const at = server();
        const first = renderHook(() => useLayoutLock('/content/home', null, true, events()));
        await waitFor(() => expect(at.token).not.toBeNull());
        first.unmount();
        const again = events();
        const { result } = renderHook(() => useLayoutLock('/content/home', null, true, again));
        await waitFor(() => expect(again.onKept).toHaveBeenCalled());
        expect(result.current.holder).toBeNull();
        expect(again.onLost).not.toHaveBeenCalled();
    });

    it('nor when React mounts it twice, and leaves no lock behind', async () => {
        const at = server();
        const seen = events();
        const { result, unmount } = renderHook(() => useLayoutLock('/content/home', null, true, seen), { wrapper: StrictMode });
        await waitFor(() => expect(seen.onKept).toHaveBeenCalled());
        expect(result.current.holder).toBeNull();
        expect(seen.onLost).not.toHaveBeenCalled();
        unmount();
        await waitFor(() => expect(at.token).toBeNull());
    });
});
