import { readFileSync } from 'node:fs';
import { useState } from 'react';
import { cleanup, fireEvent, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { BLOCK_TYPES } from '../content';
import type { EditorBlock } from '../editor/types';
import { ProblemList } from './ProblemList';
import { SettingsPanel, type PanelTab } from '../SettingsPanel';
import { limitOf, textLimits } from './limits';
import { usePendingDates } from './pendingDates';
import { renderPanel } from './renderPanel';

afterEach(cleanup);

const block = (uuid: string, type: EditorBlock['type'], content: Record<string, unknown>): EditorBlock => ({
    uuid, type, label: null, content, is_enabled: true, show_en: true, show_bn: true, show_mobile: true, show_desktop: true, starts_at: null, ends_at: null,
});

/** The editor in miniature, wired as LayoutBuilder is: all sections, one of them open. */
function setup(initial: EditorBlock[], firstTab: PanelTab = 'content') {
    const page = { blocks: initial, select: (_: number): void => undefined, tab: (_: PanelTab): void => undefined, blocked: false };
    function Host() {
        const [blocks, setBlocks] = useState(initial);
        const [at, select] = useState(0);
        const [tab, setTab] = useState(firstTab);
        const [language, setLanguage] = useState<'en' | 'bn'>('en');
        const dates = usePendingDates(blocks);
        Object.assign(page, { blocks, select, tab: setTab, blocked: dates.problems.length > 0 });
        return (
            <>
                <button onClick={() => select(at === 0 ? 1 : 0)}>other section</button>
                <ProblemList problems={dates.problems} onOpen={() => undefined} onClose={() => undefined} />
                <SettingsPanel
                    block={blocks[at]!} tab={tab} onTab={setTab} language={language} onLanguage={setLanguage} readOnly={false} problems={dates.problems} media={new Map()} focus={null} dates={dates} onDelete={() => undefined} onDuplicate={() => undefined}
                    onChange={(uuid, patch) => setBlocks((now) => now.map((b) => (b.uuid === uuid ? { ...b, ...patch } : b)))}
                />
            </>
        );
    }
    renderPanel(<Host />);
    return page;
}
const input = (name: string) => screen.getByLabelText<HTMLInputElement>(name);
const type = (name: string, value: string) => fireEvent.change(input(name), { target: { value } });
const other = () => fireEvent.click(screen.getByText('other section'));

describe('text limits', () => {
    it.each(BLOCK_TYPES)('are those of the %s schema', (kind) => {
        const file = kind.split('_').map((word) => word[0]!.toUpperCase() + word.slice(1)).join('');
        const source = readFileSync(`app/Domain/Content/Blocks/Schemas/${file}Schema.php`, 'utf8');
        const found = new Set<string>();
        for (const [, key, max] of source.matchAll(/text\('(\w+)', (\d+)/g)) found.add(`${key} ${max}`);
        for (const [, key, max] of source.matchAll(/'(?:\w+\.\*\.)?(\w+)' => \[[^\]]*'string', 'max:(\d+)'/g)) {
            if (!key!.endsWith('_bn') && max !== '2048') found.add(`${key} ${max}`);
        }
        if (source.includes('self::headerRules()')) ['eyebrow 60', 'title 120', 'sub 240'].forEach((pair) => found.add(pair));
        expect(new Set(Object.entries(textLimits(kind)).map(([path, max]) => `${path.split('.').at(-1)} ${max}`))).toEqual(found);
    });

    it('apply in rows, in Bangla, to links and to the name', () => {
        expect(limitOf('hero', 'slides.3.headline_bn')).toBe(120);
        expect(limitOf('hero', 'slides.0.cta_href')).toBe(2048);
        expect(limitOf('video_reel', 'items.0.video_url')).toBe(2048);
        expect(limitOf('faq', 'label')).toBe(120);
        expect(limitOf('hero', 'proof.rating')).toBeUndefined();
    });

    it('stop typing at the limit and say so, in both languages and in the name', () => {
        setup([block('a', 'cta_band', {})]);
        fireEvent.click(screen.getByRole('tab', { name: 'বাংলা' }));
        expect(input('শিরোনাম (বাংলা)').maxLength).toBe(120);
        fireEvent.click(screen.getByRole('tab', { name: 'English' }));
        expect(input('Heading (EN)').maxLength).toBe(120);
        type('Heading (EN)', 'x'.repeat(119));
        expect(screen.queryByText(/This is the limit/)).toBeNull();
        type('Heading (EN)', 'x'.repeat(120));
        const note = screen.getByText('This is the limit: 120 characters.');
        expect(input('Heading (EN)').getAttribute('aria-describedby')).toContain(note.id);
        cleanup();
        setup([block('a', 'cta_band', {})], 'visibility');
        type('Name in this list', 'x'.repeat(120));
        expect(input('Name in this list').maxLength).toBe(120);
        expect(screen.getByText('This is the limit: 120 characters.')).toBeTruthy();
    });

    it('leave a text that is already longer whole, and count it down', () => {
        const page = setup([block('a', 'cta_band', { title: 'x'.repeat(125) })]);
        expect(input('Heading (EN)').value).toHaveLength(125);
        expect(screen.getByText(/^5 characters too long/)).toBeTruthy();
        type('Heading (EN)', 'x'.repeat(121));
        expect(screen.getByText(/^1 character too long/)).toBeTruthy();
        expect(page.blocks[0]!.content.title).toHaveLength(121);
    });

    it('are shown for rich text too', () => {
        setup([block('a', 'rich_text', { html: `<p>${'x'.repeat(50_000)}</p>` })]);
        expect(screen.getByText(/^7 characters too long/)).toBeTruthy();
    });
});

describe('product rail', () => {
    it('lowers the minimum together with the number of products', () => {
        const page = setup([block('a', 'product_rail', { rule: 'new', limit: 8, min_items: 6 })]);
        type('How many', '4');
        expect(page.blocks[0]!.content).toMatchObject({ limit: 4, min_items: 4 });
        type('How many', '10');
        expect(page.blocks[0]!.content).toMatchObject({ limit: 10, min_items: 4 });
    });

    it('shows a stored minimum above the limit as it is', () => {
        setup([block('a', 'product_rail', { rule: 'new', limit: 4, min_items: 6 })], 'style');
        expect(screen.getByDisplayValue('6 in-stock products')).toBeTruthy();
    });
});

describe('dates that cannot be saved', () => {
    const sections = () => [block('a', 'testimonials', { title: 'Parents' }), block('b', 'faq', { title: 'FAQ' })];

    it('keep an end before the start through another section and tab, and stop a publish', () => {
        const page = setup(sections(), 'visibility');
        type('Visible from (Dhaka time)', '2027-01-05T10:00');
        expect(page.blocked).toBe(false);
        type('Visible until (Dhaka time)', '2027-01-04T10:00');
        other();
        expect(input('Visible until (Dhaka time)').value).toBe('');
        expect(page.blocked).toBe(true);
        expect(screen.getByRole('button', { name: /Parents.*The end date is before the start date/ })).toBeTruthy();
        other();
        expect(input('Visible until (Dhaka time)').value).toBe('2027-01-04T10:00');
        expect(page.blocks[0]!.ends_at).toBeNull();
        type('Visible until (Dhaka time)', '2027-01-06T10:00');
        expect(page.blocked).toBe(false);
        expect(page.blocks[0]!.ends_at).toBe('2027-01-06T10:00:00+06:00');
    });

    it('notice the first part of a date typed into an empty field, for which the browser sends no input event', () => {
        const page = setup(sections(), 'visibility');
        const ends = input('Visible until (Dhaka time)');
        Object.defineProperty(ends, 'validity', { value: { badInput: true } });
        fireEvent.keyUp(ends, { key: '5' });
        expect(page.blocked).toBe(true);
        expect(screen.getByText('Enter the full date and time.')).toBeTruthy();
    });

    it('remember a half-filled date, which the browser reports as empty, until it is reset', () => {
        const page = setup(sections(), 'visibility');
        const starts = input('Visible from (Dhaka time)');
        Object.defineProperty(starts, 'validity', { value: { badInput: true } });
        // The browser sends '' for it; jsdom needs a change of the value to send an event at all.
        fireEvent.change(starts, { target: { value: '0202-01-05T10:00' } });
        other();
        expect(page.blocked).toBe(true);
        expect(screen.getByText('The start date is not complete, so it is not saved.')).toBeTruthy();
        other();
        expect(screen.getByText('Enter the full date and time.')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Go back to the saved dates' }));
        expect(page.blocked).toBe(false);
        expect(input('Visible from (Dhaka time)').value).toBe('');
        expect(page.blocks[0]!.starts_at).toBeNull();
    });
});
