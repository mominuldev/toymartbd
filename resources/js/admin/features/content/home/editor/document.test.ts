import { describe, expect, it, vi } from 'vitest';
import type { CmsBlock } from '../api';
import { changesBetween, duplicateBlock, getAt, insertAt, isSavedFormOf, moveTo, newBlock, newUuid, patchBlock, problemsAfterEdit, removeBlock, reorder, sameValue, setAt, toEditorBlocks } from './document';
import type { EditorBlock, EditorProblem } from './types';

const block = (uuid: string, patch: Partial<EditorBlock> = {}): EditorBlock => ({ ...newBlock('faq', { title: uuid }), uuid, ...patch });
const list = [block('a'), block('b'), block('c')];
const ids = (blocks: EditorBlock[]) => blocks.map((b) => b.uuid).join('');

describe('document', () => {
    it('reads the server draft in page order, without what only the server knows', () => {
        const server = (uuid: string, position: number): CmsBlock => ({ ...block(uuid), id: position + 10, position, updated_at: null }) as unknown as CmsBlock;
        const blocks = toEditorBlocks([server('b', 1), { ...server('a', 0), content: [] as unknown as CmsBlock['content'] }]);
        expect(ids(blocks)).toBe('ab');
        expect(blocks[0]!.content).toEqual({});
        expect(Object.keys(blocks[0]!)).not.toContain('id');
        expect(Object.keys(blocks[0]!)).not.toContain('position');
    });

    it('moves into the gap counted before the move', () => {
        expect(ids(moveTo(list, 'a', 2))).toBe('bac');
        expect(ids(moveTo(list, 'a', 3))).toBe('bca');
        expect(ids(moveTo(list, 'c', 0))).toBe('cab');
        expect(moveTo(list, 'b', 1)).toBe(list);
        expect(moveTo(list, 'b', 2)).toBe(list);
        expect(moveTo(list, 'x', 0)).toBe(list);
        expect(moveTo(list, 'a', -1)).toBe(list);
        expect(ids(moveTo(list, 'a', 99))).toBe('bca');
    });

    it('adds, copies, removes and reorders; no change keeps the identity', () => {
        expect(ids(insertAt(list, block('x'), 1))).toBe('axbc');
        expect(ids(insertAt(list, block('x'), 99))).toBe('abcx');
        const copied = duplicateBlock(list, 'b', 'n');
        expect(ids(copied)).toBe('abnc');
        expect(copied[2]!.content).toEqual(list[1]!.content);
        expect(copied[2]!.content).not.toBe(list[1]!.content);
        expect(ids(removeBlock(list, 'b'))).toBe('ac');
        expect(removeBlock(list, 'x')).toBe(list);
        expect(ids(reorder(list, ['c', 'a', 'b']))).toBe('cab');
        expect(reorder(list, ['a', 'b', 'c'])).toBe(list);
        // A section added meanwhile is not lost by an older order.
        expect(ids(reorder(list, ['c', 'a']))).toBe('cab');
    });

    it('patches one section and leaves the others alone', () => {
        const next = patchBlock(list, 'b', { label: 'B' });
        expect(next[0]).toBe(list[0]);
        expect(next[1]).toMatchObject({ uuid: 'b', label: 'B' });
        expect(patchBlock(list, 'b', { label: null })).toBe(list);
    });

    it('starts a section from a copy of the defaults', () => {
        const defaults = { items: [{ q: 1 }] };
        const made = newBlock('faq', defaults);
        expect(made.content).toEqual(defaults);
        expect(made.content.items).not.toBe(defaults.items);
    });

    it('makes v4 uuids also without a secure context', () => {
        vi.stubGlobal('crypto', { getRandomValues: (bytes: Uint8Array) => bytes.fill(255) });
        expect(newUuid()).toBe('ffffffff-ffff-4fff-bfff-ffffffffffff');
        vi.unstubAllGlobals();
    });

    it('reads and writes by path', () => {
        const content = { slides: [{ headline: 'A' }, { headline: 'B' }], keep: {} };
        const next = setAt(content, 'slides.1.headline', 'C');
        expect(getAt(next, 'slides.1.headline')).toBe('C');
        expect(next.slides[0]).toBe(content.slides[0]);
        expect(next.keep).toBe(content.keep);
        expect(getAt(content, 'slides.constructor')).toBeUndefined();
    });

    it('compares whatever the key order', () => {
        expect(sameValue({ a: 1, b: [{ c: null }] }, { b: [{ c: null }], a: 1 })).toBe(true);
        expect(sameValue({ a: '' }, { a: null })).toBe(false);
        expect(sameValue([1, 2], [2, 1])).toBe(false);
    });

    it('recognises its own save in the normalised form', () => {
        const sent = [block('a', { content: { title: ' Hi ', sub: '', proof: { label: '' } }, starts_at: '2027-01-02T00:00:00+06:00' })];
        const server = [block('a', { content: { title: 'Hi', sub: null, proof: null, slider: { loop: false } }, starts_at: '2027-01-01T18:00:00Z' })];
        expect(isSavedFormOf(server, sent)).toBe(true);
        expect(isSavedFormOf([block('a', { content: { title: 'Ho' } })], sent)).toBe(false);
        expect(isSavedFormOf([], sent)).toBe(false);
    });

    it('drops a problem once its value changes or its section goes', () => {
        const problem = (uuid: string | null, path: string | null): EditorProblem => ({ uuid, path, message: 'm', severity: 'error' });
        const problems = [problem('a', 'title'), problem('b', 'title'), problem('a', 'ends_at'), problem('c', null), problem(null, null)];
        const edited = patchBlock(list, 'a', { content: { title: 'new' } });
        expect(problemsAfterEdit(problems, list, edited)).toEqual([problems[1], problems[2], problems[3], problems[4]]);
        expect(problemsAfterEdit(problems, list, patchBlock(list, 'a', { ends_at: '2027-01-01T00:00:00Z' }))).not.toContain(problems[2]);
        expect(problemsAfterEdit(problems, list, removeBlock(list, 'c'))).not.toContain(problems[3]);
        // Moving a section fixes nothing.
        expect(problemsAfterEdit(problems, list, moveTo(list, 'a', 3))).toBe(problems);
    });

    it('lists what one person changed', () => {
        const after = [block('c', { is_enabled: false }), block('a', { label: 'x' }), block('n')];
        const kinds = changesBetween(list, after).map((c) => (c.kind === 'order' ? 'order' : `${c.kind}:${c.block.uuid}`));
        expect(kinds).toEqual(['hidden:c', 'changed:a', 'added:n', 'removed:b', 'order']);
        expect(changesBetween(list, list)).toEqual([]);
    });
});
