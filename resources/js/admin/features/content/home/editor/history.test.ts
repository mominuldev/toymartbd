import { describe, expect, it } from 'vitest';
import { insertAt, newBlock, patchBlock, removeBlock } from './document';
import { historyReducer, startHistory, type History } from './history';

const a = { ...newBlock('faq', { title: '' }), uuid: 'a' };
const type = (state: History, title: string, at: number, group = 'a:content.title') => historyReducer(state, { type: 'edit', change: (now) => patchBlock(now, 'a', { content: { title } }), group, at });
const titleOf = (state: History) => state.now[0]?.content.title;

describe('history', () => {
    it('makes typing in one field one step, until a pause or another field', () => {
        let state = startHistory([a]);
        state = type(state, 'H', 10_000);
        state = type(state, 'He', 11_000);
        state = type(state, 'Hey', 12_000);
        expect(state.past).toHaveLength(1);
        state = type(state, 'Hey!', 14_000);
        expect(state.past).toHaveLength(2);
        state = type(state, 'Hey?', 14_100, 'a:other');
        expect(state.past).toHaveLength(3);
        state = historyReducer(state, { type: 'undo' });
        state = historyReducer(state, { type: 'undo' });
        expect(titleOf(state)).toBe('Hey');
        state = historyReducer(state, { type: 'redo' });
        expect(titleOf(state)).toBe('Hey!');
    });

    it('undoes adding and deleting, and an edit ends the redo line', () => {
        const b = { ...a, uuid: 'b' };
        let state = historyReducer(startHistory([a]), { type: 'edit', change: (now) => insertAt(now, b, 1), at: 1 });
        state = historyReducer(state, { type: 'edit', change: (now) => removeBlock(now, 'a'), at: 2 });
        state = historyReducer(state, { type: 'undo' });
        expect(state.now.map((x) => x.uuid)).toEqual(['a', 'b']);
        state = type(state, 'x', 3);
        expect(historyReducer(state, { type: 'redo' })).toBe(state);
        // Typing after an undo never joins the step before it.
        expect(state.past).toHaveLength(2);
    });

    it('ignores a change that changes nothing and forgets everything on reset', () => {
        const state = type(startHistory([a]), 'x', 1);
        expect(historyReducer(state, { type: 'edit', change: (now) => now, at: 2 })).toBe(state);
        const reset = historyReducer(state, { type: 'reset', blocks: [] });
        expect(historyReducer(reset, { type: 'undo' })).toBe(reset);
    });

    it('keeps the newest 100 steps', () => {
        let state = startHistory([a]);
        for (let i = 0; i < 130; i++) state = type(state, String(i), i, `g${i}`);
        expect(state.past).toHaveLength(100);
    });
});
