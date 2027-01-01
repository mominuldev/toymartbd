import { describe, expect, it } from 'vitest';
import { originOf, parseFromCanvas, readMessage } from './protocol';

const source = 'tm-home-builder';
const parse = (message: Record<string, unknown>) => parseFromCanvas({ source, ...message });

describe('canvas protocol', () => {
    it('reads every message of v2, and `ready` of an older storefront', () => {
        expect(parse({ type: 'ready' })).toEqual({ type: 'ready', v: 1 });
        expect(parse({ type: 'ready', v: 2 })).toEqual({ type: 'ready', v: 2 });
        expect(parse({ type: 'select', id: 'u-1' })).toEqual({ type: 'select', id: 'u-1' });
        expect(parse({ type: 'select', id: 'u-1', path: 'slides.0.headline' })).toEqual({ type: 'select', id: 'u-1', path: 'slides.0.headline' });
        expect(parse({ type: 'change', id: 'u', path: 'title', before: 'a', value: '', extra: 1 })).toEqual({ type: 'change', id: 'u', path: 'title', before: 'a', value: '' });
        for (const action of ['up', 'down', 'duplicate', 'remove', 'toggle']) expect(parse({ type: 'action', id: 'u', action })).toEqual({ type: 'action', id: 'u', action });
        expect(parse({ type: 'move', id: 'u', to: 3 })).toEqual({ type: 'move', id: 'u', to: 3 });
        expect(parse({ type: 'insert', to: 0 })).toEqual({ type: 'insert', to: 0 });
        expect(parse({ type: 'key', key: 'undo' })).toEqual({ type: 'key', key: 'undo' });
        expect(parse({ type: 'rendered', rev: 4 })).toEqual({ type: 'rendered', rev: 4 });
    });

    it('refuses anything else', () => {
        expect(parseFromCanvas(null)).toBeNull();
        expect(parseFromCanvas({ type: 'ready', v: 2 })).toBeNull();
        const bad = [
            { type: 'select', id: '<img>' },
            { type: 'change', id: 'u', path: '__proto__.x', before: '', value: '' },
            { type: 'change', id: 'u', path: 'title', before: 'a', value: 'x'.repeat(2001) },
            { type: 'change', id: 'u', path: 'title', value: 'x' },
            { type: 'action', id: 'u', action: 'publish' },
            { type: 'move', id: 'u', to: -1 },
            { type: 'move', id: 'u', to: 1.5 },
            { type: 'insert', to: '1' },
            { type: 'key', key: 'x' },
            { type: 'rendered' },
            { type: 'publish' },
        ];
        for (const message of bad) expect(parse(message)).toBeNull();
        // A strange path does not stop the selection.
        expect(parse({ type: 'select', id: 'u', path: '../x' })).toEqual({ type: 'select', id: 'u' });
    });

    it('accepts only the frame itself at the storefront’s address', () => {
        const event = (origin: string, from: Window | null) => new MessageEvent('message', { data: { source, type: 'ready' }, origin, source: from });
        expect(readMessage(event('https://shop.test', window), window, 'https://shop.test')).toEqual({ type: 'ready', v: 1 });
        expect(readMessage(event('https://evil.test', window), window, 'https://shop.test')).toBeNull();
        expect(readMessage(event('https://shop.test', null), window, 'https://shop.test')).toBeNull();
        expect(readMessage(event('https://shop.test', null), null, 'https://shop.test')).toBeNull();
        expect(originOf('https://shop.test/a?b')).toBe('https://shop.test');
        expect(originOf('nope')).toBeNull();
    });
});
