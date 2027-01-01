import { useState } from 'react';
import { act, cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Editor } from '@tiptap/react';
import { renderPanel } from './renderPanel';
import { BLOCK_TYPES } from '../content';
import type { EditorBlock, EditorBlockPatch, EditorProblem, FieldFocus } from '../editor/types';
import { SettingsPanel, type PanelTab } from '../SettingsPanel';
import { pathCandidates, tabOf } from './focusPath';
import { matchKeys } from './rowKeys';
import { languageOf } from './words';

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const block = (type: EditorBlock['type'], content: Record<string, unknown>, patch: Partial<EditorBlock> = {}): EditorBlock => ({
    uuid: 'u1', type, label: null, content, is_enabled: true, show_en: true, show_bn: true, show_mobile: true, show_desktop: true, starts_at: null, ends_at: null, ...patch,
});
const faq = (count: number) => block('faq', { title: 'FAQ', items: Array.from({ length: count }, (_, i) => ({ question: `Q${i + 1}`, question_bn: `প্রশ্ন ${i + 1}`, answer: `A${i + 1}` })) });

/** The editor in miniature: it holds the section, and `set` is undo, redo or an edit on the canvas. */
function setup(initial: EditorBlock, { tab: first = 'content', problems = [], readOnly = false }: { tab?: PanelTab; problems?: EditorProblem[]; readOnly?: boolean } = {}) {
    const onChange = vi.fn<(uuid: string, patch: EditorBlockPatch, group?: string) => void>();
    const editor: { block: EditorBlock; set: (next: EditorBlock) => void; focus: (next: FieldFocus) => void } = { block: initial, set: () => undefined, focus: () => undefined };
    function Host() {
        const [held, setHeld] = useState(initial);
        const [tab, setTab] = useState(first);
        const [language, setLanguage] = useState<'en' | 'bn'>('en');
        const [focus, setFocus] = useState<FieldFocus | null>(null);
        editor.block = held;
        editor.set = setHeld;
        editor.focus = setFocus;
        return (
            <SettingsPanel
                block={held} tab={tab} onTab={setTab} language={language} onLanguage={setLanguage} readOnly={readOnly} problems={problems} media={new Map()} focus={focus} onDelete={vi.fn()} onDuplicate={vi.fn()}
                onChange={(uuid, patch, group) => {
                    onChange(uuid, patch, group);
                    setHeld((now) => ({ ...now, ...patch }));
                }}
            />
        );
    }
    renderPanel(<Host />);
    return { editor, onChange };
}
const type = (element: HTMLElement, value: string) => fireEvent.change(element, { target: { value } });
const speak = (name: RegExp) => fireEvent.click(screen.getByRole('tab', { name }));
const input = (name: string) => screen.getByLabelText<HTMLInputElement>(name);

describe('controlled forms', () => {
    it('hands back every keystroke under one undo group and shows what the document says', () => {
        const { editor, onChange } = setup(block('testimonials', { title: 'Parents' }));
        type(input('Heading (EN)'), 'Parents s');
        type(input('Heading (EN)'), 'Parents say');
        expect(onChange.mock.calls).toEqual([
            ['u1', { content: { title: 'Parents s' } }, 'u1:title'],
            ['u1', { content: { title: 'Parents say' } }, 'u1:title'],
        ]);
        act(() => editor.set({ ...editor.block, content: { title: 'From the canvas', title_bn: 'ক্যানভাস' } }));
        expect(input('Heading (EN)').value).toBe('From the canvas');
        speak(/^বাংলা/);
        expect(input('শিরোনাম (বাংলা)').value).toBe('ক্যানভাস');
    });

    it('shows the texts of one language at a time, rows included, and everything else in both', () => {
        const { editor } = setup(
            block('hero', { slides: [{ headline: 'Toys', headline_bn: 'খেলনা', cta_href: '/toys' }] }),
            { problems: [{ uuid: 'u1', path: 'slides.0.headline_bn', message: 'Too long.', severity: 'error' }] },
        );
        expect(screen.getByDisplayValue('Toys')).toBeTruthy();
        expect(screen.queryByDisplayValue('খেলনা')).toBeNull();
        expect(screen.getByDisplayValue('/toys')).toBeTruthy();
        // The language that is out of sight says it has a problem.
        expect(screen.getByRole('tab', { name: /^বাংলা\s*Has a problem to fix$/ })).toBeTruthy();
        expect(screen.getByRole('tab', { name: 'English' }).getAttribute('aria-selected')).toBe('true');

        speak(/^বাংলা/);
        expect(screen.queryByDisplayValue('Toys')).toBeNull();
        expect(screen.getByDisplayValue('/toys')).toBeTruthy();
        expect(screen.getByText('Too long.')).toBeTruthy();
        type(screen.getByDisplayValue('খেলনা'), 'নতুন খেলনা');
        expect(editor.block.content.slides).toEqual([{ headline: 'Toys', headline_bn: 'নতুন খেলনা', cta_href: '/toys' }]);
    });

    it('knows the language of a path', () => {
        for (const path of ['title', 'html', 'slides.0.headline', 'items.1.question', 'hours.0.value', 'proof.label', 'content.bubbles.2.text']) expect(languageOf(path), path).toBe('en');
        expect(languageOf('items.1.question_bn')).toBe('bn');
        for (const path of ['media_id', 'slides.0.cta_href', 'stats.0.value', 'items', 'items.2', 'proof.rating', 'icon']) expect(languageOf(path), path).toBeNull();
    });

    it('does not group a choice with the typing before it', () => {
        const { onChange } = setup(block('usp_band', { items: [{ icon: 'cod', title: 'A' }, { icon: 'gift', title: 'B' }] }));
        type(screen.getAllByLabelText('Title (EN)')[0]!, 'AB');
        fireEvent.click(screen.getByRole('button', { name: 'Icon: Cash on delivery' }));
        fireEvent.click(screen.getByRole('radio', { name: 'Easy return' }));
        expect(onChange.mock.calls.map((call) => call[2])).toEqual(['u1:items.0.title', undefined]);
    });

    it('opens a grid of named icon previews from the field, and closes it on a choice', () => {
        const { editor } = setup(block('faq', { icon: null, items: [{ question: 'Q', answer: 'A' }] }));
        const radio = (name: string) => screen.getByRole('radio', { name }) as HTMLInputElement;
        expect(screen.queryByRole('radio')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Topic icon: No icon' }));
        expect(screen.getAllByRole('radio')).toHaveLength(15);
        expect(document.activeElement).toBe(radio('No icon'));
        fireEvent.click(radio('Delivery van'), { detail: 1 });
        expect(editor.block.content.icon).toBe('truck');
        expect(screen.queryByRole('radio')).toBeNull();
        const field = screen.getByRole('button', { name: 'Topic icon: Delivery van' });
        expect(document.activeElement).toBe(field);

        // An arrow key moves the choice and leaves the grid open; Escape closes it.
        fireEvent.click(field);
        expect(radio('Delivery van').checked).toBe(true);
        fireEvent.click(radio('No icon'));
        expect(editor.block.content.icon).toBeNull();
        fireEvent.keyDown(radio('No icon'), { key: 'Escape' });
        expect(screen.queryByRole('radio')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Topic icon: No icon' }));
        act(() => input('Heading (EN)').focus());
        expect(screen.queryByRole('radio')).toBeNull();
    });

    it('lets a decimal be typed and still follows undo', () => {
        const { editor } = setup(block('hero', { slides: [], proof: { rating: null } }));
        type(input('Star rating (0–5)'), '4.');
        expect(input('Star rating (0–5)').value).toBe('4.');
        expect(editor.block.content.proof).toEqual({ rating: 4 });
        type(input('Star rating (0–5)'), '4.9');
        expect(editor.block.content.proof).toEqual({ rating: 4.9 });
        act(() => editor.set(block('hero', { slides: [], proof: { rating: 3 } })));
        expect(input('Star rating (0–5)').value).toBe('3');
    });

    it('controls the name and the switches of the Visibility tab', () => {
        const { editor } = setup(block('testimonials', {}), { tab: 'visibility' });
        type(input('Name in this list'), 'Reviews');
        expect(editor.block.label).toBe('Reviews');
        fireEvent.click(screen.getByRole('switch', { name: /Show on mobile/ }));
        expect(editor.block.show_mobile).toBe(false);
        act(() => editor.set({ ...editor.block, label: null, show_mobile: true }));
        expect(input('Name in this list').value).toBe('');
        expect(screen.getByRole('switch', { name: /Show on mobile/ }).getAttribute('aria-checked')).toBe('true');
    });

    it('keeps a half-typed or reversed date out of the document', () => {
        const { editor, onChange } = setup(block('testimonials', {}), { tab: 'visibility' });
        const starts = () => input('Visible from (Dhaka time)');
        type(starts(), '0202-01-05T10:00');
        expect(onChange).not.toHaveBeenCalled();
        expect(starts().value).toBe('0202-01-05T10:00');
        expect(screen.getByText('Enter the full date and time.')).toBeTruthy();

        type(starts(), '2027-01-05T10:00');
        expect(editor.block.starts_at).toBe('2027-01-05T10:00:00+06:00');
        type(input('Visible until (Dhaka time)'), '2027-01-04T10:00');
        expect(editor.block.ends_at).toBeNull();
        expect(screen.getByText('The end must be after the start.')).toBeTruthy();
        // Moving the start back makes the waiting end valid, and both are kept.
        type(starts(), '2027-01-03T10:00');
        expect([editor.block.starts_at, editor.block.ends_at]).toEqual(['2027-01-03T10:00:00+06:00', '2027-01-04T10:00:00+06:00']);
        act(() => editor.set({ ...editor.block, starts_at: null, ends_at: null }));
        expect(starts().value).toBe('');
    });

    it('renders every section type on every tab from empty content, and opening or focusing changes nothing', () => {
        vi.stubGlobal('fetch', vi.fn(async () => new Response('{"data":[]}', { status: 200 })));
        for (const kind of BLOCK_TYPES) {
            for (const tab of ['content', 'style', 'visibility'] as const) {
                const { onChange } = setup(block(kind, {}), { tab });
                expect(screen.getByRole('tabpanel').childElementCount, `${kind} ${tab}`).toBeGreaterThan(0);
                screen.getByRole('tabpanel').querySelectorAll<HTMLElement>('input, textarea, select, [contenteditable="true"]').forEach((control) => act(() => control.focus()));
                expect(onChange, `${kind} ${tab}`).not.toHaveBeenCalled();
                cleanup();
            }
        }
    });
});

describe('rows', () => {
    it('keys follow rows through edits, moves, removals and undo', () => {
        const [a, b, c] = [{ n: 'a' }, { n: 'b' }, { n: 'c' }];
        const keys = ['ka', 'kb', 'kc'];
        expect(matchKeys([a, b, c], keys, [c, a, b])).toEqual(['kc', 'ka', 'kb']);
        expect(matchKeys([a, b, c], keys, [a, { n: 'b2' }, c])).toEqual(keys);
        expect(matchKeys([a, b, c], keys, [a, c])).toEqual(['ka', 'kc']);
        const [first, added, last] = matchKeys([a, b], ['ka', 'kb'], [a, { n: 'new' }, b]);
        expect([first, last]).toEqual(['ka', 'kb']);
        expect(added).not.toBe('kb');
    });

    it('moves the same input elements with their row and keeps the focus on the control', () => {
        const { editor } = setup(faq(2));
        const second = screen.getAllByLabelText<HTMLInputElement>('Question (EN)')[1]!;
        fireEvent.click(screen.getByRole('button', { name: 'Move Item 2 up' }));
        expect((editor.block.content.items as { question: string }[]).map((i) => i.question)).toEqual(['Q2', 'Q1']);
        expect(screen.getAllByLabelText('Question (EN)')[0]).toBe(second);
        // "Up" is off for the first row, so the focus goes to the row itself.
        expect(document.activeElement).toBe(screen.getByRole('button', { name: /^Item 1/, expanded: true }));
    });

    it('opens a long list collapsed, and marks a collapsed row that has an error', () => {
        setup(faq(5), { problems: [{ uuid: 'u1', path: 'items.3.answer', message: 'Write an answer.', severity: 'error' }] });
        expect(screen.queryByLabelText('Question (EN)')).toBeNull();
        const row = screen.getByRole('group', { name: 'Item 4' });
        expect(within(row).getByRole('img', { name: 'Has a problem to fix' })).toBeTruthy();
        fireEvent.click(within(row).getByRole('button', { name: /^Item 4/ }));
        expect(within(row).getByText('Write an answer.')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Add question' }));
        expect(within(screen.getByRole('group', { name: 'Item 6' })).getByLabelText('Question (EN)')).toBeTruthy();
    });
});

describe('focus by path', () => {
    it('opens the row and focuses the field, in either language', () => {
        const { editor } = setup(faq(5));
        act(() => editor.focus({ path: 'items.3.question_bn', at: 1 }));
        expect((document.activeElement as HTMLInputElement).value).toBe('প্রশ্ন 4');
        act(() => editor.focus({ path: 'content.items.4.question', at: 2 }));
        expect((document.activeElement as HTMLInputElement).value).toBe('Q5');
    });

    it('goes to the tab that holds the field', () => {
        const { editor } = setup(block('product_rail', { title: 'Best', slider: { autoplay: true } }));
        act(() => editor.focus({ path: 'slider.delay', at: 1 }));
        expect(screen.getByRole('tab', { name: 'Style' }).getAttribute('aria-selected')).toBe('true');
        expect(document.activeElement).toBe(screen.getByLabelText('Time on each slide'));
        act(() => editor.focus({ path: 'ends_at', at: 2 }));
        expect(document.activeElement).toBe(screen.getByLabelText('Visible until (Dhaka time)'));
        for (const [at, path] of ['show_en', 'show_mobile'].entries()) {
            act(() => editor.focus({ path: 'title', at: 10 + at }));
            act(() => editor.focus({ path, at: 20 + at }));
            expect(screen.getByRole('tab', { name: 'Visibility' }).getAttribute('aria-selected')).toBe('true');
            expect(document.activeElement?.getAttribute('role')).toBe('switch');
            expect(document.activeElement?.closest('[data-field]')?.getAttribute('data-field')).toBe(path);
        }
    });

    it('finds the image field from the name the storefront uses', () => {
        expect(pathCandidates('slides.1.image')).toContain('slides.1.media_id');
        expect(pathCandidates('images.2')).toContain('media_ids.2');
        expect(tabOf('contact_info', 'show_hotline')).toBe('style');
        expect(tabOf('chat_band', 'show_hotline')).toBe('content');
        const { editor } = setup(block('image', {}));
        act(() => editor.focus({ path: 'image', at: 1 }));
        expect(document.activeElement?.closest('[data-field]')?.getAttribute('data-field')).toBe('media_id');
    });

    it('answers a request once, and leaves the focus in the canvas while it is there', () => {
        const { editor } = setup(faq(1));
        act(() => editor.focus({ path: 'title', at: 1 }));
        expect(document.activeElement).toBe(input('Heading (EN)'));
        speak(/^বাংলা/);
        input('শিরোনাম (বাংলা)').focus();
        act(() => editor.set({ ...editor.block, content: { ...editor.block.content, title: 'New' } }));
        expect(document.activeElement).toBe(input('শিরোনাম (বাংলা)'));

        const frame = document.body.appendChild(document.createElement('iframe'));
        frame.focus();
        act(() => editor.focus({ path: 'title', at: 2 }));
        expect(document.activeElement).toBe(frame);
        expect(input('Heading (EN)').closest('[data-field]')?.hasAttribute('data-flash')).toBe(true);
        frame.remove();
    });
});

describe('rich text', () => {
    const box = () => screen.getByRole('textbox', { name: 'Text (EN)' });
    const tiptap = () => (box() as HTMLElement & { editor: Editor }).editor;

    it('hands back edits without looping or moving the caret, and loads an undo silently', async () => {
        const { editor, onChange } = setup(block('rich_text', { html: '<p>Hello</p>', html_bn: null }));
        await waitFor(() => expect(box().textContent).toBe('Hello'));
        expect(onChange).not.toHaveBeenCalled();

        act(() => void tiptap().chain().setTextSelection(3).insertContent('y').run());
        expect(onChange).toHaveBeenCalledTimes(1);
        expect(onChange.mock.calls[0]).toEqual(['u1', { content: { html: '<p>Heyllo</p>', html_bn: null } }, 'u1:html']);
        expect(tiptap().state.selection.from).toBe(4);

        act(() => editor.set(block('rich_text', { html: '<p>Hello</p>', html_bn: null })));
        expect(box().textContent).toBe('Hello');
        expect(onChange).toHaveBeenCalledTimes(1);
    });

    it('keeps links to pages of the shop', async () => {
        const { onChange } = setup(block('rich_text', { html: '<p><a href="/delivery">Delivery</a></p>' }));
        await waitFor(() => expect(box().querySelector('a')?.getAttribute('href')).toBe('/delivery'));
        act(() => void tiptap().chain().insertContentAt(1, 'See ').run());
        expect(onChange.mock.calls[0]![1].content?.html).toContain('href="/delivery"');
    });
});
