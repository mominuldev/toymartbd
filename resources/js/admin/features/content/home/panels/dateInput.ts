/*
 * A datetime-local input hands out '' while it is half filled in, and passes through years such as
 * 0002 and 0202 while "2027" is typed. None of that is a date to save.
 */

export type DateState = 'empty' | 'partial' | 'ready';

export function dateState(input: { value: string; badInput: boolean }): DateState {
    if (input.badInput) return 'partial';
    if (input.value === '') return 'empty';
    return /^2\d{3}-\d{2}-\d{2}T\d{2}:\d{2}/.test(input.value) ? 'ready' : 'partial';
}

export const readDate = (element: HTMLInputElement) => ({ value: element.value, badInput: element.validity?.badInput ?? false });
