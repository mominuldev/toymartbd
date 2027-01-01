import { describe, expect, it } from 'vitest';
import { applyInlineEdit, focusPath, type InlineResult, type InlineSession } from './inlineEdit';

const content = {
    title: 'Best sellers',
    title_bn: 'সেরা',
    html: '<p>x</p>',
    cta_href: '/toys',
    limit: 8,
    slides: [
        { headline: 'One', headline_bn: 'এক' },
        { headline: 'Two', headline_bn: null },
        { headline: 'Three  wide' },
    ],
};
const change = (path: string, before: string, value: string) => ({ id: 'u', path, before, value });

describe('inline edits on the canvas', () => {
    it('writes the field of the language shown', () => {
        expect(applyInlineEdit(content, change('title', 'Best sellers', 'Top'), 'en', null)?.content).toMatchObject({ title: 'Top', title_bn: 'সেরা' });
        expect(applyInlineEdit(content, change('title', 'সেরা', 'শীর্ষ'), 'bn', null)?.content).toMatchObject({ title: 'Best sellers', title_bn: 'শীর্ষ' });
    });

    it('turns an English fallback into Bangla copy, and back into a fallback when reverted', () => {
        const first = applyInlineEdit(content, change('slides.1.headline', 'Two', 'দুই'), 'bn', null)!;
        expect(first.content.slides).toMatchObject([{}, { headline: 'Two', headline_bn: 'দুই' }, {}]);
        const reverted = applyInlineEdit(first.content, change('slides.1.headline', 'Two', 'Two'), 'bn', first.session)!;
        expect(reverted.content.slides).toMatchObject([{}, { headline: 'Two', headline_bn: null }, {}]);
        // The Bangla key may be missing altogether.
        expect(applyInlineEdit(content, change('slides.2.headline', 'Three wide', 'তিন'), 'bn', null)?.content.slides).toMatchObject([{}, {}, { headline_bn: 'তিন' }]);
    });

    it('writes nothing for a click in and out, whatever the browser did to the spaces', () => {
        // The page shows English where Bangla is missing; `slides.2` has no Bangla key at all.
        for (const [path, before, value] of [['slides.1.headline', 'Two', 'Two'], ['slides.2.headline', 'Three wide', 'Three\u00a0wide\n']] as const) {
            expect(applyInlineEdit(content, change(path, before, value), 'bn', null)?.content).toBe(content);
        }
        expect(applyInlineEdit(content, change('slides.2.headline', 'Three wide', 'Three wide '), 'en', null)?.content).toBe(content);
        // Typed and taken back: the stored spaces return, and a Bangla text made here goes again.
        const english = applyInlineEdit(content, change('slides.2.headline', 'Three wide', 'Thre'), 'en', null)!;
        expect(applyInlineEdit(english.content, change('slides.2.headline', 'Three wide', 'Three wide'), 'en', english.session)?.content).toEqual(content);
        const bangla = applyInlineEdit(content, change('slides.1.headline', 'Two', 'Twoo'), 'bn', null)!;
        expect(applyInlineEdit(bangla.content, change('slides.1.headline', 'Two', 'Two\n'), 'bn', bangla.session)?.content).toEqual(content);
    });

    it('keeps line breaks, also when one is the only change', () => {
        const value = { body: 'Open daily\nDhaka' };
        expect(applyInlineEdit(value, change('body', 'Open daily\nDhaka', 'Open\ndaily\n\nDhaka'), 'en', null)?.content).toEqual({ body: 'Open\ndaily\n\nDhaka' });
        expect(applyInlineEdit(value, change('body', 'Open daily\nDhaka', 'Open daily Dhaka'), 'en', null)?.content).toEqual({ body: 'Open daily Dhaka' });
    });

    it('follows one typing session although `before` stays the text of its start', () => {
        let session: InlineSession | null = null;
        let now: Record<string, unknown> = content;
        for (const value of ['On', 'O', '', 'Uno']) {
            const result: InlineResult = applyInlineEdit(now, change('slides.0.headline', 'One', value), 'en', session)!;
            ({ content: now, session } = result);
        }
        expect(now.slides).toMatchObject([{ headline: 'Uno' }, { headline: 'Two' }, {}]);
        // Undo in the admin put the start back: the same message shape starts again.
        expect(applyInlineEdit(content, change('slides.0.headline', 'One', 'Ein'), 'en', session)?.content.slides).toMatchObject([{ headline: 'Ein' }, {}, {}]);
        // Changed in the panel meanwhile: neither the start nor the last text, so nothing is written.
        const elsewhere = { ...content, slides: [{ headline: 'Panel' }] };
        expect(applyInlineEdit(elsewhere, change('slides.0.headline', 'One', 'x'), 'en', session)).toBeNull();
    });

    it('finds the row when the storefront left one out, only when there is exactly one', () => {
        // The page shows slide 2 as its first slide.
        expect(applyInlineEdit(content, change('slides.0.headline', 'Two', 'Zwei'), 'en', null)?.content.slides).toMatchObject([{ headline: 'One' }, { headline: 'Zwei' }, {}]);
        const twins = { slides: [{ headline: 'A' }, { headline: 'B' }, { headline: 'B' }] };
        expect(applyInlineEdit(twins, change('slides.0.headline', 'B', 'C'), 'en', null)).toBeNull();
        // The text at the path itself wins over a twin.
        expect(applyInlineEdit(twins, change('slides.1.headline', 'B', 'C'), 'en', null)?.content.slides).toMatchObject([{ headline: 'A' }, { headline: 'C' }, { headline: 'B' }]);
    });

    it('never writes what is not plain copy of this section', () => {
        for (const [path, before] of [['html', '<p>x</p>'], ['cta_href', '/toys'], ['limit', '8'], ['nope', 'x'], ['slides.9.headline', 'x'], ['title_bn', 'সেরা'], ['constructor.name', 'Object'], ['title', 'Stale']] as const) {
            expect(applyInlineEdit(content, change(path, before, 'y'), 'en', null)).toBeNull();
        }
    });

    it('opens the field of the language shown', () => {
        expect(focusPath(content, 'slides.0.headline', 'en')).toBe('slides.0.headline');
        expect(focusPath(content, 'slides.0.headline', 'bn')).toBe('slides.0.headline_bn');
        expect(focusPath(content, 'slides.2.headline', 'bn')).toBe('slides.2.headline');
        expect(focusPath(content, 'slides.0.image', 'bn')).toBe('slides.0.image');
    });
});
