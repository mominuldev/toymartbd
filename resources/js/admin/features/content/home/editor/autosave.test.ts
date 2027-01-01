import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, PROBLEM } from '@/lib/api';
import { AUTOSAVE_MS, createAutosave, type Conflict, type SaveState } from './autosave';
import { newBlock } from './document';
import type { EditorBlock, LayoutDraftState, SaveDraftInput } from './types';

beforeEach(() => vi.useFakeTimers());
afterEach(() => vi.useRealTimers());

const page = (title: string | null): EditorBlock[] => [{ ...newBlock('faq', { title }), uuid: 'a' }];
const draft = (blocks: EditorBlock[], lock_version: number, by = 7): LayoutDraftState =>
    ({ blocks: blocks.map((b, position) => ({ ...b, id: position + 1, position })), lock_version, saved_by: { id: by, name: `U${by}` }, saved_at: null, lock: null, schedule: null }) as unknown as LayoutDraftState;
const refusal = (status: number, extra: Record<string, unknown> = {}) => new ApiError(status, { type: `${PROBLEM}x`, title: 'No', status, ...extra });
const taken = (theirs: LayoutDraftState) => refusal(409, { type: `${PROBLEM}draft-conflict`, draft: theirs });

/** A server whose answers the test gives one by one. */
function setup(start = draft(page('0'), 1)) {
    const requests: Array<{ input: SaveDraftInput; answer: (draft: LayoutDraftState) => Promise<void>; fail: (error: unknown) => Promise<void> }> = [];
    const states: SaveState[] = [];
    const conflicts: Array<Conflict | null> = [];
    const keep = vi.fn<(blocks: EditorBlock[] | null, lockVersion: number) => void>();
    const onSaved = vi.fn<(draft: LayoutDraftState) => void>();
    const load = vi.fn<() => Promise<LayoutDraftState>>();
    const settle = () => vi.advanceTimersByTimeAsync(0);
    const autosave = createAutosave({
        draft: start,
        userId: 7,
        put: (input) =>
            new Promise((resolve, reject) => {
                requests.push({ input, answer: (d) => (resolve(d), settle().then(() => undefined)), fail: (e) => (reject(e), settle().then(() => undefined)) });
            }),
        load,
        onState: (state) => states.push(state),
        onSaved,
        onConflict: (conflict) => conflicts.push(conflict),
        keep,
    });
    return { autosave, requests, states, conflicts, keep, onSaved, load, pause: (ms = AUTOSAVE_MS) => vi.advanceTimersByTimeAsync(ms), last: () => states.at(-1)?.kind };
}

describe('autosave', () => {
    it('waits for a pause, keeps a copy at once, and sends the version it built on', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        await s.pause(AUTOSAVE_MS - 1);
        s.autosave.change(page('2'));
        expect(s.keep).toHaveBeenLastCalledWith(page('2'), 1);
        await s.pause(AUTOSAVE_MS - 1);
        expect(s.requests).toHaveLength(0);
        await s.pause(1);
        expect(s.requests.map((r) => r.input)).toEqual([{ lock_version: 1, blocks: page('2') }]);
        await s.requests[0]!.answer(draft(page('2'), 2));
        expect(s.last()).toBe('saved');
        expect(s.keep).toHaveBeenLastCalledWith(null, 2);
    });

    it('holds back a section with a text that is too long, and saves the others', async () => {
        const two = (a: string, b: string): EditorBlock[] => [...page(a), { ...newBlock('faq', { title: b }), uuid: 'b' }];
        const s = setup(draft(two('0', '0'), 1));
        const long = 'x'.repeat(121);
        s.autosave.change(two(long, '1'));
        await s.pause();
        expect(s.requests[0]!.input.blocks).toEqual(two('0', '1'));
        await s.requests[0]!.answer(draft(two('0', '1'), 2));
        expect(s.last()).toBe('held');
        expect(s.keep).toHaveBeenLastCalledWith(two(long, '1'), 2);
        // Nothing else to send: no loop, and a flush says it is not all saved.
        await s.pause(60_000);
        expect(await s.autosave.flush()).toBe(false);
        expect(s.requests).toHaveLength(1);
        s.autosave.change(two('x'.repeat(120), '1'));
        await s.pause();
        expect(s.requests[1]!.input).toEqual({ lock_version: 2, blocks: two('x'.repeat(120), '1') });
        await s.requests[1]!.answer(draft(two('x'.repeat(120), '1'), 3));
        expect(s.last()).toBe('saved');
    });

    it('never loses what is typed during a save, and never takes the answer’s content over it', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        await s.pause();
        s.autosave.change(page('12'));
        await s.pause(); // the pause ends while the first save is still out
        expect(s.requests).toHaveLength(1);
        await s.requests[0]!.answer(draft(page('1 normalised'), 2));
        expect(s.autosave.blocks()).toEqual(page('12'));
        expect(s.last()).toBe('dirty');
        expect(s.keep).toHaveBeenLastCalledWith(page('12'), 2);
        await s.pause();
        expect(s.requests[1]!.input).toEqual({ lock_version: 2, blocks: page('12') });
        await s.requests[1]!.answer(draft(page('12'), 3));
        expect(s.last()).toBe('saved');
    });

    it('does not save again because the server normalised an answer', async () => {
        const s = setup();
        s.autosave.change(page(''));
        await s.pause();
        await s.requests[0]!.answer(draft(page(null), 2));
        await s.pause(60_000);
        expect(s.requests).toHaveLength(1);
        expect(s.autosave.blocks()).toEqual(page(''));
    });

    it('sends the undo of a change that was in flight', async () => {
        const s = setup();
        const original = s.autosave.blocks();
        s.autosave.change(page('1'));
        await s.pause();
        s.autosave.change(original);
        await s.requests[0]!.answer(draft(page('1'), 2));
        await s.pause();
        expect(s.requests[1]!.input).toEqual({ lock_version: 2, blocks: original });
    });

    it('settles without a request when undo returns to the saved draft', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        s.autosave.change(page('0'));
        await s.pause(60_000);
        expect(s.requests).toHaveLength(0);
        expect(s.last()).toBe('saved');
        expect(s.keep).toHaveBeenLastCalledWith(null, 1);
    });

    it('tries again on its own after a lost connection', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        await s.pause();
        await s.requests[0]!.fail(new TypeError('Failed to fetch'));
        expect(s.last()).toBe('offline');
        await s.pause(3_000);
        await s.requests[1]!.fail(refusal(503));
        await s.pause(5_999);
        expect(s.requests).toHaveLength(2);
        await s.pause(1);
        await s.requests[2]!.answer(draft(page('1'), 2));
        expect(s.last()).toBe('saved');
    });

    it('recognises its own save whose answer was lost, also after more typing', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        await s.pause();
        await s.requests[0]!.fail(new TypeError('Failed to fetch'));
        s.autosave.change(page('12'));
        await s.pause();
        // The server had taken '1' after all.
        await s.requests[1]!.fail(taken(draft(page('1'), 2)));
        expect(s.conflicts).toEqual([]);
        expect(s.requests[2]!.input).toEqual({ lock_version: 2, blocks: page('12') });
    });

    it('asks the server when undo follows a lost answer', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        await s.pause();
        await s.requests[0]!.fail(new TypeError('Failed to fetch'));
        s.autosave.change(page('0'));
        await s.pause();
        await s.requests[1]!.fail(taken(draft(page('1'), 2)));
        expect(s.requests[2]!.input).toEqual({ lock_version: 2, blocks: page('0') });
    });

    it('goes on when only the version moved', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        await s.pause();
        await s.requests[0]!.fail(taken(draft(page('0'), 5, 8)));
        expect(s.conflicts).toEqual([]);
        expect(s.requests[1]!.input.lock_version).toBe(5);
    });

    it('stops at a conflict until a version is chosen', async () => {
        const s = setup();
        const theirs = draft(page('theirs'), 2, 8);
        s.autosave.change(page('mine'));
        await s.pause();
        await s.requests[0]!.fail(taken(theirs));
        expect(s.last()).toBe('conflict');
        expect(s.conflicts.at(-1)).toEqual({ theirs, base: page('0') });
        s.autosave.change(page('mine 2'));
        await s.pause(60_000);
        expect(await s.autosave.flush()).toBe(false);
        expect(s.requests).toHaveLength(1);

        const done = s.autosave.overwrite();
        await s.pause(0);
        expect(s.conflicts.at(-1)).toBeNull();
        expect(s.requests[1]!.input).toEqual({ lock_version: 2, blocks: page('mine 2') });
        await s.requests[1]!.answer(draft(page('mine 2'), 3));
        expect(await done).toBe(true);
    });

    it('continues from the chosen draft after a conflict', async () => {
        const s = setup();
        s.autosave.change(page('mine'));
        await s.pause();
        await s.requests[0]!.fail(taken(draft(page('theirs'), 2, 8)));
        expect(s.autosave.adopt(draft(page('theirs'), 2, 8))).toEqual(page('theirs'));
        expect(s.last()).toBe('saved');
        s.autosave.change(page('next'));
        await s.pause();
        expect(s.requests[1]!.input).toEqual({ lock_version: 2, blocks: page('next') });
    });

    it('reads the draft itself when a 409 does not carry it', async () => {
        const s = setup();
        s.load.mockResolvedValue(draft(page('theirs'), 2, 8));
        s.autosave.change(page('mine'));
        await s.pause();
        await s.requests[0]!.fail(refusal(409, { type: `${PROBLEM}draft-conflict` }));
        expect(s.last()).toBe('conflict');
    });

    it('opens no conflict for another kind of 409', async () => {
        const s = setup();
        s.autosave.change(page('mine'));
        await s.pause();
        await s.requests[0]!.fail(refusal(409, { type: `${PROBLEM}conflict` }));
        expect(s.last()).toBe('error');
        expect(s.conflicts).toEqual([]);
    });

    it('ties a 422 to its section, keeps the copy, and waits for an edit', async () => {
        const s = setup();
        s.autosave.change(page('bad'));
        await s.pause();
        await s.requests[0]!.fail(refusal(422, { errors: [{ field: 'blocks.0.content.title', message: 'Too long.' }] }));
        expect(s.states.at(-1)).toMatchObject({ kind: 'invalid', problems: [{ uuid: 'a', path: 'title', message: 'Too long.' }] });
        expect(s.keep).toHaveBeenLastCalledWith(page('bad'), 1);
        await s.pause(60_000);
        expect(s.requests).toHaveLength(1);
        s.autosave.change(page('good'));
        await s.pause();
        expect(s.requests).toHaveLength(2);
    });

    it('sends the fix typed while the refusal was on its way', async () => {
        const s = setup();
        s.autosave.change(page('bad'));
        await s.pause();
        s.autosave.change(page('good'));
        await s.pause();
        await s.requests[0]!.fail(refusal(422, { errors: [] }));
        await s.pause();
        expect(s.requests[1]!.input.blocks).toEqual(page('good'));
    });

    it('flush saves everything, also what is typed meanwhile', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        const flushed = s.autosave.flush();
        await s.pause(0);
        s.autosave.change(page('12'));
        await s.requests[0]!.answer(draft(page('1'), 2));
        await s.requests[1]!.answer(draft(page('12'), 3));
        expect(await flushed).toBe(true);
        expect(s.autosave.isDirty()).toBe(false);
    });

    it('sends nothing after the lock is lost', async () => {
        const s = setup();
        s.autosave.change(page('1'));
        await s.autosave.pause();
        await s.pause(60_000);
        expect(await s.autosave.flush()).toBe(false);
        expect(s.requests).toHaveLength(0);
        expect(s.autosave.isDirty()).toBe(true);
        s.autosave.resume();
        await s.pause();
        expect(s.requests).toHaveLength(1);
    });
});
