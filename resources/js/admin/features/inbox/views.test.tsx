import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { Conversation, ConversationDetail } from './api';

/*
 * Inbox views, keyboard shortcuts and "Not a customer" (F5, docs/_design/10-inbox-free-replies.md).
 */

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const operator: Me = { ...viewer, id: 3, name: 'Rina Akter', roles: ['order_operator'], permissions: ['dashboard.view', 'inbox.view', 'inbox.reply'] };
const reader: Me = { ...viewer, id: 4, roles: ['custom'], permissions: ['dashboard.view', 'inbox.view'] };

const soon = new Date(Date.now() + 20 * 3600_000).toISOString();
const ago = (minutes: number) => new Date(Date.now() - minutes * 60_000).toISOString();

const row = (id: number, name: string, extra: Partial<Conversation> = {}): Conversation => ({
    id,
    channel: 'whatsapp',
    status: 'open',
    contact: { name, phone_masked: '018****3907', phone: null },
    customer_id: null,
    assignee: null,
    needs_human: true,
    unread_count: 0,
    last_message_at: ago(1),
    last_message_preview: 'Hello',
    last_message_direction: 'in',
    last_inbound_at: ago(1),
    not_customer: false,
    window: { applies: true, open: true, expires_at: soon },
    reply: { state: 'open', window_closes_at: soon },
    ai: { state: 'unavailable', mode: 'auto', paused_until: null, handover_reason: null, typing: false },
    visitor: null,
    ...extra,
});

// Waiting: longest wait first, as the server sorts it.
const oldest = row(1, 'Nusrat Jahan', { last_inbound_at: ago(2 * 1440 + 30), unread_count: 2 });
const middle = row(2, 'Shahriar Kabir', { last_inbound_at: ago(150) });
const recent = row(3, 'Farhana Yasmin', { last_inbound_at: ago(12) });
const counts = { waiting: 3, unread: 1, mine: 0, open: 5, done: 8, all: 13, needs_human: 3 };

type Reply = { status: number; body?: unknown };

function viewsApi(me: Me, state: { notCustomer?: boolean } = {}) {
    const details: Record<number, ConversationDetail> = Object.fromEntries([oldest, middle, recent].map((c) => [c.id, { ...c, customer: null }]));
    if (state.notCustomer) details[1] = { ...details[1]!, not_customer: true };
    return mockApi((url, init): Reply => {
        const method = init?.method ?? 'GET';
        const parsed = new URL(url, 'http://x');
        const path = parsed.pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/inbox/conversations') {
            const view = parsed.searchParams.get('filter[view]');
            const rows = view === 'waiting' ? [oldest, middle, recent] : view === 'unread' ? [oldest] : [];
            return { status: 200, body: { data: rows, links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 30, counts } } };
        }
        const m = /^\/inbox\/conversations\/(\d+)(?:\/([\w/-]+))?$/.exec(path);
        if (m) {
            const id = Number(m[1]);
            const current = details[id]!;
            if (!m[2]) return { status: 200, body: current };
            if (m[2] === 'messages') return { status: 200, body: { data: [], links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 50 } } };
            if (m[2] === 'read') return { status: 200, body: { ...current, unread_count: 0 } };
            if (m[2] === 'unread') return { status: 200, body: (details[id] = { ...current, unread_count: Math.max(1, current.unread_count) }) };
            if (m[2] === 'resolve') return { status: 200, body: (details[id] = { ...current, status: 'resolved', needs_human: false }) };
            if (m[2] === 'not-customer') return { status: 200, body: (details[id] = { ...current, not_customer: method === 'POST' }) };
            if (m[2] === 'saved-replies') return { status: 200, body: { data: [] } };
        }
        return { status: 404, body: { type: 'https://smartjunior.com.bd/problems/not-found', title: 'Not found', status: 404 } };
    });
}

const calls = (fetchMock: ReturnType<typeof mockApi>, method: string, fragment: string) =>
    fetchMock.mock.calls.filter(([u, init]) => (init?.method ?? 'GET') === method && String(u).includes(fragment));

const press = (key: string, target: Element | Document = document.body) => fireEvent.keyDown(target, { key });

async function openList() {
    const list = await screen.findByRole('region', { name: 'Conversations' });
    await within(list).findByText('Nusrat Jahan');
    return list;
}

describe('Inbox views', () => {
    it('shows the five tabs with their counts and opens on Waiting, longest wait first', async () => {
        const fetchMock = viewsApi(operator);
        renderApp('/inbox');
        const list = await openList();

        const tabs = within(list).getByRole('navigation', { name: 'Conversation views' });
        const names = within(tabs)
            .getAllByRole('button')
            .map((b) => b.textContent);
        expect(names).toEqual(['Waiting3', 'Unread1', 'Mine0', 'Open5', 'Done8']);
        expect(within(tabs).getByRole('button', { name: /Waiting/ }).getAttribute('aria-pressed')).toBe('true');
        expect(within(list).getByText('Longest wait first')).toBeTruthy();
        expect(calls(fetchMock, 'GET', 'filter%5Bview%5D=waiting').length).toBeGreaterThan(0);

        // Each row says how long the customer has waited, Western digits (rule 36).
        expect(within(list).getByText('Waiting 2d')).toBeTruthy();
        expect(within(list).getByText('Waiting 2h')).toBeTruthy();
        expect(within(list).getByText('Waiting 12m')).toBeTruthy();
        // The waiting chip replaces "Needs human" in this view.
        expect(within(list).queryByText('Needs human')).toBeNull();

        fireEvent.click(within(tabs).getByRole('button', { name: /Unread/ }));
        await waitFor(() => expect(calls(fetchMock, 'GET', 'filter%5Bview%5D=unread').length).toBeGreaterThan(0));
        await waitFor(() => expect(within(list).queryByText('Longest wait first')).toBeNull());
        expect(within(list).queryByText(/^Waiting \d/)).toBeNull();
    });

    it('shows the keyboard hint row and the shortcuts dialog', async () => {
        viewsApi(operator);
        renderApp('/inbox');
        const list = await openList();

        const hint = within(list).getByRole('note', { name: 'Keyboard shortcuts' });
        expect(hint.textContent).toBe('↑↓move·Enteropen·Edone·/search·?shortcuts');

        press('?');
        const dialog = await screen.findByRole('dialog', { name: 'Keyboard shortcuts' });
        const text = dialog.textContent ?? '';
        for (const line of ['Next conversation', 'Previous conversation', 'Open it', 'Mark done', 'Mark unread', 'Reply', 'Search', 'Back to the list', 'This list', 'Shortcuts are off while you type in a box.']) {
            expect(text).toContain(line);
        }
        expect(within(dialog).getAllByText('or')).toHaveLength(2); // J or ↓, K or ↑
        expect(document.activeElement).toBe(within(dialog).getByRole('button', { name: 'Close' }));

        // Shortcuts are off while it is open; Esc closes it.
        press('j', dialog);
        expect(document.querySelector('[data-highlighted]')).toBeNull();
        fireEvent.keyDown(dialog, { key: 'Escape' });
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());

        fireEvent.click(within(hint).getByRole('button', { name: /shortcuts/ }));
        expect(await screen.findByRole('dialog', { name: 'Keyboard shortcuts' })).toBeTruthy();
    });

    it('moves with J / K and the arrows, and opens the highlighted chat with Enter', async () => {
        const fetchMock = viewsApi(operator);
        const { router } = renderApp('/inbox');
        const list = await openList();
        const rowLink = (name: string) => within(list).getByText(name).closest('a')!;

        press('j');
        expect(rowLink('Nusrat Jahan').hasAttribute('data-highlighted')).toBe(true);
        expect(document.activeElement).toBe(rowLink('Nusrat Jahan'));
        press('ArrowDown');
        press('j');
        expect(rowLink('Farhana Yasmin').hasAttribute('data-highlighted')).toBe(true);
        press('j'); // stays on the last
        expect(rowLink('Farhana Yasmin').hasAttribute('data-highlighted')).toBe(true);
        press('k');
        press('ArrowUp');
        expect(rowLink('Nusrat Jahan').hasAttribute('data-highlighted')).toBe(true);
        press('ArrowDown');

        // Enter with focus off the row (the row link itself opens natively).
        (document.activeElement as HTMLElement).blur();
        press('Enter');
        await waitFor(() => expect(router.state.location.pathname).toBe('/inbox/2'));
        await screen.findByRole('region', { name: 'Messages with Shahriar Kabir' });
        expect(rowLink('Shahriar Kabir').getAttribute('aria-current')).toBe('page');
        expect(calls(fetchMock, 'GET', '/inbox/conversations/2').length).toBeGreaterThan(0);
    });

    it('is off while typing in a box, and / focuses the search', async () => {
        viewsApi(operator);
        renderApp('/inbox');
        const list = await openList();
        const search = within(list).getByRole('searchbox', { name: 'Name, phone or order no.' });

        press('/');
        expect(document.activeElement).toBe(search);
        press('j', search);
        press('?', search);
        expect(document.querySelector('[data-highlighted]')).toBeNull();
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('marks the open chat done with E and unread with U, and R focuses the reply box', async () => {
        const fetchMock = viewsApi(operator);
        renderApp('/inbox/1');
        await screen.findByRole('region', { name: 'Messages with Nusrat Jahan' });
        const box = await screen.findByRole('textbox', { name: 'Reply' });

        press('r');
        expect(document.activeElement).toBe(box);
        (box as HTMLTextAreaElement).blur();

        press('u');
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/unread')).toHaveLength(1));
        expect(await screen.findByText('Marked unread')).toBeTruthy();

        press('e');
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/resolve')).toHaveLength(1));
        expect(await screen.findByText('Conversation resolved')).toBeTruthy();
    });

    it('lets a reader mark unread but not mark done', async () => {
        const fetchMock = viewsApi(reader);
        renderApp('/inbox/1');
        await screen.findByRole('region', { name: 'Messages with Nusrat Jahan' });

        press('e');
        press('u');
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/unread')).toHaveLength(1));
        expect(calls(fetchMock, 'POST', '/resolve')).toHaveLength(0);

        fireEvent.click(screen.getByRole('button', { name: 'More' }));
        const menu = screen.getByRole('menu', { name: 'More' });
        expect(within(menu).getAllByRole('menuitem').map((i) => i.textContent)).toEqual(['Mark unread']);
    });
});

describe('Not a customer', () => {
    it('marks the chat from the More menu, shows the strip, and Undo reverses it', async () => {
        const fetchMock = viewsApi(operator);
        renderApp('/inbox/1');
        const thread = await screen.findByRole('region', { name: 'Messages with Nusrat Jahan' });

        fireEvent.click(within(thread).getByRole('button', { name: 'More' }));
        const menu = screen.getByRole('menu', { name: 'More' });
        expect(within(menu).getAllByRole('menuitem').map((i) => i.textContent)).toEqual(['Assign to me', 'Mark as not a customer', 'Mark unread']);
        fireEvent.click(within(menu).getByRole('menuitem', { name: 'Mark as not a customer' }));

        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/not-customer')).toHaveLength(1));
        expect(await screen.findByText('Marked as not a customer')).toBeTruthy();
        expect(await within(thread).findByText('No welcome, follow-ups or Waiting count for this chat.')).toBeTruthy();
        expect(within(thread).getByText('Not a customer')).toBeTruthy();

        fireEvent.click(within(thread).getByRole('button', { name: 'More' }));
        expect(within(screen.getByRole('menu', { name: 'More' })).getByRole('menuitem', { name: 'Mark as a customer' })).toBeTruthy();
        fireEvent.keyDown(screen.getByRole('menu', { name: 'More' }), { key: 'Escape' });

        fireEvent.click(within(thread).getByRole('button', { name: 'Undo' }));
        await waitFor(() => expect(calls(fetchMock, 'DELETE', '/inbox/conversations/1/not-customer')).toHaveLength(1));
        await waitFor(() => expect(within(thread).queryByText('No welcome, follow-ups or Waiting count for this chat.')).toBeNull());
    });

    it('shows the strip without Undo to a reader', async () => {
        viewsApi(reader, { notCustomer: true });
        renderApp('/inbox/1');
        const thread = await screen.findByRole('region', { name: 'Messages with Nusrat Jahan' });

        expect(await within(thread).findByText('No welcome, follow-ups or Waiting count for this chat.')).toBeTruthy();
        expect(within(thread).queryByRole('button', { name: 'Undo' })).toBeNull();
    });

    it('speaks Bangla', async () => {
        viewsApi(operator, { notCustomer: true });
        renderApp('/inbox/1', { locale: 'bn' });
        const list = await screen.findByRole('region', { name: 'কথোপকথন' });
        await within(list).findByText('Nusrat Jahan');
        expect(within(list).getByText('সবচেয়ে বেশি অপেক্ষা আগে')).toBeTruthy();
        expect(within(list).getByText('অপেক্ষা 2 দি')).toBeTruthy();
        expect(await screen.findByText('এই চ্যাটে স্বাগত মেসেজ, ফলো-আপ বা অপেক্ষার গণনা নেই।')).toBeTruthy();
    });
});
