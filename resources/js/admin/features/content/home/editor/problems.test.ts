import { describe, expect, it } from 'vitest';
import { newBlock } from './document';
import { canvasPath, errorMap, fromApiErrors, fromCheck, pathsTouch } from './problems';

const blocks = [
    { ...newBlock('hero', {}), uuid: 'a', label: 'Top' },
    { ...newBlock('faq', {}), uuid: 'b' },
];

describe('problems', () => {
    it('ties a 422 to the sections that were sent', () => {
        expect(
            fromApiErrors(
                [
                    { field: 'blocks.0.content.slides.0.headline', message: '1' },
                    { field: 'blocks.1.ends_at', message: '2' },
                    { field: 'blocks.1.content', message: '3' },
                    { field: 'blocks.9.content.title', message: '4' },
                    { field: 'blocks', message: '5' },
                ],
                blocks,
            ).map(({ uuid, path, message }) => [uuid, path, message]),
        ).toEqual([
            ['a', 'slides.0.headline', '1'],
            ['b', 'ends_at', '2'],
            ['b', null, '3'],
            [null, null, '4'],
            [null, null, '5'],
        ]);
    });

    it('names fields for the canvas, which shows no settings', () => {
        expect(canvasPath('slides.0.headline_bn')).toBe('slides.0.headline');
        expect(canvasPath('ends_at')).toBeUndefined();
        expect(canvasPath(null)).toBeUndefined();
    });

    it('keys them as the forms look them up, the first message first', () => {
        const problems = fromCheck([{ uuid: 'a', type: 'hero', label: null, path: 'title', message: 'one' }, { uuid: 'a', type: 'hero', label: null, path: 'title', message: 'two' }, { uuid: 'a', type: 'hero', label: null, path: 'starts_at', message: 'three' }, { uuid: 'b', type: 'faq', label: null, path: 'title', message: 'four' }], 'error');
        expect(errorMap(problems, 'a')).toEqual({ 'content.title': 'one', starts_at: 'three' });
        expect(pathsTouch('slides.0', 'slides.0.headline')).toBe(true);
        expect(pathsTouch('slides.1', 'slides.10')).toBe(false);
    });
});
