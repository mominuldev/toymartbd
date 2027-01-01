import { afterEach, describe, expect, it, vi } from 'vitest';
import { dropBackup, isOwnDraft, keepDraft, KEPT, openTabs, pruneBackups, readBackups, setAside, TAB, type Backup } from './backup';
import { newBlock } from './document';
import type { LayoutDraftState } from './types';
import { openDraft } from './useLayoutEditor';

afterEach(() => {
    localStorage.clear();
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
});

const owner = { userId: 7, base: '/content/home' } as const;
const none: ReadonlySet<string> = new Set();
const saved = { ...newBlock('faq', { title: 'Saved' }), uuid: 'a' };
const typed = { ...saved, content: { title: 'Typed' } };
const backup: Backup = { blocks: [typed], lockVersion: 3, at: '2027-01-01T06:00:00Z' };
const closedKey = 'tm-layout-draft:7:/content/home:closed';
const fromClosed: Backup = { ...backup, key: closedKey };
const store = (key: string, value: Backup) => localStorage.setItem(key, JSON.stringify(value));
const draft = (patch: Partial<LayoutDraftState> = {}) => ({ blocks: [{ ...saved, id: 1, position: 0 }], lock_version: 3, lock: null, ...patch }) as unknown as LayoutDraftState;

describe('backup', () => {
    it('is kept per person and layout', () => {
        keepDraft(owner, backup);
        const [mine] = readBackups(owner, none);
        expect(mine).toMatchObject(backup);
        expect(isOwnDraft(owner, mine!)).toBe(true);
        expect(readBackups({ ...owner, userId: 8 }, none)).toEqual([]);
        expect(readBackups({ ...owner, base: '/content/pages/3/layout' }, none)).toEqual([]);
        keepDraft(owner, null);
        expect(readBackups(owner, none)).toEqual([]);
    });

    it('never touches or offers the copy of another open tab, and offers it once that tab is closed', () => {
        store(closedKey, backup);
        const open = new Set(['closed']);
        keepDraft(owner, { ...backup, lockVersion: 4 });
        keepDraft(owner, null);
        pruneBackups(owner, open, Date.parse('2028-01-01T00:00:00Z'));
        expect(localStorage.getItem(closedKey)).not.toBeNull();
        expect(readBackups(owner, open)).toEqual([]);
        expect(readBackups(owner, none)).toEqual([fromClosed]);
    });

    it('asks the browser which tabs are open', async () => {
        expect(await openTabs()).toEqual(new Set()); // no Web Locks here
        const request = vi.fn(() => new Promise(() => undefined));
        vi.stubGlobal('navigator', { locks: { request, query: async () => ({ held: [{ name: `tm-layout-tab:${TAB}` }, { name: 'tm-layout-tab:b' }, { name: 'other' }] }) } });
        expect(await openTabs()).toEqual(new Set(['b']));
        expect(request).toHaveBeenCalledWith(`tm-layout-tab:${TAB}`, expect.any(Function));
    });

    it('keeps everything that was set aside, newest first, up to a few', () => {
        for (let day = 1; day <= KEPT + 2; day++) setAside(owner, { ...backup, at: `2027-01-0${day}T00:00:00Z` });
        expect(readBackups(owner, none)).toHaveLength(KEPT + 2);
        pruneBackups(owner, none, Date.parse('2027-01-10T00:00:00Z'));
        expect(readBackups(owner, none).map(({ at }) => at.slice(8, 10))).toEqual(['07', '06', '05', '04', '03']);
        dropBackup(readBackups(owner, none)[0]!);
        expect(readBackups(owner, none)).toHaveLength(KEPT - 1);
        pruneBackups(owner, none, Date.parse('2027-03-01T00:00:00Z'));
        expect(readBackups(owner, none)).toEqual([]);
    });

    it('ignores what it cannot read and survives a full storage', () => {
        for (const bad of ['{', 'null', '{"lockVersion":1}', '{"lockVersion":1,"at":"x","blocks":[{"uuid":1}]}']) {
            localStorage.setItem(closedKey, bad);
            expect(readBackups(owner, none)).toEqual([]);
        }
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new Error('QuotaExceededError');
        });
        expect(keepDraft(owner, backup)).toBe(false);
        expect(setAside(owner, backup)).toEqual({ ...backup, key: undefined });
    });

    it('puts unsent work back in place when the draft has not moved, with the saved draft one undo away', () => {
        const older: Backup = { ...fromClosed, key: `${closedKey}-2` };
        const { history, restored, waiting } = openDraft(draft(), [fromClosed, older]);
        expect(history.now).toEqual([typed]);
        expect(history.past).toEqual([[saved]]);
        expect(restored).toBe(fromClosed);
        expect(waiting).toEqual([older]);
    });

    it('never puts it over a newer draft, or while somebody else edits', () => {
        for (const changed of [draft({ lock_version: 4 }), draft({ lock: { name: 'Rina', mine: false } })]) {
            const { history, restored, waiting } = openDraft(changed, [fromClosed]);
            expect(history.now).toEqual([saved]);
            expect(restored).toBeNull();
            expect(waiting).toEqual([fromClosed]);
        }
    });

    it('skips a copy the server already has, and still offers work set aside before', () => {
        expect(openDraft(draft({ lock_version: 4 }), [{ ...fromClosed, blocks: [saved] }]).waiting).toEqual([]);
        const aside = setAside(owner, backup);
        expect(openDraft(draft(), [aside])).toMatchObject({ restored: null, waiting: [aside] });
    });
});
