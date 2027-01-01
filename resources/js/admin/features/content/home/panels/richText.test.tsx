import { readFileSync } from 'node:fs';
import { useState } from 'react';
import { act, cleanup, fireEvent, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Editor } from '@tiptap/react';
import { en } from '@/i18n/messages';
import { bn } from '@/i18n/messages.bn';
import { translate } from '@/i18n/I18nProvider';
import { countText } from './count';
import { renderPanel } from './renderPanel';
import { RichTextField } from './RichTextField';
import { fingerprint, survives } from './richText';

afterEach(cleanup);

/** Every HTML literal a seeder or schema gives to a field, its `.`-joined pieces put together. */
function literals(file: string, fields: string): string[] {
    const source = readFileSync(file, 'utf8');
    const text = "'(?:[^'\\\\]|\\\\.)*'";
    return [...source.matchAll(new RegExp(`'(?:${fields})' => (${text}(?:\\s*\\.\\s*${text})*)`, 'g'))]
        .map((match) => [...match[1]!.matchAll(new RegExp(text, 'g'))].map(([piece]) => piece.slice(1, -1).replace(/\\(['\\])/g, '$1')).join(''))
        .filter((html) => html.startsWith('<'));
}
const seeded = [...literals('database/seeders/StaticPageSectionsSeeder.php', 'html|html_bn'), ...literals('database/seeders/StaticPagesSeeder.php', 'content|content_bn'), ...literals('app/Domain/Content/Blocks/Schemas/RichTextSchema.php', 'html')];

function setup(initial: string) {
    const onChange = vi.fn<(html: string) => void>();
    const page = { set: (_: string): void => undefined };
    function Host() {
        const [value, setValue] = useState(initial);
        page.set = setValue;
        return (
            <RichTextField
                label="Text"
                lang="en"
                path="html"
                value={value}
                ctx={{ errors: {}, disabled: false, language: 'en' }}
                onChange={(html) => {
                    onChange(html);
                    setValue(html);
                }}
            />
        );
    }
    renderPanel(<Host />);
    return { onChange, page };
}
const box = () => screen.getByRole('textbox', { name: 'Text' });
const visual = () => (box() as HTMLElement & { editor?: Editor }).editor;

describe('seeded page text', () => {
    it('is all found: four pages in two languages, the placeholder and the default', () => {
        expect(seeded).toHaveLength(8 + 2 + 1);
    });

    it.each(seeded.map((html) => [html.slice(0, 50), html]))('opens, takes the focus and changes only where it is edited: %s', async (_, html) => {
        const { onChange } = setup(html);
        const editor = visual()!;
        await act(async () => {
            box().focus();
            // jsdom has no layout to scroll by.
            editor.commands.focus('end', { scrollIntoView: false });
            await new Promise((resolve) => setTimeout(resolve, 20));
            box().blur();
        });
        expect(onChange).not.toHaveBeenCalled();
        act(() => void editor.commands.insertContentAt(1, 'X'));
        expect(onChange.mock.calls).toEqual([[html.replace(/^<p>/, '<p>X')]]);
    });
});

describe('what the API allows', () => {
    it.each([
        ['headings', '<h2>A</h2><h3>B <em>c</em></h3>'],
        ['nested lists', '<ul><li>One<ol><li>Two</li><li><p>Three</p><p>Four</p></li></ol></li></ul>'],
        ['a quote, and a quote of loose text', '<blockquote><p>A</p><ul><li>B</li></ul></blockquote><blockquote>Loose</blockquote>'],
        ['marks in any order', '<p><em><strong>a</strong></em> <strong>b <a href="/c"><em>c</em></a></strong></p>'],
        ['line breaks', '<p>a<br />b<br /><br />c</p>'],
        ['loose text', 'Loose <strong>text</strong><p>then a paragraph</p>'],
        ['links', '<p><a href="/returns">a</a> <a href="#top">b</a> <a href="mailto:a@b.test">c</a> <a href="https://x.test/y?z=1&amp;q=2" rel="noopener nofollow">d</a> <a href="http://localhost/e">e</a> <a>f</a></p>'],
        ['our images alone, in a sentence, a list and a link', '<img src="/m/3/a.webp" alt="A" width="10" height="20" /><p>x <img src="/m/4/b.webp" alt="" /> y</p><ul><li><img src="/m/5/c.webp" alt="" /></li></ul><p><a href="/d"><img src="/m/6/d.webp" alt="D" /></a></p>'],
        ['an image on the media CDN', '<img src="https://cdn.shop.test/media/a.webp" alt="A" />'],
    ])('keeps %s', (_, html) => {
        expect(survives(html)).toBe(true);
    });

    it('keeps an image and its link through an edit', () => {
        const html = '<img src="https://cdn.shop.test/a.webp" alt="A"><p><a href="/d"><img src="/m/6/d.webp" alt="D" width="10" height="20"></a> x</p>';
        const { onChange } = setup(html);
        act(() => void visual()!.chain().setTextSelection(visual()!.state.doc.content.size - 1).insertContent('y').run());
        expect(fingerprint(onChange.mock.calls[0]![0])).toBe(fingerprint(html.replace(' x<', ' xy<')));
    });
});

describe('text the editor cannot hold', () => {
    it.each([
        ['a list item that starts with a heading', '<ul><li><h3>A</h3><p>b</p></li></ul>'],
        ['a table', '<table><tbody><tr><td>A</td></tr></tbody></table>'],
        ['a class', '<p class="lead">A</p>'],
        ['another heading level', '<h4>A</h4>'],
        ['an image from elsewhere in a figure', '<figure><img src="https://x.test/a.png"><figcaption>A</figcaption></figure>'],
    ])('keeps the HTML field for %s', (_, html) => {
        const { onChange } = setup(html);
        expect(visual()).toBeUndefined();
        expect((box() as HTMLTextAreaElement).value).toBe(html);
        expect(screen.getByText(/the visual editor would lose/)).toBeTruthy();
        expect(onChange).not.toHaveBeenCalled();
    });

    it('does not swap the field while typing, and decides again when the text comes from outside', () => {
        const { onChange, page } = setup('<h4>A</h4>');
        fireEvent.change(box(), { target: { value: '<h3>A</h3>' } });
        expect(onChange).toHaveBeenCalledWith('<h3>A</h3>');
        expect(visual()).toBeUndefined();
        act(() => page.set('<p>Undone</p>'));
        expect(visual()?.getHTML()).toBe('<p>Undone</p>');
        act(() => page.set('<h4>A</h4>'));
        expect(visual()).toBeUndefined();
        expect(onChange).toHaveBeenCalledTimes(1);
    });
});

describe('counts', () => {
    it('has a text for exactly one beside every counted text, in both languages', () => {
        const counted = Object.entries(en).filter(([key, text]) => key.startsWith('builder.') && text.includes('{count}'));
        expect(counted.length).toBeGreaterThan(0);
        for (const [key] of counted) {
            const one = `${key}One` as keyof typeof en;
            expect(en[one], key).toMatch(/^(?!.*\{count\})/);
            expect(bn[one], key).toBeTruthy();
        }
        expect(countText((key, vars) => translate('en', key, vars), 'builder.problems.title', 1)).toBe('1 problem to fix');
        expect(countText((key, vars) => translate('en', key, vars), 'builder.problems.title', 2)).toBe('2 problems to fix');
        expect(countText((key, vars) => translate('bn', key, vars), 'builder.publish.acknowledge', 1)).toBe('সতর্কতাটি পড়েছি, তবু প্রকাশ করতে চাই');
    });
});
