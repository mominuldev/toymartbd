import { act, cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { CmsBlock, CmsHomeDraft } from './api';
import { blockSummary } from './summary';
import { translate } from '@/i18n/I18nProvider';

afterEach(() => {
    cleanup();
    localStorage.clear();
    vi.useRealTimers();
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

const draft = (patch: Partial<CmsHomeDraft> = {}): CmsHomeDraft => ({
    placement: 'home',
    blocks,
    live: { id: 4, version: 4, block_count: 3, published_at: '2026-11-01T06:00:00Z', published_by: { id: 1, name: 'Owner' }, restored_from_version: null, note: null, is_live: true },
    has_unpublished_changes: true,
    block_types: [],
    media: [],
    video_lengths: [],
    ...patch,
});

function api(me: Me, extra: (url: string, init?: RequestInit) => { status: number; body?: unknown } | null = () => null) {
    return mockApi((url, init) => {
        const custom = extra(url, init);
        if (custom) return custom;
        if (url.endsWith('/auth/me')) return { status: 200, body: me };
        if (url.endsWith('/content/home/preview-token')) return { status: 200, body: { token: 'home_draft.1.1.x', expires_at: '2026-11-13T10:10:00Z', url: 'https://shop.test/api/preview/home?token=t&locale=en' } };
        if (url.endsWith('/content/home')) return { status: 200, body: draft() };
        return { status: 404 };
    });
}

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
        expect(frame.getAttribute('src')).toBe('https://shop.test/api/preview/home?token=t&locale=en');
        // The settings panel opens on the first section, Figma's Content · Style · Visibility tabs.
        expect(screen.getByRole('tab', { name: 'Content' }).getAttribute('aria-selected')).toBe('true');
        expect(screen.getByLabelText('শিরোনাম (বাংলা)', { exact: false })).toBeTruthy();
    });

    it('reorders with the keyboard: Space lifts, arrow moves, Space drops and saves', { timeout: 20_000 }, async () => {
        const calls = api(editor, (url, init) => (url.endsWith('/content/home/order') && init?.method === 'PUT' ? { status: 200, body: draft({ blocks: [blocks[1]!, blocks[0]!, blocks[2]!] }) } : null));
        renderApp('/store/home');

        const handle = await screen.findByRole('button', { name: 'Reorder Best sellers' }, { timeout: 5000 });
        fireEvent.keyDown(handle, { key: ' ' });
        expect(await screen.findByText('Best sellers lifted, position 2 of 3.')).toBeTruthy();
        fireEvent.keyDown(handle, { key: 'ArrowUp' });
        expect(await screen.findByText('Best sellers moved to position 1 of 3.')).toBeTruthy();
        fireEvent.keyDown(handle, { key: ' ' });

        await waitFor(() => expect(calls.mock.calls.some(([url]) => String(url).endsWith('/content/home/order'))).toBe(true));
        const call = calls.mock.calls.find(([url]) => String(url).endsWith('/content/home/order'))!;
        expect(JSON.parse(String(call[1]!.body))).toEqual({ ids: [2, 1, 3] });
    });

    it('autosaves a content edit to the draft and reports server validation against the field', { timeout: 20_000 }, async () => {
        let attempts = 0;
        const calls = api(editor, (url, init) => {
            if (url.endsWith('/content/home/blocks/2') && init?.method === 'PATCH') {
                attempts += 1;
                return attempts === 1
                    ? { status: 422, body: { type: 'https://smartjunior.com.bd/problems/validation-error', title: 'Invalid', status: 422, errors: [{ field: 'content.title', message: 'The heading is required.' }] } }
                    : { status: 200, body: { ...blocks[1]!, content: { ...blocks[1]!.content, title: 'Eid best sellers' } } };
            }
            return null;
        });
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: /^Best sellers/ }, { timeout: 5000 }));
        const heading = await screen.findByLabelText('Heading (EN)');
        fireEvent.change(heading, { target: { value: '' } });
        expect(await screen.findByText('The heading is required.', {}, { timeout: 3000 })).toBeTruthy();

        fireEvent.change(heading, { target: { value: 'Eid best sellers' } });
        await waitFor(() => expect(attempts).toBe(2), { timeout: 3000 });
        const patch = calls.mock.calls.filter(([url, init]) => String(url).endsWith('/content/home/blocks/2') && init?.method === 'PATCH').pop()!;
        expect(JSON.parse(String(patch[1]!.body)).content.title).toBe('Eid best sellers');
        expect(await screen.findByText(/autosaved/)).toBeTruthy();
    });

    it('edits the hero side promo cards and parents row (Smart Junior hero)', { timeout: 20_000 }, async () => {
        const calls = api(editor, (url, init) => (url.endsWith('/content/home/blocks/1') && init?.method === 'PATCH' ? { status: 200, body: blocks[0]! } : null));
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: 'Add promo card' }, { timeout: 5000 }));
        fireEvent.change(await screen.findByLabelText('Heading (EN)'), { target: { value: 'Soft toys up to 40% off' } });
        fireEvent.change(screen.getByLabelText('Star rating (0–5)'), { target: { value: '4.9' } });

        await waitFor(
            () => {
                const patch = calls.mock.calls.filter(([url, init]) => String(url).endsWith('/content/home/blocks/1') && init?.method === 'PATCH').pop();
                const content = patch ? JSON.parse(String(patch[1]!.body)).content : null;
                expect(content?.promos).toEqual([expect.objectContaining({ title: 'Soft toys up to 40% off', tone: 'pink' })]);
                expect(content?.proof).toEqual(expect.objectContaining({ rating: 4.9 }));
            },
            { timeout: 4000 },
        );
        expect(screen.getByRole('button', { name: 'Add promo card' })).toHaveProperty('disabled', false);
    });

    it('edits the owner-typed figures of “Why Smart Junior” (34:5786)', { timeout: 20_000 }, async () => {
        const why = block(1, 'why_band', { title: 'Why us', eyebrow: null, body: null, stats: [], media_id: null, alt: null });
        const calls = api(editor, (url, init) => {
            if (url.endsWith('/content/home/blocks/1') && init?.method === 'PATCH') return { status: 200, body: why };
            if (url.endsWith('/content/home')) return { status: 200, body: draft({ blocks: [why] }) };
            return null;
        });
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: 'Add figure' }, { timeout: 5000 }));
        fireEvent.change(await screen.findByLabelText('Figure'), { target: { value: '50,000+' } });
        fireEvent.change(screen.getByLabelText('Caption (EN)'), { target: { value: 'happy families' } });

        await waitFor(
            () => {
                const patch = calls.mock.calls.filter(([url, init]) => String(url).endsWith('/content/home/blocks/1') && init?.method === 'PATCH').pop();
                expect(patch ? JSON.parse(String(patch[1]!.body)).content.stats : null).toEqual([{ value: '50,000+', label: 'happy families' }]);
            },
            { timeout: 4000 },
        );
    });

    it('edits a video reel: link, length, views caption and the section colour', { timeout: 20_000 }, async () => {
        const reel = block(2, 'video_reel', { title: 'Toys in action', eyebrow_tone: 'pink', band: 'purple', items: [] });
        const calls = api(editor, (url, init) => {
            if (url.endsWith('/content/home/blocks/2') && init?.method === 'PATCH') return { status: 200, body: reel };
            if (url.endsWith('/content/home')) return { status: 200, body: draft({ blocks: [reel] }) };
            return null;
        });
        renderApp('/store/home');

        fireEvent.click(await screen.findByRole('button', { name: 'Add video' }, { timeout: 5000 }));
        fireEvent.change(await screen.findByLabelText('Video link'), { target: { value: 'https://youtube.com/shorts/abc' } });
        fireEvent.change(screen.getByLabelText('Length'), { target: { value: '0:42' } });
        fireEvent.change(screen.getByLabelText('Views caption (EN)'), { target: { value: '12.4k views' } });

        await waitFor(
            () => {
                const patch = calls.mock.calls.filter(([url, init]) => String(url).endsWith('/content/home/blocks/2') && init?.method === 'PATCH').pop();
                const content = patch ? JSON.parse(String(patch[1]!.body)).content : null;
                expect(content?.items).toEqual([expect.objectContaining({ video_url: 'https://youtube.com/shorts/abc', duration: '0:42', views: '12.4k views', product_id: null })]);
                expect(content?.band).toBe('purple');
            },
            { timeout: 4000 },
        );
    });

    it('shows under each reel’s Length what was read from the video, and why when nothing was', { timeout: 20_000 }, async () => {
        const reel = block(1, 'video_reel', {
            title: 'Toys in action',
            items: [
                { title: 'Tower', video_url: 'https://www.youtube.com/shorts/Abc_def-123', media_id: null, duration: null },
                { title: 'Unboxing', video_url: 'https://www.facebook.com/reel/123', media_id: null, duration: null },
            ],
        });
        api(editor, (url) =>
            url.endsWith('/content/home')
                ? {
                      status: 200,
                      body: draft({
                          blocks: [reel],
                          video_lengths: [
                              { url: 'https://www.youtube.com/shorts/Abc_def-123', seconds: 42, status: 'found' },
                              { url: 'https://www.facebook.com/reel/123', seconds: null, status: 'unsupported' },
                          ],
                      }),
                  }
                : null,
        );
        renderApp('/store/home');

        expect(await screen.findByText(t('homeBuilder.f.durationAuto.found', { length: '0:42' }), {}, { timeout: 5000 })).toBeTruthy();
        expect(screen.getByText(t('homeBuilder.f.durationAuto.unsupported'))).toBeTruthy();
    });

    it('summarises the Smart Junior sections', () => {
        expect(blockSummary(block(1, 'age_tiles', { title: 'Age', cards: [{ title: '0–2' }, { title: '2–4' }] }), t, 'en')).toBe('2 photo cards');
        expect(blockSummary(block(1, 'age_tiles', { title: 'Age', cards: [] }), t, 'en')).toBe('7 age bands, live counts');
        expect(blockSummary(block(1, 'promo_banners', { items: [{ title: 'Gifts' }] }), t, 'en')).toBe('1 banners');
        expect(blockSummary(block(1, 'video_reel', { title: 'Reel', items: [{}, {}, {}] }), t, 'en')).toBe('3 videos');
    });

    it('is a live editor: canvas clicks select a section, autosaves refresh the frame in place', { timeout: 20_000 }, async () => {
        api(editor, (url, init) => (url.endsWith('/content/home/blocks/2') && init?.method === 'PATCH' ? { status: 200, body: { ...blocks[1]!, content: { ...blocks[1]!.content, title: 'Eid best sellers' } } } : null));
        renderApp('/store/home');

        const frame = (await screen.findByTitle('Live preview of the draft homepage', {}, { timeout: 5000 })) as HTMLIFrameElement;
        const canvas = frame.contentWindow!;
        const sent = vi.spyOn(canvas, 'postMessage').mockImplementation(() => undefined);
        const fromCanvas = (data: unknown, origin = 'https://shop.test', source: Window | null = canvas) =>
            act(() => {
                window.dispatchEvent(new MessageEvent('message', { data, origin, source }));
            });
        const messages = () => sent.mock.calls.map(([data, origin]) => ({ ...(data as Record<string, unknown>), origin }));

        // The frame's bridge reports ready: it gets the section names and the current selection.
        fromCanvas({ source: 'tm-home-builder', type: 'ready' });
        expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'labels', labels: { 'uuid-1': 'Hero banner · Eid collection', 'uuid-2': 'Product rail · Best sellers', 'uuid-3': 'FAQ · FAQ' }, origin: 'https://shop.test' });
        expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'select', id: 'uuid-1', scroll: true, origin: 'https://shop.test' });

        // A click from another origin, or another window, is ignored.
        fromCanvas({ source: 'tm-home-builder', type: 'select', id: 'uuid-2' }, 'https://evil.test');
        fromCanvas({ source: 'tm-home-builder', type: 'select', id: 'uuid-2' }, 'https://shop.test', window);
        expect(screen.getByLabelText('শিরোনাম (বাংলা)', { exact: false })).toBeTruthy(); // still the hero

        // A click on the canvas opens that section in the panel, without scrolling the canvas.
        sent.mockClear();
        fromCanvas({ source: 'tm-home-builder', type: 'select', id: 'uuid-2' });
        const heading = await screen.findByLabelText('Heading (EN)');
        expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'select', id: 'uuid-2', scroll: false, origin: 'https://shop.test' });

        // An autosave re-renders the frame in place: a refresh message, not a new iframe.
        sent.mockClear();
        fireEvent.change(heading, { target: { value: 'Eid best sellers' } });
        await waitFor(() => expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'refresh', origin: 'https://shop.test' }), { timeout: 3000 });
        expect(screen.getByTitle('Live preview of the draft homepage')).toBe(frame);

        // Choosing a section in the list scrolls the canvas to it.
        sent.mockClear();
        fireEvent.click(screen.getByRole('button', { name: /^Eid collection/ }));
        await waitFor(() => expect(messages()).toContainEqual({ source: 'tm-home-builder', type: 'select', id: 'uuid-1', scroll: true, origin: 'https://shop.test' }));
    });

    it('adds a section below the selected one and publishes', { timeout: 20_000 }, async () => {
        const calls = api(editor, (url, init) => {
            if (url.endsWith('/content/home/blocks') && init?.method === 'POST') return { status: 201, body: block(9, 'testimonials', { title: 'What parents say', limit: 6 }) };
            if (url.endsWith('/content/home/publish')) return { status: 201, body: { ...draft().live, version: 5 } };
            return null;
        });
        renderApp('/store/home');

        await screen.findByRole('list', { name: 'Sections · 3' }, { timeout: 5000 });
        fireEvent.click(screen.getByRole('button', { name: 'Add Testimonials' }));
        await waitFor(() => expect(calls.mock.calls.some(([url, init]) => String(url).endsWith('/content/home/blocks') && init?.method === 'POST')).toBe(true));
        const post = calls.mock.calls.find(([url, init]) => String(url).endsWith('/content/home/blocks') && init?.method === 'POST')!;
        expect(JSON.parse(String(post[1]!.body))).toEqual({ type: 'testimonials', position: 1 });

        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
        expect(await screen.findByText('Published version 5. The storefront home is refreshing.')).toBeTruthy();
    });

    it('is read-only without content.manage', { timeout: 20_000 }, async () => {
        api(reader);
        renderApp('/store/home');

        expect(await screen.findByText('You can view the homepage but not change it.', {}, { timeout: 5000 })).toBeTruthy();
        expect(screen.queryByText('Add section')).toBeNull();
        expect((screen.getByRole('button', { name: 'Publish' }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByLabelText('Headline (EN)') as HTMLInputElement).disabled).toBe(true);
        expect((screen.getByRole('button', { name: 'Reorder Eid collection' }) as HTMLButtonElement).disabled).toBe(true);
    });

    it('summarises schedules in Dhaka time', () => {
        const now = Date.parse('2026-06-20T00:00:00Z');
        expect(blockSummary(block(1, 'faq', { items: [{}, {}] }, { starts_at: '2026-06-24T18:00:00Z' }), t, 'en', now)).toBe('2 items · scheduled 25 Jun');
        expect(blockSummary(block(1, 'faq', { items: [{}] }, { ends_at: '2026-06-01T00:00:00Z' }), t, 'en', now)).toBe('1 items · ended 01 Jun');
        expect(blockSummary(block(1, 'hero', { slides: [{}] }, { is_enabled: false }), t, 'en', now)).toBe('1 slides · Hidden');
        act(() => undefined);
    });
});
