import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import { I18nProvider } from '@/i18n/I18nProvider';
import type { InboxMessage } from '../api';
import type { SavedReply } from '../savedReplies/api';
import { MessageItem } from '../Thread';
import type { Broadcast, Reach, TestChat } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const manager: Me = { ...viewer, id: 2, name: 'Mominul Islam', roles: ['manager'], permissions: ['dashboard.view', 'inbox.view', 'inbox.reply', 'marketing.send_campaigns'] };

const reply = (id: number, name: string, shortcut: string, extra: Partial<SavedReply> = {}): SavedReply =>
    ({
        id,
        name,
        shortcut,
        folder: 'Offers',
        shared: true,
        mine: false,
        editable: true,
        archived: false,
        auto_send: false,
        triggers: { exact: [], words: [] },
        use_count: 0,
        last_used_at: null,
        updated_by: { id: 2, name: 'Mominul Islam' },
        updated_at: '2026-11-29T04:12:00Z',
        messages: [{ kind: 'text', body: 'আজ ফ্রি ডেলিভারি {customer_name}!', product: null }],
        ...extra,
    }) as SavedReply;

const replies = [reply(1, 'Free delivery hour', 'free-hour'), reply(2, 'My own', 'mine', { shared: false, mine: true })];

const stats = (over: Partial<Broadcast['stats']> = {}): Broadcast['stats'] => ({
    recipients: 0,
    queued: 0,
    sent: 0,
    skipped: 0,
    failed: 0,
    replied: 0,
    ordered: 0,
    skipped_by_reason: { not_customer: 0, opted_out: 0, automation_off: 0, recently_broadcast: 0, window_closed: 0, reply_not_ready: 0, cancelled: 0 },
    ...over,
});

const broadcast = (over: Partial<Broadcast> = {}): Broadcast => ({
    id: 7,
    name: 'Eid free delivery',
    status: 'draft',
    audience: { channels: ['whatsapp', 'messenger'], inbound_within_hours: 23, interests: [], bought_before: 'any', skip_recent_hours: 24 },
    saved_reply: { id: 1, name: 'Free delivery hour', shortcut: 'free-hour', usable: true },
    offer_note: null,
    offer_valid_until: null,
    tested_at: null,
    scheduled_at: null,
    started_at: null,
    finished_at: null,
    cancelled_at: null,
    stats: stats(),
    can_send: true,
    created_at: '2026-11-29T04:00:00Z',
    updated_at: '2026-11-29T04:00:00Z',
    ...over,
});

const reach: Reach = {
    count: 3,
    excluded: { not_customer: 1, opted_out: 1, automation_off: 0, recently_broadcast: 2 },
    sample: { conversation_id: 10, contact_name: 'Nusrat Jahan', channel: 'whatsapp' },
    preview: { text: 'আজ ফ্রি ডেলিভারি Nusrat!', products: [], missing: [], ready: true },
};

const chats: TestChat[] = [{ id: 44, contact_name: 'Shop phone', channel: 'whatsapp', last_inbound_at: '2026-11-29T09:00:00Z', window_closes_at: '2026-11-30T09:00:00Z' }];

type Call = { path: string; method: string; body: unknown; key: string | null };

function broadcastApi(me: Me, current: Broadcast = broadcast(), lists: Record<string, Broadcast[]> = {}) {
    const calls: Call[] = [];
    let state = current;
    const fetchMock = mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const parsed = new URL(url, 'http://x');
        const path = parsed.pathname.replace('/api/v1/admin', '');
        const body = init?.body ? (JSON.parse(String(init.body)) as unknown) : null;
        const headers = (init?.headers ?? {}) as Record<string, string>;
        calls.push({ path, method, body, key: headers['Idempotency-Key'] ?? null });
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/inbox/saved-replies') return { status: 200, body: { data: replies, meta: { can_manage_shared: true, can_create_own: true } } };
        if (path === '/inbox/broadcasts/reach') {
            const withReply = (body as { saved_reply_id: number | null }).saved_reply_id !== null;
            return { status: 200, body: { ...reach, preview: withReply ? reach.preview : null } };
        }
        if (path === '/inbox/broadcasts/test-chats') return { status: 200, body: { data: chats } };
        if (path === '/inbox/broadcasts' && method === 'GET') {
            const tab = parsed.searchParams.get('filter[status]') ?? 'drafts';
            return { status: 200, body: { data: lists[tab] ?? [], links: {}, meta: { per_page: 25, next_cursor: null, prev_cursor: null, can_send: me.permissions.includes('marketing.send_campaigns') } } };
        }
        if (path === '/inbox/broadcasts' && method === 'POST') {
            state = { ...state, ...(body as object), id: 7 } as Broadcast;
            return { status: 201, body: state };
        }
        if (path === '/inbox/broadcasts/7' && method === 'GET') return { status: 200, body: state };
        if (path === '/inbox/broadcasts/7/test') {
            state = { ...state, tested_at: '2026-11-29T04:30:00Z' };
            return { status: 200, body: state };
        }
        if (path === '/inbox/broadcasts/7/send') {
            state = { ...state, status: 'sending', started_at: '2026-11-29T04:40:00Z', stats: stats({ recipients: 3, queued: 3 }) };
            return { status: 200, body: state };
        }
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
    return { fetchMock, calls };
}

describe('Broadcasts list (F9)', () => {
    it('shows the title, the Meta-rule subtitle, the tabs and the sent counts', async () => {
        broadcastApi(manager, broadcast(), {
            drafts: [broadcast()],
            sent: [broadcast({ id: 8, name: 'Restock', status: 'sent', started_at: '2026-11-28T12:00:00Z', stats: stats({ sent: 40, skipped: 5, replied: 12, ordered: 3 }) })],
        });
        renderApp('/inbox/broadcasts');

        expect(await screen.findByRole('heading', { level: 1, name: 'Broadcasts' })).toBeTruthy();
        expect(screen.getByText(/Only people who messaged within the last 23 hours can receive it \(Meta’s rule\), and nothing goes out before a test lands on a chat of yours\./)).toBeTruthy();
        expect(await screen.findByRole('link', { name: 'New broadcast' })).toBeTruthy();
        expect(await screen.findByRole('link', { name: 'Eid free delivery' })).toBeTruthy();
        expect(screen.getByText('No test yet')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Sent' }));
        expect(await screen.findByText(/Sent 40 · Skipped 5 · Replied 12 · Ordered 3/)).toBeTruthy();
        expect(screen.getByText(/^Sent 28 Nov, 6:00 pm/)).toBeTruthy(); // Dhaka time
    });

    it('hides New broadcast without the campaign permission', async () => {
        broadcastApi({ ...manager, permissions: ['dashboard.view', 'inbox.view', 'inbox.reply'] });
        renderApp('/inbox/broadcasts');
        expect(await screen.findByText(/Sending one needs the campaign and inbox reply permissions\./)).toBeTruthy();
        expect(screen.queryByRole('link', { name: 'New broadcast' })).toBeNull();
    });
});

describe('Broadcast composer (F9)', () => {
    it('shows the three sections, the server’s live count and the filled-in preview, and saves the whole draft', async () => {
        const { calls } = broadcastApi(manager);
        renderApp('/inbox/broadcasts/new');

        for (const name of ['1 · Who', '2 · What they see', '3 · The offer (staff note)']) expect(await screen.findByRole('region', { name })).toBeTruthy();
        // Figma 750:69310: a big number, then the words.
        await waitFor(() => expect(screen.getByTestId('reach').textContent).toBe('3people would receive this right now'));
        expect(screen.getByText('WhatsApp charges per message beyond the free monthly allowance.')).toBeTruthy();
        expect(screen.getByText(/Left out: 1 not a customer · 1 replied STOP · 0 automatic messages off · 2 recently broadcast/)).toBeTruthy();

        const what = screen.getByRole('region', { name: '2 · What they see' });
        const select = (await within(what).findByLabelText('Saved reply')) as HTMLSelectElement;
        await waitFor(() => expect(select.options.length).toBe(2)); // shared replies only
        fireEvent.change(select, { target: { value: '1' } });
        // The preview sits in its own card on the right (Figma 750:69310).
        const phone = screen.getByRole('region', { name: 'Preview — the customer’s phone' });
        expect(await within(phone).findByText('আজ ফ্রি ডেলিভারি Nusrat!')).toBeTruthy();
        expect(within(phone).getByText('As Nusrat Jahan would see it')).toBeTruthy();

        const who = screen.getByRole('region', { name: '1 · Who' });
        fireEvent.change(within(who).getByLabelText(/^Name/), { target: { value: 'Eid free delivery' } });
        fireEvent.change(within(who).getByLabelText('Messaged us in the last'), { target: { value: '6' } });
        fireEvent.click(within(who).getByRole('button', { name: 'Hot' }));
        fireEvent.click(within(who).getByRole('button', { name: 'Yes' }));
        fireEvent.click(screen.getByRole('button', { name: 'Save draft' }));

        await waitFor(() => expect(calls.some((c) => c.path === '/inbox/broadcasts' && c.method === 'POST')).toBe(true));
        const saved = calls.find((c) => c.path === '/inbox/broadcasts' && c.method === 'POST');
        expect(saved?.body).toEqual({
            name: 'Eid free delivery',
            audience: { channels: ['whatsapp', 'messenger'], inbound_within_hours: 6, interests: ['hot'], bought_before: 'yes', skip_recent_hours: 24 },
            saved_reply_id: 1,
            offer_note: null,
            offer_valid_until: null,
        });
    });

    it('needs a test before Send now; the test and the send carry an Idempotency-Key', async () => {
        const { calls } = broadcastApi(manager);
        renderApp('/inbox/broadcasts/7');

        const send = await screen.findByRole('button', { name: 'Send now' });
        expect((send as HTMLButtonElement).disabled).toBe(true);
        expect(screen.getByText('Send a test first — Send now and Schedule unlock after it.')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Send a test' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Send to Shop phone' }));
        await waitFor(() => expect((screen.getByRole('button', { name: 'Send now' }) as HTMLButtonElement).disabled).toBe(false));
        const test = calls.find((c) => c.path === '/inbox/broadcasts/7/test');
        expect(test?.body).toEqual({ conversation_id: 44 });
        expect(test?.key).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Send now' }));
        const dialog = await screen.findByRole('dialog');
        expect(within(dialog).getByText(/3 people would receive it right now/)).toBeTruthy();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Send now' }));
        await waitFor(() => expect(calls.some((c) => c.path === '/inbox/broadcasts/7/send')).toBe(true));
        expect(calls.find((c) => c.path === '/inbox/broadcasts/7/send')?.key).toBeTruthy();
        expect(await screen.findByRole('region', { name: 'Results' })).toBeTruthy();
    });
});

describe('Thread bubble (F9)', () => {
    const message = (over: Partial<InboxMessage>): InboxMessage =>
        ({
            id: 1,
            direction: 'out',
            kind: 'text',
            body: 'আজ ফ্রি ডেলিভারি Nusrat!',
            author: 'broadcast',
            ai: null,
            auto: null,
            welcome: null,
            follow_up: null,
            broadcast: { id: 7, name: 'Eid free delivery', test: false },
            reason: null,
            until: null,
            system_event: null,
            assignee_name: null,
            actor: null,
            unsupported_type: null,
            template: null,
            tag: null,
            sender: null,
            delivery_status: 'sent',
            failure_code: null,
            failure_reason: null,
            at: '2026-11-29T07:00:00Z',
            read_at: null,
            ...over,
        }) as InboxMessage;

    it('names the broadcast in brand tones, and marks the test', () => {
        const show = (m: InboxMessage) =>
            render(
                <I18nProvider initialLocale="en">
                    <ul>
                        <MessageItem message={m} channel="whatsapp" />
                    </ul>
                </I18nProvider>,
            );
        show(message({}));
        expect(screen.getByText('📣 Broadcast · Eid free delivery · sent automatically')).toBeTruthy();
        expect(screen.getByText('আজ ফ্রি ডেলিভারি Nusrat!').closest('div')?.className).toContain('border-line-brand bg-brand-subtle');
        cleanup();

        show(message({ broadcast: { id: 7, name: 'Eid free delivery', test: true } }));
        expect(screen.getByText('📣 Broadcast test · Eid free delivery · sent automatically')).toBeTruthy();
    });
});
