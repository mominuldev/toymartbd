import type { EditorBlock } from './types';

const LIMIT = 100;
/** Typing in one field is one step, until a pause this long. */
const PAUSE_MS = 1500;

export interface History {
    now: EditorBlock[];
    past: EditorBlock[][];
    future: EditorBlock[][];
    group: string | null;
    at: number;
}

export type HistoryAction =
    | { type: 'edit'; change: (blocks: EditorBlock[]) => EditorBlock[]; group?: string; at: number }
    | { type: 'undo' }
    | { type: 'redo' }
    /** Another document: nothing before it can be undone into it. */
    | { type: 'reset'; blocks: EditorBlock[] };

export const startHistory = (now: EditorBlock[], past: EditorBlock[][] = []): History => ({ now, past, future: [], group: null, at: 0 });

export function historyReducer(state: History, action: HistoryAction): History {
    switch (action.type) {
        case 'edit': {
            const now = action.change(state.now);
            if (now === state.now) return state;
            const joined = action.group !== undefined && action.group === state.group && action.at - state.at < PAUSE_MS;
            return { now, past: joined ? state.past : [...state.past, state.now].slice(-LIMIT), future: [], group: action.group ?? null, at: action.at };
        }
        case 'undo': {
            const now = state.past.at(-1);
            return now ? { now, past: state.past.slice(0, -1), future: [state.now, ...state.future], group: null, at: 0 } : state;
        }
        case 'redo': {
            const [now, ...future] = state.future;
            return now ? { now, past: [...state.past, state.now], future, group: null, at: 0 } : state;
        }
        case 'reset':
            return startHistory(action.blocks);
    }
}
