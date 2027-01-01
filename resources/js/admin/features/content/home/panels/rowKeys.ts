import { useState } from 'react';

let counter = 0;
const newKey = (): string => `row-${(counter += 1)}`;

/**
 * Keys for the next list. A row that is the same object keeps its key wherever it moved. A row
 * that was edited is a new object at the same place, so it takes the key left over there. What is
 * still unmatched is a new row.
 */
export function matchKeys(before: readonly object[], keys: readonly string[], after: readonly object[]): string[] {
    const free = new Set(before.map((_, index) => index));
    const found: Array<string | undefined> = after.map((row) => {
        const index = before.findIndex((old, i) => old === row && free.has(i));
        if (index < 0) return undefined;
        free.delete(index);
        return keys[index];
    });
    return found.map((key, index) => {
        if (key !== undefined) return key;
        // After an added or removed row the places no longer line up: only an equal length pairs them.
        if (before.length !== after.length || !free.has(index)) return newKey();
        free.delete(index);
        return keys[index] ?? newKey();
    });
}

/**
 * Stable React keys for rows that carry no id of their own (slides, questions …), so a row keeps
 * its inputs, focus and open state when it is edited, moved, or restored by undo.
 */
export function useRowKeys(list: readonly object[]): string[] {
    const [state, setState] = useState(() => ({ list, keys: list.map(newKey) }));
    const same = state.list.length === list.length && state.list.every((row, index) => row === list[index]);
    if (same) return state.keys;
    const next = { list, keys: matchKeys(state.list, state.keys, list) };
    setState(next);
    return next.keys;
}
