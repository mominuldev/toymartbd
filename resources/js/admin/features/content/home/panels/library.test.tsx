import { cleanup, fireEvent, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { renderPanel } from './renderPanel';
import { BLOCK_TYPES } from '../content';
import type { EditorBlock, EditorProblem, SectionListProps } from '../editor/types';
import { SectionList } from '../SectionList';
import { LIBRARY_GROUPS, matchesSearch } from './library';

afterEach(cleanup);

const block = (uuid: string, title: string, patch: Partial<EditorBlock> = {}): EditorBlock => ({
    uuid, type: 'faq', label: null, content: { title, items: [] }, is_enabled: true, show_en: true, show_bn: true, show_mobile: true, show_desktop: true, starts_at: null, ends_at: null, ...patch,
});

function setup(patch: Partial<SectionListProps> = {}) {
    const props: SectionListProps = {
        blocks: [block('a', 'First'), block('b', 'Second'), block('c', 'Third')],
        selectedId: 'a', readOnly: false, problems: [],
        onSelect: vi.fn(), onReorder: vi.fn(), onToggle: vi.fn(), onDuplicate: vi.fn(), onRemove: vi.fn(), onAdd: vi.fn(), onLibraryDrag: vi.fn(), onLibraryDrop: vi.fn(),
        ...patch,
    };
    renderPanel(<SectionList {...props} />);
    return props;
}
const openLibrary = () => fireEvent.click(screen.getByRole('tab', { name: 'Add section' }));

describe('section library', () => {
    it('has every section type in exactly one group', () => {
        expect(LIBRARY_GROUPS.flatMap((g): string[] => [...g.types]).sort()).toEqual([...BLOCK_TYPES].sort());
    });

    it('searches names and descriptions, in English and in Bangla', () => {
        expect(matchesSearch('product_rail', 'best sell', 'en')).toBe(true);
        expect(matchesSearch('product_rail', 'whatsapp', 'en')).toBe(false);
        expect(matchesSearch('product_rail', 'পণ্য', 'bn')).toBe(true);
        expect(matchesSearch('product_rail', 'product', 'bn')).toBe(true);
    });

    it('filters as you type and says when nothing matches', () => {
        setup();
        openLibrary();
        const search = screen.getByRole('searchbox', { name: 'Search sections' });
        fireEvent.change(search, { target: { value: 'countdown' } });
        expect(screen.getAllByRole('button', { name: /^Add / }).map((b) => b.getAttribute('aria-label'))).toEqual(['Add Flash sale']);
        fireEvent.change(search, { target: { value: 'zzz' } });
        expect(screen.getByText('No section matches this search.')).toBeTruthy();
    });

    it('adds on click, then shows the outline with the focus on its tab', () => {
        const { onAdd } = setup();
        openLibrary();
        fireEvent.click(screen.getByRole('button', { name: 'Add Image' }));
        expect(onAdd).toHaveBeenCalledWith('image');
        expect(document.activeElement).toBe(screen.getByRole('tab', { name: 'Outline' }));
        expect(screen.getByRole('list', { name: 'Sections · 3' })).toBeTruthy();
    });

    it('drags with the pointer and does not also add on the click that ends the drag', () => {
        const { onAdd, onLibraryDrag, onLibraryDrop } = setup();
        openLibrary();
        const item = screen.getByRole('button', { name: 'Add Image' });
        fireEvent.pointerDown(item, { button: 0, clientX: 10, clientY: 10 });
        fireEvent.pointerMove(item, { clientX: 12, clientY: 11 });
        expect(onLibraryDrag).not.toHaveBeenCalled();
        fireEvent.pointerMove(item, { clientX: 200, clientY: 90 });
        expect(onLibraryDrag).toHaveBeenLastCalledWith({ x: 200, y: 90 }, 'image');
        fireEvent.pointerUp(item, { clientX: 210, clientY: 95 });
        fireEvent.click(item, { detail: 1 });
        expect(onLibraryDrop).toHaveBeenCalledWith({ x: 210, y: 95 }, 'image');
        expect(onAdd).not.toHaveBeenCalled();
    });

    it('calls a drag off with Escape', () => {
        const { onLibraryDrag, onLibraryDrop } = setup();
        openLibrary();
        const item = screen.getByRole('button', { name: 'Add Image' });
        fireEvent.pointerDown(item, { button: 0, clientX: 10, clientY: 10 });
        fireEvent.pointerMove(item, { clientX: 200, clientY: 90 });
        fireEvent.keyDown(document.body, { key: 'Escape' });
        expect(onLibraryDrag).toHaveBeenLastCalledWith(null, 'image');
        fireEvent.pointerUp(item, { clientX: 210, clientY: 95 });
        expect(onLibraryDrop).not.toHaveBeenCalled();
    });
});

describe('outline', () => {
    it('reorders by keyboard and from the row menu, without a mouse drag', () => {
        const { onReorder } = setup();
        const handle = screen.getByRole('button', { name: 'Reorder Third' });
        fireEvent.keyDown(handle, { key: ' ' });
        fireEvent.keyDown(handle, { key: 'ArrowUp' });
        expect(onReorder).not.toHaveBeenCalled();
        fireEvent.keyDown(screen.getByRole('button', { name: 'Reorder Third' }), { key: ' ' });
        expect(onReorder).toHaveBeenLastCalledWith(['a', 'c', 'b']);

        fireEvent.click(screen.getByRole('button', { name: 'More actions for First' }));
        expect(screen.queryByRole('menuitem', { name: 'Move up' })).toBeNull();
        fireEvent.click(screen.getByRole('menuitem', { name: 'Move down' }));
        expect(onReorder).toHaveBeenLastCalledWith(['b', 'a', 'c']);
    });

    it('reorders by drag and drop in both directions', () => {
        const { onReorder } = setup();
        const rows = screen.getAllByRole('listitem');
        fireEvent.dragStart(rows[0]!);
        fireEvent.dragOver(rows[2]!);
        fireEvent.drop(rows[2]!);
        expect(onReorder).toHaveBeenLastCalledWith(['b', 'c', 'a']);
        fireEvent.dragStart(rows[2]!);
        fireEvent.drop(rows[0]!);
        expect(onReorder).toHaveBeenLastCalledWith(['c', 'a', 'b']);
    });

    it('hides, duplicates and deletes a row, and keeps the focus in the list', () => {
        const { onToggle, onDuplicate, onRemove } = setup();
        fireEvent.click(screen.getByRole('button', { name: 'Hide Second' }));
        expect(onToggle).toHaveBeenCalledWith('b');
        fireEvent.click(screen.getByRole('button', { name: 'More actions for Second' }));
        fireEvent.click(screen.getByRole('menuitem', { name: 'Duplicate section' }));
        expect(onDuplicate).toHaveBeenCalledWith('b');
        fireEvent.click(screen.getByRole('button', { name: 'More actions for Second' }));
        fireEvent.click(screen.getByRole('menuitem', { name: 'Delete section' }));
        expect(onRemove).toHaveBeenCalledWith('b');
        expect(document.activeElement).toBe(screen.getByRole('heading', { name: 'Sections · 3' }));
    });

    it('badges the sections with problems', () => {
        const problem = (uuid: string, severity: EditorProblem['severity']): EditorProblem => ({ uuid, path: 'title', message: 'Say something.', severity });
        setup({ problems: [problem('b', 'error'), { ...problem('b', 'warning'), path: 'icon' }, problem('c', 'warning')] });
        const rows = screen.getAllByRole('listitem');
        expect(within(rows[0]!).queryByRole('img')).toBeNull();
        expect(within(rows[1]!).getByRole('img').getAttribute('aria-label')).toBe('2 problems, some stop publishing');
        expect(within(rows[2]!).getByRole('img').getAttribute('aria-label')).toBe('1 thing to check');
    });

    it('offers nothing that changes the page while read-only', () => {
        setup({ readOnly: true });
        expect(screen.queryByRole('tab')).toBeNull();
        expect(screen.queryByRole('button', { name: /More actions/ })).toBeNull();
        expect(screen.getByRole('button', { name: 'Hide First' })).toHaveProperty('disabled', true);
    });
});
