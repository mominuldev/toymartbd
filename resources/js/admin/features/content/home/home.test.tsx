import { act, cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/lib/auth';
import { AUTOSAVE_MS } from './editor/autosave';
import type { CmsBlock } from './api';
import type { LayoutDraftState, SaveDraftInput } from './editor/types';
import { formatDhakaDateTime } from '@/features/content/shared/dhaka';
import { blockSummary } from './summary';
import { translate } from '@/i18n/I18nProvider';

afterEach(() => {
    cleanup();
    localStorage.clear();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

const editor: Me = { ...viewer, roles: ['content_editor'], permissions: ['dashboard.view', 'content.view', 'content.manage'] };
const reader: Me = { ...viewer, roles: ['viewer'], permissions: ['dashboard.view', 'content.view'] };

const block = (id: number, type: CmsBlock['type'], content: Record<string, unknown>, patch: Partial<CmsBlock> = {}): CmsBlock => ({
    id,
    uuid: `uuid-${id}`,
    type,
    label: null,
    content,
    position: id - 1,
    is_enabled: true,
    show_en: true,
    show_bn: true,
    show_mobile: true,
    show_desktop: true,
    starts_at: null,
    ends_at: null,
    updated_at: '2026-11-13T08:00:00Z',
    ...patch,
});

const blocks = [
    block(1, 'hero', { show_age_pills: true, slides: [{ headline: 'Eid collection', headline_bn: 'ঈদ কালেকশন', cta_href: '/toys', media_id: null }] }, { starts_at: '2099-06-14T18:00:00Z' }),
    block(2, 'product_rail', { title: 'Best sellers', title_bn: 'সবচেয়ে বেশি বিক্রি', rule: 'best_sellers', window_days: 30, limit: 8, min_items: 1, hide_sold_out: true, show_see_all: true, product_ids: [] }),
    block(3, 'faq', { title: 'FAQ', items: [{ question: 'COD?', answer: 'Yes.' }] }, { is_enabled: false }),
];

const draft = (patch: Partial<LayoutDraftState> = {}): LayoutDraftState => ({
    placement: 'home',
    blocks,
    live: { id: 4, version: 4, block_count: 3, published_at: '2026-11-01T06:00:00Z', published_by: { id: 1, name: 'Owner' }, restored_from_version: null, note: null, is_live: true },
    has_unpublished_changes: true,
    block_types: [{ type: 'testimonials', defaults: { title: 'What parents say', limit: 6 } }] as unknown as LayoutDraftState['block_types'],
    media: [],
    video_lengths: [],
    lock_version: 1,
    saved_at: '2026-11-13T08:00:00Z',
    saved_by: { id: 7, name: 'Rina Akter' },
    lock: null,
    schedule: null,
    schedule_failure: null,
    ...patch,
});

type Extra = (url: string, init?: RequestInit) => { status: number; body?: unknown } | null;
const PROBLEMS = 'https://smartjunior.com.bd/problems/';

/** The draft endpoints with a memory: what is saved is what the next read returns. */
function api(me: Me, extra: Extra = () => null, start: LayoutDraftState = draft()) {
    const server = { draft: start, holder: null as string | null, saves: [] as SaveDraftInput[], puts: 0 };
    const calls = mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        if (url.endsWith('/content/home/draft') && method === 'PUT') server.puts += 1;
        const custom = extra(url, init);
        if (custom) return custom;
        if (url.endsWith('/auth/me')) return { status: 200, body: me };
        if (url.endsWith('/content/home/preview-token')) return { status: 200, body: { token: 'home_draft.1.1.x', expires_at: '2026-11-13T10:10:00Z', url: 'https://shop.test/api/preview/home?token=t&locale=en' } };
        if (url.endsWith('/content/home/lock')) {
            if (method === 'DELETE') return { status: 204 };
            if ((JSON.parse(String(init?.body)) as { force?: boolean }).force) server.holder = null;
            return { status: 200, body: { name: server.holder ?? me.name, mine: server.holder === null, lock_version: server.draft.lock_version } };
        }
        if (url.endsWith('/content/home/draft') && method === 'PUT') {
            const input = JSON.parse(String(init!.body)) as SaveDraftInput;
            if (input.lock_version !== server.draft.lock_version) return { status: 409, body: { type: `${PROBLEMS}draft-conflict`, title: 'Conflict', status: 409, draft: server.draft } };
            server.saves.push(input);
            server.draft = {
                ...server.draft,
                lock_version: server.draft.lock_version + 1,
                saved_by: { id: me.id, name: me.name },
                blocks: input.blocks.map((b, position) => ({ ...b, id: position + 1, position, updated_at: null }) as unknown as CmsBlock),
            };
            return { status: 200, body: server.draft };
        }
        if (url.endsWith('/content/home')) return { status: 200, body: server.draft };
        return { status: 404 };
    });
    return Object.assign(server, { calls });
}

const saved = (server: { saves: SaveDraftInput[] }) => server.saves.at(-1)?.blocks ?? [];
const ready = () => screen.findByRole('list', { name: /^Sections · / }, { timeout: 5000 });
const slow = { timeout: 4000 };
const stored = (slot: string) => Object.keys(localStorage).filter((key) => key.startsWith(`tm-layout-${slot}:7:/content/home:`));
const asides = () => stored('aside').map((key) => localStorage.getItem(key));
const unsentWork = (label: string, lockVersion = 1) =>
    JSON.stringify({ blocks: blocks.map(({ id: _id, position: _position, updated_at: _updated, ...b }) => (b.uuid === 'uuid-1' ? { ...b, label } : b)), lockVersion, at: new Date().toISOString() });

const t = (key: Parameters<typeof translate>[1], vars?: Record<string, string | number>) => translate('en', key, vars);

describe('homepage builder', () => {
    it('lists the sections with their summaries and shows the live preview iframe', { timeout: 20_000 }, async () => {
        api(editor);
        renderApp('/store/home');

        const list = await screen.findByRole('list', { name: 'Sections · 3' }, { timeout: 5000 });
        const rows = within(list).getAllByRole('listitem');
        expect(rows).toHaveLength(3);
        expect(rows[0]!.textContent).toContain('Eid collection');
        expect(rows[0]!.textContent).toMatch(/scheduled 14 Jun|scheduled 15 Jun/);
        expect(rows[1]!.textContent).toContain('Automatic · best sellers, 30 days · 8 products');
        expect(rows[2]!.textContent).toContain('Hidden');
        expect(screen.getByText(/live version 4 from 01 Nov/)).toBeTruthy();

        const frame = await screen.findByTitle('Live preview of the draft homepage');
        expect(frame.getAttribute('src')).toBe('https://shop.test/api/preview/home?token=t&locale=en&editor=1');
        // The settings panel opens on the first section, Figma's Content · Style · Visibility tabs.
        expect(screen.getByRole('tab', { name: 'Content' }).getAttribute('aria-selected')).toBe('true');
        expect(screen.getByLabelText('শিরোনাম (বাংলা)', { exact: false })).toBeTruthy();
    });

    it('reorders with the keyboard: Space lifts, arrow moves, Space drops and saves', { timeout: 20_000 }, async () => {
        const server = api(editor);
        renderApp('/store/home');

        const handle = await screen.findByRole('button', { name: 'Reorder Best sellers' }, { timeout: 5000 });
        fireEvent.keyDown(handle, { key: ' ' });
        expect(await screen.findByText('Best sellers lifted, position 2 of 3.')).toBeTruthy();
        fireEvent.keyDown(handle, { key: 'ArrowUp' });
        expect(await screen.findByText('Best sellers moved to position 1 of 3.')).toBeTruthy();
        fireEvent.keyDown(handle, { key: ' ' });

        await waitFor(() => expect(saved(server).map((b) => b.uuid)).toEqual(['uuid-2', 'uuid-1', 'uuid-3']));
        expect(server.saves[0]!.lock_version).toBe(1);
    });

    it('autosaves the whole draft once after a pause in typing, without moving the field', { timeout: 20_000 }, async () => {
        const server = api(editor);
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: /^Best sellers/ }, { timeout: 5000 }));
        const heading = (await screen.findByLabelText('Heading (EN)')) as HTMLInputElement;
        for (const value of ['Eid', 'Eid best', 'Eid best ']) fireEvent.change(heading, { target: { value } });
        expect(screen.getByText('Draft · not saved yet')).toBeTruthy();
        expect(await screen.findByText(/autosaved/)).toBeTruthy();

        expect(server.saves).toHaveLength(1);
        expect(saved(server)).toHaveLength(3);
        expect(saved(server)[1]!.content.title).toBe('Eid best ');
        expect(heading.value).toBe('Eid best ');
        expect(heading.isConnected).toBe(true);
        expect(Object.keys(saved(server)[1]!).sort()).toEqual(['content', 'ends_at', 'is_enabled', 'label', 'show_bn', 'show_desktop', 'show_en', 'show_mobile', 'starts_at', 'type', 'uuid']);
    });

    it('shows a refused field against its section, keeps the work in this browser, and saves the fix', { timeout: 20_000 }, async () => {
        const server = api(editor, (url, init) =>
            url.endsWith('/content/home/draft') && String(init?.body).includes('Bad heading')
                ? { status: 422, body: { type: `${PROBLEMS}validation-error`, title: 'Invalid', status: 422, errors: [{ field: 'blocks.1.content.title', message: 'The heading is too long.' }] } }
                : null,
        );
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: /^Best sellers/ }, { timeout: 5000 }));
        const heading = await screen.findByLabelText('Heading (EN)');
        fireEvent.change(heading, { target: { value: 'Bad heading' } });
        expect(await screen.findByText('The heading is too long.')).toBeTruthy();
        expect(screen.getByText(t('homeBuilder.editor.invalid'))).toBeTruthy();
        expect(localStorage.getItem(stored('draft')[0]!)).toContain('Bad heading');

        fireEvent.change(heading, { target: { value: 'Good heading' } });
        expect(screen.queryByText('The heading is too long.')).toBeNull();
        await waitFor(() => expect(saved(server)[1]?.content.title).toBe('Good heading'));
        await waitFor(() => expect(stored('draft')).toEqual([]));
    });

    it('undoes and redoes every kind of change, deleting included, from the buttons and the keyboard', { timeout: 20_000 }, async () => {
        const server = api(editor);
        renderApp('/store/home');
        await ready();

        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        fireEvent.click(screen.getByRole('button', { name: 'Delete section' }));
        expect(await screen.findByText('Eid collection deleted. Undo brings it back.')).toBeTruthy();
        expect(screen.getByRole('list', { name: 'Sections · 2' })).toBeTruthy();

        fireEvent.keyDown(document.body, { key: 'z', metaKey: true });
        expect(screen.getByRole('list', { name: 'Sections · 3' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Show Eid collection' })).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Undo' }));
        expect(screen.getByRole('button', { name: 'Hide Eid collection' })).toBeTruthy();
        expect((screen.getByRole('button', { name: 'Undo' }) as HTMLButtonElement).disabled).toBe(true);
        fireEvent.keyDown(document.body, { key: 'z', ctrlKey: true, shiftKey: true });
        fireEvent.click(screen.getByRole('button', { name: 'Redo' }));
        expect(screen.getByRole('list', { name: 'Sections · 2' })).toBeTruthy();

        // Cmd+S does not wait for the pause.
        fireEvent.keyDown(document.body, { key: 's', metaKey: true });
        await waitFor(() => expect(saved(server).map((b) => b.uuid)).toEqual(['uuid-2', 'uuid-3']), { timeout: AUTOSAVE_MS / 2 });
    });

    it('edits the hero side promo cards and parents row (Smart Junior hero)', { timeout: 20_000 }, async () => {
        const server = api(editor);
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: 'Add promo card' }, { timeout: 5000 }));
        fireEvent.change(await screen.findByLabelText('Heading (EN)'), { target: { value: 'Soft toys up to 40% off' } });
        fireEvent.change(screen.getByLabelText('Star rating (0–5)'), { target: { value: '4.9' } });

        await waitFor(() => {
            expect(saved(server)[0]?.content.promos).toEqual([expect.objectContaining({ title: 'Soft toys up to 40% off', tone: 'pink' })]);
            expect(saved(server)[0]?.content.proof).toEqual(expect.objectContaining({ rating: 4.9 }));
        }, slow);
    });

    it('edits the owner-typed figures of “Why Smart Junior” (34:5786)', { timeout: 20_000 }, async () => {
        const server = api(editor, undefined, draft({ blocks: [block(1, 'why_band', { title: 'Why us', eyebrow: null, body: null, stats: [], media_id: null, alt: null })] }));
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: 'Add figure' }, { timeout: 5000 }));
        fireEvent.change(await screen.findByLabelText('Figure'), { target: { value: '50,000+' } });
        fireEvent.change(screen.getByLabelText('Caption (EN)'), { target: { value: 'happy families' } });
        await waitFor(() => expect(saved(server)[0]?.content.stats).toEqual([{ value: '50,000+', label: 'happy families' }]), slow);
    });

    it('edits a video reel: link, length, views caption and the section colour', { timeout: 20_000 }, async () => {
        const server = api(editor, undefined, draft({ blocks: [block(2, 'video_reel', { title: 'Toys in action', eyebrow_tone: 'pink', band: 'purple', items: [] })] }));
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: 'Add video' }, { timeout: 5000 }));
        fireEvent.change(await screen.findByLabelText('Video link'), { target: { value: 'https://youtube.com/shorts/abc' } });
        fireEvent.change(screen.getByLabelText('Length'), { target: { value: '0:42' } });
        fireEvent.change(screen.getByLabelText('Views caption (EN)'), { target: { value: '12.4k views' } });
        await waitFor(() => {
            expect(saved(server)[0]?.content.items).toEqual([expect.objectContaining({ video_url: 'https://youtube.com/shorts/abc', duration: '0:42', views: '12.4k views', product_id: null })]);
            expect(saved(server)[0]?.content.band).toBe('purple');
        }, slow);
    });

    it('shows under each reel’s Length what was read from the video, and why when nothing was', { timeout: 20_000 }, async () => {
        const reel = block(1, 'video_reel', {
            title: 'Toys in action',
            items: [
                { title: 'Tower', video_url: 'https://www.youtube.com/shorts/Abc_def-123', media_id: null, duration: null },
                { title: 'Unboxing', video_url: 'https://www.facebook.com/reel/123', media_id: null, duration: null },
            ],
        });
        const video_lengths: LayoutDraftState['video_lengths'] = [
            { url: 'https://www.youtube.com/shorts/Abc_def-123', seconds: 42, status: 'found' },
            { url: 'https://www.facebook.com/reel/123', seconds: null, status: 'unsupported' },
        ];
        api(editor, undefined, draft({ blocks: [reel], video_lengths }));
        renderApp('/store/home');

        expect(await screen.findByText(t('homeBuilder.f.durationAuto.found', { length: '0:42' }), {}, { timeout: 5000 })).toBeTruthy();
        expect(screen.getByText(t('homeBuilder.f.durationAuto.unsupported'))).toBeTruthy();
    });

    it('keeps the first section in the settings when it is moved before anything was chosen', { timeout: 20_000 }, async () => {
        const server = api(editor);
        renderApp('/store/home');
        await ready();
        fireEvent.click(screen.getByRole('button', { name: 'More actions for Eid collection' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Move down' }));
        await waitFor(() => expect(saved(server).map((b) => b.uuid)).toEqual(['uuid-2', 'uuid-1', 'uuid-3']), slow);
        const rows = within(await ready()).getAllByRole('listitem');
        expect(rows[1]!.querySelector('[aria-current]')?.textContent).toContain('Eid collection');
        await waitFor(() => expect(document.activeElement?.getAttribute('aria-label')).toBe('More actions for Eid collection'));
    });

    it('says there is nothing unpublished once the saved draft is the live page', { timeout: 20_000 }, async () => {
        api(editor, () => null, draft({ has_unpublished_changes: false }));
        renderApp('/store/home');
        await ready();
        fireEvent.change(screen.getByLabelText('Headline (EN)'), { target: { value: 'Eid sale' } });
        await waitFor(() => expect(screen.getByText('No unpublished changes')).toBeTruthy(), slow);
        expect(screen.queryByText(/autosaved/)).toBeNull();
    });

    it('summarises the Smart Junior sections', () => {
        expect(blockSummary(block(1, 'age_tiles', { title: 'Age', cards: [{ title: '0–2' }, { title: '2–4' }] }), t, 'en')).toBe('2 photo cards');
        expect(blockSummary(block(1, 'age_tiles', { title: 'Age', cards: [] }), t, 'en')).toBe('7 age bands, live counts');
        expect(blockSummary(block(1, 'promo_banners', { items: [{ title: 'Gifts' }] }), t, 'en')).toBe('1 banner');
        expect(blockSummary(block(1, 'video_reel', { title: 'Reel', items: [{}, {}, {}] }), t, 'en')).toBe('3 videos');
    });

    it('adds a section below the selected one with the defaults of its type', { timeout: 20_000 }, async () => {
        const server = api(editor);
        renderApp('/store/home');
        await ready();

        fireEvent.click(screen.getByRole('tab', { name: 'Add section' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Add Testimonials' }));
        await waitFor(() => expect(saved(server)).toHaveLength(4));
        const added = saved(server)[1]!;
        expect(added).toMatchObject({ type: 'testimonials', content: { title: 'What parents say', limit: 6 }, is_enabled: true });
        expect(added.uuid).toMatch(/^[0-9a-f-]{36}$/);
        expect((screen.getByLabelText('Heading (EN)') as HTMLInputElement).value).toBe('What parents say');
    });

    it('publishes what is on screen: saves first, then opens the publish dialog', { timeout: 20_000 }, async () => {
        const server = api(editor, (url) => {
            if (url.endsWith('/content/home/check')) return { status: 200, body: { lock_version: 2, next_version: 5, errors: [], warnings: [], changes: null, schedule: null } };
            if (url.endsWith('/content/home/publish')) return { status: 201, body: { ...draft().live, version: 5 } };
            return null;
        });
        renderApp('/store/home');
        await ready();

        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
        const dialog = await screen.findByRole('dialog');
        expect(server.saves).toHaveLength(1);
        fireEvent.click(await within(dialog).findByRole('button', { name: t('builder.publish.now') }));
        expect(await screen.findByText('Published version 5. The storefront home is refreshing.')).toBeTruthy();
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('lists what stops a publish and opens the field', { timeout: 20_000 }, async () => {
        api(editor, (url) =>
            url.endsWith('/content/home/check')
                ? { status: 200, body: { lock_version: 1, next_version: 5, errors: [{ uuid: 'uuid-2', type: 'product_rail', label: null, path: 'title_bn', message: 'Add the Bangla heading.' }], warnings: [], changes: null, schedule: null } }
                : null,
        );
        renderApp('/store/home');
        await ready();
        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
        fireEvent.click(await screen.findByRole('button', { name: t('builder.publish.fix') }));
        fireEvent.click(await screen.findByRole('button', { name: /Add the Bangla heading/ }));
        const field = await screen.findByDisplayValue('সবচেয়ে বেশি বিক্রি');
        await waitFor(() => expect(document.activeElement).toBe(field));
    });

    it('opens a problem with a setting on the Visibility tab, and marks only the section on the canvas', { timeout: 20_000 }, async () => {
        api(editor, (url) =>
            url.endsWith('/content/home/check')
                ? { status: 200, body: { lock_version: 1, next_version: 5, errors: [{ uuid: 'uuid-2', type: 'product_rail', label: null, path: 'ends_at', message: 'The window is over.' }], warnings: [], changes: null, schedule: null } }
                : null,
        );
        renderApp('/store/home');
        await ready();
        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
        fireEvent.click(await screen.findByRole('button', { name: t('builder.publish.fix') }));
        fireEvent.click(await screen.findByRole('button', { name: /The window is over/ }));
        await waitFor(() => expect(screen.getByRole('tab', { name: 'Visibility' }).getAttribute('aria-selected')).toBe('true'));
        expect(await screen.findByText('The window is over.')).toBeTruthy();
    });

    it('is read-only without content.manage', { timeout: 20_000 }, async () => {
        const server = api(reader);
        renderApp('/store/home');

        expect(await screen.findByText('You can view the homepage but not change it.', {}, { timeout: 5000 })).toBeTruthy();
        expect(screen.queryByText('Add section')).toBeNull();
        expect((screen.getByRole('button', { name: 'Publish' }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByLabelText('Headline (EN)') as HTMLInputElement).disabled).toBe(true);
        expect((screen.getByRole('button', { name: 'Reorder Eid collection' }) as HTMLButtonElement).disabled).toBe(true);
        fireEvent.keyDown(document.body, { key: 's', metaKey: true });
        expect(server.calls.mock.calls.some(([url]) => String(url).endsWith('/lock'))).toBe(false);
        expect(server.puts).toBe(0);
    });

    it('says when a scheduled version was not published', { timeout: 20_000 }, async () => {
        api(editor, undefined, draft({ schedule_failure: { publish_at: '2026-12-31T03:00:00Z', reason: 'An image no longer exists.' } }));
        renderApp('/store/home');
        expect(await screen.findByText(/scheduled for 31 Dec 2026, 09:00 was not published: An image no longer exists\./, {}, { timeout: 5000 })).toBeTruthy();
    });

    it('shows a waiting schedule and cancels it', { timeout: 20_000 }, async () => {
        const schedule = { id: 3, publish_at: '2099-01-02T03:00:00Z', note: null, created_by: { id: 1, name: 'Owner' } };
        const server = api(editor, (url, init) => (url.endsWith('/content/home/schedule') && init?.method === 'DELETE' ? { status: 200, body: { cancelled: false } } : null), draft({ schedule }));
        renderApp('/store/home');
        expect(await screen.findByText(/goes live on 2 Jan 2099, 09:00/, {}, { timeout: 5000 })).toBeTruthy();
        server.draft = { ...server.draft, schedule: null };
        fireEvent.click(screen.getByRole('button', { name: t('builder.schedule.cancel') }));
        expect(await screen.findByText(t('homeBuilder.editor.scheduleGone'))).toBeTruthy();
        await waitFor(() => expect(screen.queryByText(/goes live on/)).toBeNull());
    });

    it('summarises schedules in Dhaka time', () => {
        const now = Date.parse('2026-06-20T00:00:00Z');
        expect(blockSummary(block(1, 'faq', { items: [{}, {}] }, { starts_at: '2026-06-24T18:00:00Z' }), t, 'en', now)).toBe('2 items · scheduled 25 Jun');
        expect(blockSummary(block(1, 'faq', { items: [{}] }, { ends_at: '2026-06-01T00:00:00Z' }), t, 'en', now)).toBe('1 item · ended 01 Jun');
        expect(blockSummary(block(1, 'hero', { slides: [{}] }, { is_enabled: false }), t, 'en', now)).toBe('1 slide · Hidden');
        act(() => undefined);
    });
});

describe('before a publish', () => {
    it('stops at dates that cannot be saved, also when they are the only edit', { timeout: 20_000 }, async () => {
        const server = api(editor, undefined, draft({ has_unpublished_changes: false }));
        renderApp('/store/home');
        await ready();
        fireEvent.click(screen.getByRole('tab', { name: 'Visibility' }));
        const ends = screen.getByLabelText<HTMLInputElement>(t('homeBuilder.v.endsAt'));
        fireEvent.change(ends, { target: { value: '2099-01-01T10:00' } }); // starts in June
        fireEvent.click(screen.getByRole('button', { name: /^Best sellers/ }));

        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
        fireEvent.click(await screen.findByRole('button', { name: new RegExp(t('builder.datesReversed')) }));
        expect(screen.queryByRole('dialog')).toBeNull();
        expect(server.calls.mock.calls.some(([url]) => String(url).endsWith('/check'))).toBe(false);
        const field = await screen.findByLabelText<HTMLInputElement>(t('homeBuilder.v.endsAt'));
        expect(field.value).toBe('2099-01-01T10:00');
        await waitFor(() => expect(document.activeElement).toBe(field));
    });

    it('loads a draft somebody saved before the check', { timeout: 20_000 }, async () => {
        const server = api(editor, (url) => (url.endsWith('/content/home/check') ? { status: 200, body: { lock_version: 2, next_version: 5, errors: [], warnings: [], changes: null, schedule: null } } : null));
        renderApp('/store/home');
        await ready();
        server.draft = draft({ lock_version: 2, blocks: [{ ...blocks[0]!, label: 'Theirs' }] });
        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
        expect(await screen.findByText(t('homeBuilder.editor.publishReloaded'))).toBeTruthy();
        expect(screen.getByRole('list', { name: 'Sections · 1', hidden: true })).toBeTruthy();
    });
});

describe('version history', () => {
    const open = async (stale = false) => {
        const old = { ...draft().live!, id: 3, version: 3, is_live: false };
        const sent: unknown[] = [];
        const server: ReturnType<typeof api> = api(editor, (url, init) => {
            if (url.endsWith('/content/home/versions')) return { status: 200, body: { data: [draft().live, old] } };
            if (!url.endsWith('/versions/3/revert')) return null;
            sent.push(JSON.parse(String(init!.body)));
            server.draft = { ...server.draft, lock_version: server.draft.lock_version + 1, blocks: [{ ...blocks[0]!, label: stale ? 'Theirs' : 'Old hero' }] };
            return stale ? { status: 409, body: { type: `${PROBLEMS}draft-conflict`, title: 'Conflict', status: 409, draft: server.draft } } : { status: 200, body: server.draft };
        });
        renderApp('/store/home');
        await ready();
        // Not saved yet: it must reach the server before the draft is replaced.
        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        fireEvent.click(screen.getByRole('button', { name: /Version history/ }));
        fireEvent.click((await screen.findAllByRole('button', { name: t('homeBuilder.versions.restore') }))[1]!);
        const ask = await screen.findByRole('dialog', { name: t('homeBuilder.versions.replaceTitle', { version: 3 }) });
        expect(sent).toEqual([]);
        fireEvent.click(within(ask).getByRole('button', { name: t('homeBuilder.versions.restore') }));
        return { server, sent };
    };

    it('asks before it replaces unpublished work, and Undo brings that back', { timeout: 20_000 }, async () => {
        const { server, sent } = await open();
        expect(await screen.findByRole('button', { name: /^Old hero/ })).toBeTruthy();
        expect(server.saves).toHaveLength(1);
        expect(sent).toEqual([{ publish: false, lock_version: 2 }]);
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());

        fireEvent.click(screen.getByRole('button', { name: 'Undo' }));
        expect(screen.getByRole('list', { name: 'Sections · 3' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Show Eid collection' })).toBeTruthy();
        await waitFor(() => expect(server.saves.at(-1)).toMatchObject({ lock_version: 3, blocks: [{ is_enabled: false }, {}, {}] }), slow);
    });

    it('replaces nothing when somebody saved first, and shows their draft', { timeout: 20_000 }, async () => {
        const { sent } = await open(true);
        expect(await screen.findByText(t('homeBuilder.versions.outdated'))).toBeTruthy();
        expect(sent).toHaveLength(1);
        expect(screen.getByRole('button', { name: /^Theirs/, hidden: true })).toBeTruthy();
    });
});

describe('two people on one layout', () => {
    const theirs = (title: string, lock_version = 2): LayoutDraftState => draft({ lock_version, saved_by: { id: 9, name: 'Karim' }, blocks: [blocks[0]!, { ...blocks[1]!, content: { ...blocks[1]!.content, title } }, blocks[2]!] });

    const openConflict = async () => {
        const server = api(editor);
        renderApp('/store/home');
        await ready();
        server.draft = theirs('Theirs');
        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        const dialog = await screen.findByRole('dialog', { name: 'Karim saved a newer draft' });
        expect(within(dialog).getByText('Theirs: changed')).toBeTruthy();
        expect(within(dialog).getByText('Eid collection: hidden')).toBeTruthy();
        expect(server.saves).toHaveLength(0);
        return { server, dialog };
    };

    it('loads the saved version, with nothing to undo into, and keeps mine aside', { timeout: 20_000 }, async () => {
        const { server, dialog } = await openConflict();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Load the saved version' }));
        expect(screen.queryByRole('dialog')).toBeNull();
        expect(screen.getByRole('button', { name: /^Theirs/ })).toBeTruthy();
        expect((screen.getByRole('button', { name: 'Undo' }) as HTMLButtonElement).disabled).toBe(true);

        // Mine can still be taken, as one step.
        fireEvent.click(screen.getByRole('button', { name: 'Use my version' }));
        fireEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Use my version' }));
        expect(screen.getByRole('button', { name: 'Show Eid collection' })).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Undo' }));
        expect(screen.getByRole('button', { name: /^Theirs/ })).toBeTruthy();
        expect(server.saves).toHaveLength(0);
    });

    it('saves mine over it only after a second yes', { timeout: 20_000 }, async () => {
        const { server, dialog } = await openConflict();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Keep my version' }));
        expect(server.saves).toHaveLength(0);
        fireEvent.click(within(dialog).getByRole('button', { name: 'Save mine over it' }));
        await waitFor(() => expect(server.saves).toHaveLength(1));
        expect(server.saves[0]!.lock_version).toBe(2);
        expect(saved(server)[0]!.is_enabled).toBe(false);
        expect(saved(server)[1]!.content.title).toBe('Best sellers');
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    });

    it('is read-only while somebody else edits, and takes over from their saved draft', { timeout: 20_000 }, async () => {
        const server = api(editor, undefined, draft({ lock: { name: 'Karim', mine: false } }));
        server.holder = 'Karim';
        renderApp('/store/home');
        expect(await screen.findByText(/Karim is editing these sections/, {}, { timeout: 5000 })).toBeTruthy();
        expect((screen.getByRole('button', { name: 'Publish' }) as HTMLButtonElement).disabled).toBe(true);
        server.draft = { ...theirs('Theirs', 6), lock: null };
        fireEvent.click(screen.getByRole('button', { name: 'Take over' }));
        expect(await screen.findByRole('button', { name: /^Theirs/ })).toBeTruthy();
        await waitFor(() => expect(screen.queryByText(/is editing these sections/)).toBeNull());

        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        await waitFor(() => expect(server.saves.at(-1)?.lock_version).toBe(6));
    });

    it('stops saving once the lock is lost, follows the other person, and keeps the unsent work', { timeout: 20_000 }, async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        const server = api(editor);
        renderApp('/store/home');
        await ready();
        await act(() => vi.advanceTimersByTimeAsync(29_000));
        // Karim took over and saved; this tab hears of it with its next heartbeat, mid-edit.
        server.holder = 'Karim';
        server.draft = theirs('Theirs');
        await act(() => vi.advanceTimersByTimeAsync(700));
        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        await act(() => vi.advanceTimersByTimeAsync(600));
        expect(await screen.findByText(/Karim is editing these sections/)).toBeTruthy();
        expect(await screen.findByRole('button', { name: /^Theirs/ })).toBeTruthy();
        expect(screen.getByText(/This browser still has your version/)).toBeTruthy();
        expect(asides()).toHaveLength(1);
        expect(asides()[0]).toContain('uuid-1');
        await act(() => vi.advanceTimersByTimeAsync(5_000));
        expect(server.puts).toBe(0);

        server.draft = theirs('Theirs again', 3);
        await act(() => vi.advanceTimersByTimeAsync(30_000));
        expect(await screen.findByRole('button', { name: /^Theirs again/ })).toBeTruthy();
    });

    it('puts back work that never reached the server', { timeout: 20_000 }, async () => {
        const editorBlocks = blocks.map(({ id: _id, position: _position, updated_at: _updated, ...b }) => b);
        const unsent = editorBlocks.map((b) => (b.uuid === 'uuid-1' ? { ...b, label: 'Unsent name' } : b));
        localStorage.setItem('tm-layout-draft:7:/content/home:closed-tab', JSON.stringify({ blocks: unsent, lockVersion: 1, at: '2026-11-13T09:00:00Z' }));
        const server = api(editor);
        renderApp('/store/home');
        expect(await screen.findByText(/had not reached the server/, {}, { timeout: 5000 })).toBeTruthy();
        expect(screen.getByRole('button', { name: /^Unsent name/ })).toBeTruthy();
        await waitFor(() => expect(saved(server)[0]?.label).toBe('Unsent name'));
        fireEvent.click(screen.getByRole('button', { name: 'Undo' }));
        expect(screen.getByRole('button', { name: /^Eid collection/ })).toBeTruthy();
    });

    it('offers each piece of work that was set aside, one after the other', { timeout: 20_000 }, async () => {
        localStorage.setItem('tm-layout-aside:7:/content/home:1', unsentWork('First', 0));
        localStorage.setItem('tm-layout-aside:7:/content/home:2', unsentWork('Second', 0));
        api(editor);
        renderApp('/store/home');
        await ready();
        for (const left of [1, 0]) {
            fireEvent.click(await screen.findByRole('button', { name: t('homeBuilder.editor.discard') }));
            expect(asides()).toHaveLength(left);
        }
        expect(screen.queryByRole('button', { name: t('homeBuilder.editor.discard') })).toBeNull();
    });

    it('keeps both versions after two conflicts in a row', { timeout: 20_000 }, async () => {
        const { server, dialog } = await openConflict();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Load the saved version' }));
        server.draft = theirs('Theirs again', 3);
        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        fireEvent.click(within(await screen.findByRole('dialog', {}, slow)).getByRole('button', { name: 'Load the saved version' }));
        expect(asides()).toHaveLength(2);
    });

    it('leaves the copies of other tabs alone while it cannot edit', { timeout: 20_000 }, async () => {
        const key = 'tm-layout-draft:7:/content/home:editing-tab';
        const old = 'tm-layout-aside:7:/content/home:old';
        for (const closed of [false, true]) {
            localStorage.setItem(key, unsentWork('In the other tab', 0));
            localStorage.setItem(old, unsentWork('Long ago', 0).replace(/"at":"\d{4}/, '"at":"2020'));
            const held = closed ? [] : [{ name: 'tm-layout-tab:editing-tab' }];
            vi.stubGlobal('navigator', Object.assign(Object.create(navigator) as Navigator, { locks: { request: () => new Promise(() => undefined), query: async () => ({ held }) } }));
            const server = api(editor, undefined, draft({ lock: { name: 'Rina Akter', mine: false } }));
            server.holder = 'Rina Akter';
            renderApp('/store/home');
            await ready();
            const discard = screen.queryByRole('button', { name: t('homeBuilder.editor.discard') });
            // Of a tab that is open nothing is said; that of a closed one waits until this tab edits.
            expect((discard as HTMLButtonElement).disabled).toBe(true);
            const { at } = JSON.parse(localStorage.getItem(closed ? key : old)!) as { at: string };
            expect(screen.getByText(t('homeBuilder.editor.outdated', { time: formatDhakaDateTime(at, 'en') }))).toBeTruthy();
            expect(stored('draft')).toEqual([key]);
            expect(stored('aside')).toEqual([old]);
            cleanup();
        }
    });

    it('loads what was saved while its lock had lapsed, but not over work of its own', { timeout: 20_000 }, async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        const server = api(editor);
        renderApp('/store/home');
        await ready();
        // Karim came, saved and left between two heartbeats.
        server.draft = theirs('Theirs');
        await act(() => vi.advanceTimersByTimeAsync(30_000));
        expect(await screen.findByRole('button', { name: /^Theirs/ })).toBeTruthy();
        expect(asides()).toEqual([]);

        await act(() => vi.advanceTimersByTimeAsync(29_500));
        server.draft = theirs('Theirs again', 3);
        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        await act(() => vi.advanceTimersByTimeAsync(600));
        expect(screen.queryByRole('button', { name: /^Theirs again/ })).toBeNull();
        expect(await screen.findByRole('dialog', { name: 'Karim saved a newer draft' }, slow)).toBeTruthy();
    });

    it('saves before leaving, and asks only when that fails', { timeout: 20_000 }, async () => {
        let down = true;
        const server = api(editor, (url, init) => (down && url.endsWith('/content/home/draft') && init?.method === 'PUT' ? { status: 503 } : null));
        const { router } = renderApp('/store/home');
        await ready();
        fireEvent.click(screen.getByRole('button', { name: 'Hide Eid collection' }));
        fireEvent.click(screen.getByRole('link', { name: 'Back to online store' }));
        fireEvent.click(within(await screen.findByRole('dialog', { name: 'Leave without saving?' })).getByRole('button', { name: 'Stay' }));
        expect(router.state.location.pathname).toBe('/store/home');
        expect(screen.getByText(t('homeBuilder.editor.offline'))).toBeTruthy();

        down = false;
        fireEvent.click(screen.getByRole('link', { name: 'Back to online store' }));
        await waitFor(() => expect(router.state.location.pathname).toBe('/store/pages'));
        expect(server.saves).toHaveLength(1);
    });
});

describe('canvas', () => {
    const SHOP = 'https://shop.test';

    async function open(v?: number, start?: LayoutDraftState, extra?: Extra) {
        const server = api(editor, extra, start);
        const view = renderApp('/store/home');
        const frame = (await screen.findByTitle('Live preview of the draft homepage', {}, { timeout: 5000 })) as HTMLIFrameElement;
        const canvas = frame.contentWindow!;
        const sent = vi.spyOn(canvas, 'postMessage').mockImplementation(() => undefined);
        const say = (data: Record<string, unknown>, origin = SHOP, source: Window | null = canvas) =>
            act(() => {
                window.dispatchEvent(new MessageEvent('message', { data: { source: 'tm-home-builder', ...data }, origin, source }));
            });
        const messages = () => sent.mock.calls.map(([data, origin]) => ({ ...(data as Record<string, unknown>), origin: origin as unknown }));
        const of = (type: string) => messages().filter((m) => (m as Record<string, unknown>).type === type) as Array<Record<string, unknown>>;
        say({ type: 'ready', ...(v ? { v } : {}) });
        return { server, view, frame, sent, say, messages, of };
    }

    it('works with a storefront of the first protocol: select, labels and refresh only', { timeout: 20_000 }, async () => {
        const { frame, sent, say, messages, of } = await open();
        expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'labels', labels: { 'uuid-1': 'Hero banner · Eid collection', 'uuid-2': 'Product rail · Best sellers', 'uuid-3': 'FAQ · FAQ' }, origin: SHOP });
        expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'select', id: 'uuid-1', scroll: true, origin: SHOP });
        expect(of('view')).toEqual([]);
        expect(of('refresh')).toEqual([]);

        // A click from another origin, or another window, is ignored.
        say({ type: 'select', id: 'uuid-2' }, 'https://evil.test');
        say({ type: 'select', id: 'uuid-2' }, SHOP, window);
        expect(screen.getByLabelText('শিরোনাম (বাংলা)', { exact: false })).toBeTruthy(); // still the hero

        // A click on the canvas opens that section in the panel, without scrolling the canvas.
        sent.mockClear();
        say({ type: 'select', id: 'uuid-2' });
        const heading = await screen.findByLabelText('Heading (EN)');
        expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'select', id: 'uuid-2', scroll: false, origin: SHOP });

        // An autosave re-renders the frame in place: a refresh message, not a new iframe.
        sent.mockClear();
        fireEvent.change(heading, { target: { value: 'Eid best sellers' } });
        await waitFor(() => expect(of('refresh')).toEqual([{ source: 'tm-home-builder', type: 'refresh', rev: 1, pending: false, origin: SHOP }]));
        expect(screen.getByTitle('Live preview of the draft homepage')).toBe(frame);

        // Choosing a section in the list scrolls the canvas to it.
        sent.mockClear();
        fireEvent.click(screen.getByRole('button', { name: /^Eid collection/ }));
        await waitFor(() => expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'select', id: 'uuid-1', scroll: true, origin: SHOP }));
    });

    it('tells a page that reloaded itself how to draw the draft again', { timeout: 20_000 }, async () => {
        const { sent, say, of } = await open(2);
        sent.mockClear();
        say({ type: 'ready', v: 2 });
        expect(of('view').at(-1)).toMatchObject({ readOnly: false, order: ['uuid-1', 'uuid-2', 'uuid-3'] });
    });

    it('takes edits, moves and shortcuts from the canvas', { timeout: 20_000 }, async () => {
        const { server, say, of } = await open(2);
        expect(of('view').at(-1)).toMatchObject({ readOnly: false, problems: [], order: ['uuid-1', 'uuid-2', 'uuid-3'] });

        say({ type: 'change', id: 'uuid-1', path: 'slides.0.headline', before: 'Eid collection', value: 'Eid' });
        say({ type: 'change', id: 'uuid-1', path: 'slides.0.headline', before: 'Eid collection', value: 'Eid toys' });
        expect((screen.getByLabelText('Headline (EN)') as HTMLInputElement).value).toBe('Eid toys');
        say({ type: 'key', key: 'save' });
        await waitFor(() => expect(saved(server)[0]?.content.slides).toMatchObject([{ headline: 'Eid toys', headline_bn: 'ঈদ কালেকশন' }]));

        // One typing session is one step.
        say({ type: 'key', key: 'undo' });
        expect((screen.getByLabelText('Headline (EN)') as HTMLInputElement).value).toBe('Eid collection');

        say({ type: 'move', id: 'uuid-1', to: 3 });
        expect(of('view').at(-1)).toMatchObject({ order: ['uuid-2', 'uuid-3', 'uuid-1'] });
        say({ type: 'action', id: 'uuid-1', action: 'up' });
        expect(of('view').at(-1)).toMatchObject({ order: ['uuid-2', 'uuid-1', 'uuid-3'] });
        say({ type: 'action', id: 'uuid-2', action: 'down' });
        expect(of('view').at(-1)).toMatchObject({ order: ['uuid-1', 'uuid-2', 'uuid-3'] });
        say({ type: 'action', id: 'uuid-2', action: 'remove' });
        expect(of('view').at(-1)).toMatchObject({ order: ['uuid-1', 'uuid-3'] });
        // `insert` only answers a drop of ours.
        say({ type: 'insert', to: 0 });
        expect(of('view').at(-1)).toMatchObject({ order: ['uuid-1', 'uuid-3'] });
    });

    it('keeps a text that is too long, says so at its field, and still saves the other sections', { timeout: 20_000 }, async () => {
        const { server, say, of } = await open(2);
        const long = 'x'.repeat(130);
        say({ type: 'change', id: 'uuid-1', path: 'slides.0.headline', before: 'Eid collection', value: long });
        fireEvent.click(screen.getByRole('button', { name: 'Hide Best sellers' }));
        say({ type: 'key', key: 'save' });
        expect(await screen.findByText(t('homeBuilder.editor.held'))).toBeTruthy();
        expect(saved(server)[1]!.is_enabled).toBe(false);
        expect(saved(server)[0]!.content.slides).toMatchObject([{ headline: 'Eid collection' }]);
        // The page must not wait for a save that cannot come.
        expect(of('refresh').at(-1)).toMatchObject({ pending: false });

        const field = screen.getByLabelText<HTMLInputElement>('Headline (EN)');
        expect(field.value).toBe(long);
        expect(screen.getByText(t('homeBuilder.editor.tooLong', { over: 10, max: 120 }))).toBeTruthy();
        expect(localStorage.getItem(stored('draft')[0]!)).toContain(long);

        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
        expect(await screen.findByRole('heading', { name: '1 problem to fix' })).toBeTruthy();
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    describe('refresh', () => {
        /** Every save waits for the test, so changes can be made while one is on its way. */
        async function slowSaves() {
            const gate: Array<() => void> = [];
            const view = await open(2);
            const answer = globalThis.fetch;
            vi.stubGlobal('fetch', async (url: string, init?: RequestInit) => {
                const reply = await answer(url, init);
                if (init?.method === 'PUT') await new Promise<void>((resolve) => gate.push(resolve));
                return reply;
            });
            const type = (value: string) => view.say({ type: 'change', id: 'uuid-1', path: 'slides.0.headline', before: 'Eid collection', value });
            const save = async () => {
                const before = gate.length;
                view.say({ type: 'key', key: 'save' });
                await waitFor(() => expect(gate.length).toBeGreaterThan(before), slow);
            };
            const refreshes = () => view.of('refresh').map((m) => m.pending);
            return { ...view, gate, type, save, refreshes };
        }

        it('tells the page to wait while there is more to save, and that it came', { timeout: 20_000 }, async () => {
            const { gate, type, save, refreshes } = await slowSaves();
            type('Eid');
            await save();
            type('Eid toys');
            gate[0]!();
            await waitFor(() => expect(refreshes()).toEqual([true]));
            await waitFor(() => expect(gate).toHaveLength(2), slow);
            gate[1]!();
            await waitFor(() => expect(refreshes()).toEqual([true, false]));
        });

        it('tells the page when what it waits for is undone', { timeout: 20_000 }, async () => {
            const { gate, type, refreshes } = await slowSaves();
            fireEvent.click(screen.getByRole('button', { name: 'Hide Best sellers' }));
            // By autosave, which pauses before the next save.
            await waitFor(() => expect(gate).toHaveLength(1), slow);
            type('Eid toys');
            gate[0]!();
            await waitFor(() => expect(refreshes()).toEqual([true]));
            fireEvent.click(screen.getByRole('button', { name: 'Undo' }));
            await waitFor(() => expect(refreshes().at(-1)).toBe(false));
        });

        it('tells the page when what it waits for is held back', { timeout: 20_000 }, async () => {
            const { gate, type, refreshes } = await slowSaves();
            fireEvent.click(screen.getByRole('button', { name: 'Hide Best sellers' }));
            await waitFor(() => expect(gate).toHaveLength(1), slow);
            type('x'.repeat(130));
            gate[0]!();
            await waitFor(() => expect(refreshes()).toEqual([true]));
            await waitFor(() => expect(refreshes()).toEqual([true, false]), slow);
            expect(gate).toHaveLength(1);
        });

        it('tells the page when a refused save is taken back, or another draft is loaded', { timeout: 20_000 }, async () => {
            let reply: { status: number; body: unknown } | null = null;
            const { server, say, of } = await open(2, undefined, (url, init) => (url.endsWith('/draft') && init?.method === 'PUT' ? reply : null));
            const last = () => of('refresh').at(-1)?.pending;
            const type = (value: string) => say({ type: 'change', id: 'uuid-1', path: 'slides.0.headline', before: 'Eid collection', value });
            reply = { status: 422, body: { type: `${PROBLEMS}validation-error`, title: 'No', status: 422, errors: [{ field: 'blocks.0.content.slides.0.headline', message: 'Refused.' }] } };
            type('Eid toys');
            say({ type: 'key', key: 'save' });
            expect(await screen.findByText(t('homeBuilder.editor.invalid'))).toBeTruthy();
            fireEvent.click(screen.getByRole('button', { name: 'Undo' }));
            await waitFor(() => expect(last()).toBe(false));

            reply = null;
            const before = of('refresh').length;
            server.draft = draft({ lock_version: 2, saved_by: { id: 9, name: 'Karim' }, blocks: [{ ...blocks[0]!, label: 'Theirs' }] });
            type('Eid games');
            say({ type: 'key', key: 'save' });
            fireEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Load the saved version' }));
            await waitFor(() => expect(of('refresh').length).toBeGreaterThan(before));
            expect(last()).toBe(false);
        });

        it('draws the page again when typing is undone before any save', { timeout: 20_000 }, async () => {
            const { server, say, of } = await open(2);
            say({ type: 'change', id: 'uuid-1', path: 'slides.0.headline', before: 'Eid collection', value: 'Eid toys' });
            say({ type: 'key', key: 'undo' });
            await waitFor(() => expect(of('refresh')).toMatchObject([{ rev: 1, pending: false }]));
            say({ type: 'key', key: 'redo' });
            await waitFor(() => expect(of('refresh')).toHaveLength(2));
            expect(of('refresh')[1]).toMatchObject({ pending: true });
            await waitFor(() => expect(of('refresh').at(-1)).toMatchObject({ pending: false }), slow);
            expect(saved(server)[0]!.content.slides).toMatchObject([{ headline: 'Eid toys' }]);
        });
    });

    it('changes nothing when the text on the canvas is not the draft’s, and draws the page again', { timeout: 20_000 }, async () => {
        const { server, say, of } = await open(2);
        say({ type: 'change', id: 'uuid-2', path: 'title', before: 'Something else', value: 'x' });
        expect((await screen.findByLabelText('Heading (EN)')) as HTMLInputElement).toHaveProperty('value', 'Best sellers');
        expect(of('refresh')).toHaveLength(1);
        expect(screen.getByText('Draft · unpublished changes')).toBeTruthy();
        expect(server.puts).toBe(0);
    });

    it('scrolls to a new section once the canvas has drawn it', { timeout: 20_000 }, async () => {
        const { server, say, of } = await open(2);
        say({ type: 'action', id: 'uuid-2', action: 'duplicate' });
        say({ type: 'rendered', rev: 0 });
        expect(of('reveal')).toEqual([]);
        await waitFor(() => expect(of('refresh')).toHaveLength(1));
        say({ type: 'rendered', rev: 1 });
        expect(of('reveal')).toMatchObject([{ id: saved(server)[2]!.uuid }]);
        say({ type: 'rendered', rev: 1 });
        expect(of('reveal')).toHaveLength(1);
    });

    it('renews the preview access without reloading the canvas', { timeout: 20_000 }, async () => {
        let minted = 0;
        const { view, frame, of } = await open(2, undefined, (url) =>
            url.endsWith('/preview-token') ? { status: 200, body: { token: 't', expires_at: '2026-11-13T10:10:00Z', url: `${SHOP}/api/preview/home?token=t${++minted}&locale=en` } } : null,
        );
        expect(frame.getAttribute('src')).toContain('token=t1');
        await act(() => view.client.refetchQueries({ queryKey: ['content-layout', '/content/home', 'preview-token'] }));
        await waitFor(() => expect(document.querySelector('iframe[hidden]')?.getAttribute('src')).toContain('token=t2'));
        const renewal = document.querySelector('iframe[hidden]')!;
        expect(screen.getByTitle('Live preview of the draft homepage')).toBe(frame);
        expect(frame.getAttribute('src')).toContain('token=t1');
        fireEvent.load(renewal);
        expect(document.querySelector('iframe[hidden]')).toBeNull();
        expect(of('refresh')).toHaveLength(1);
        expect(screen.getByRole('link', { name: 'Preview' }).getAttribute('href')).toContain('token=t2');
    });
});
