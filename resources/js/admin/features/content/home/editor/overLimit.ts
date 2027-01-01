import { limitOf } from '../panels/limits';
import type { EditorBlock } from './types';

export type TooLong = { path: string; max: number; over: number };

/** Texts longer than the API takes. The forms stop typing at the limit; the canvas cannot, and older texts may be longer. */
export function tooLong(block: EditorBlock): TooLong[] {
    const found: TooLong[] = [];
    const look = (value: unknown, path: string) => {
        if (typeof value === 'string') {
            const max = limitOf(block.type, path);
            if (max === undefined || value.length <= max) return;
            // As the API counts: an emoji is one character, `length` says two.
            const over = [...value].length - max;
            if (over > 0) found.push({ path, max, over });
        } else if (typeof value === 'object' && value !== null) {
            for (const [key, inner] of Object.entries(value)) look(inner, path ? `${path}.${key}` : key);
        }
    };
    look(block.content, '');
    look(block.label, 'label');
    return found;
}

/**
 * What can be saved now. The API refuses a whole draft for one text that is too long, so a section
 * with such a text stays as it was last saved (a new one waits) and the others go through.
 */
export function holdBack(blocks: EditorBlock[], saved: readonly EditorBlock[]): EditorBlock[] {
    if (!blocks.some((block) => tooLong(block).length > 0)) return blocks;
    return blocks.flatMap((block) => (tooLong(block).length > 0 ? (saved.find((other) => other.uuid === block.uuid) ?? []) : block));
}
