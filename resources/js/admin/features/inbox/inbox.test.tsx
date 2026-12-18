import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { Conversation, ConversationDetail, InboxMessage, InboxTemplate } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const operator: Me = {
    ...viewer,
    id: 3,
    name: 'Rina Akter',
    roles: ['order_operator'],
    permissions: ['dashboard.view', 'inbox.view', 'inbox.reply', 'customers.view', 'customers.view_pii', 'orders.create', 'risk.view', 'catalog.view'],
};
const reader: Me = { ...viewer, id: 4, roles: ['custom'], permissions: ['dashboard.view', 'inbox.view'] };

const soon = new Date(Date.now() + 20 * 3600_000).toISOString();
const ago = (minutes: number) => new Date(Date.now() - minutes * 60_000).toISOString();

const nusrat: Conversation = {
    id: 1,
    channel: 'whatsapp',
    status: 'open',
    contact: { name: 'Nusrat Jahan', phone_masked: '018****3907', phone: '+8801841523907' },
    customer_id: 11,
    assignee: null,
    needs_human: true,
    unread_count: 3,
    last_message_at: ago(2),
    last_message_preview: 'আমার পার্সেল কোথায়? অর্ডার TMB-26-00121',
    last_message_direction: 'in',
    window: { applies: true, open: true, expires_at: soon },
    reply: { state: 'open', window_closes_at: soon },
    ai: { state: 'unavailable', mode: 'auto', paused_until: null, handover_reason: null, typing: false },
    visitor: null,
};
const shahriar: Conversation = {
    ...nusrat,
    id: 2,
    channel: 'messenger',
    contact: { name: 'Shahriar Kabir', phone_masked: null, phone: null },
    customer_id: null,
    needs_human: false,
    unread_count: 0,
    last_message_at: ago(12),
    last_message_preview: 'Can you deliver tonight in Bashundhara?',
};
const farhana: Conversation = { ...nusrat, id: 3, channel: 'live_chat', status: 'resolved', needs_human: false, unread_count: 0, contact: { name: 'Farhana Yasmin', phone_masked: null, phone: null }, last_message_at: ago(60), last_message_preview: 'Thanks! Received the doll set' };

const detail = (c: Conversation, extra: Partial<ConversationDetail> = {}): ConversationDetail => ({
    ...c,
    customer:
        c.customer_id === null
            ? null
            : {
                  id: c.customer_id,
                  name: 'Nusrat Jahan',
                  orders_count: 2,
                  delivered_orders_count: 1,
                  lifetime_value: '2180.00',
                  preferred_language: 'bn',
                  risk: { score: 23, level: 'low', source: 'ours', computed_at: ago(60) },
                  last_order: { id: 121, number: 'TMB-26-00121', status: 'returned', grand_total: '2280.00', placed_at: ago(9000), items_summary: 'Baby Activity Gym Mat × 1', items_count: 1 },
              },
    ...extra,
});

const msg = (m: Partial<InboxMessage> & Pick<InboxMessage, 'id'>): InboxMessage => ({
    direction: 'in',
    attachment: null,
    author: 'customer',
    ai: null,
    auto: null,
    welcome: null,
    follow_up: null,
    broadcast: null,
    reason: null,
    until: null,
    kind: 'text',
    body: null,
    system_event: null,
    assignee_name: null,
    actor: null,
    unsupported_type: null,
    template: null,
    tag: null,
    sender: null,
    delivery_status: null,
    failure_code: null,
    failure_reason: null,
    at: ago(5),
    read_at: null,
    ...m,
});

// Newest first, as the API pages them.
const thread: InboxMessage[] = [
    msg({ id: 14, direction: 'out', body: 'Apa, ami Rina. Apnar order ta abar pathate pari.', sender: { id: 3, name: 'Rina Akter' }, delivery_status: 'read' }),
    msg({ id: 13, direction: 'out', kind: 'note', body: 'Customer refused at door on 06 Nov.', sender: { id: 3, name: 'Rina Akter' } }),
    msg({ id: 12, direction: 'out', kind: 'system', system_event: 'assigned', assignee_name: 'Rina Akter', actor: 'Mominul Islam' }),
    msg({ id: 11, body: 'আমার পার্সেল কোথায়? অর্ডার TMB-26-00121' }),
];

type Reply = { status: number; body?: unknown };

function inboxApi(me: Me, overrides: Partial<Record<string, Reply | ((init?: RequestInit, url?: string) => Reply)>> = {}) {
    const details: Record<number, ConversationDetail> = { 1: detail(nusrat), 2: detail(shahriar), 3: detail(farhana) };
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const parsed = new URL(url, 'http://x');
        const path = parsed.pathname.replace('/api/v1/admin', '');
        const override = overrides[`${method} ${path}`];
        if (override) return typeof override === 'function' ? override(init, url) : override;
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/inbox/conversations') {
            const view = parsed.searchParams.get('filter[view]');
            const byView: Record<string, Conversation[]> = { waiting: [nusrat], unread: [nusrat], mine: [], open: [nusrat, shahriar], done: [farhana] };
            const rows = byView[view ?? ''] ?? [nusrat, shahriar, farhana];
            const counts = { waiting: 1, unread: 1, mine: 0, open: 2, done: 1, all: 3, needs_human: 1 };
            return { status: 200, body: { data: rows, links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 30, counts } } };
        }
        const m = /^\/inbox\/conversations\/(\d+)(?:\/(\w[\w-]*))?$/.exec(path);
        if (m) {
            const id = Number(m[1]);
            if (!m[2]) return { status: 200, body: details[id] };
            if (m[2] === 'messages' && method === 'GET') return { status: 200, body: { data: id === 1 ? thread : [], links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 50 } } };
            if (m[2] === 'read') return { status: 200, body: { ...details[id], unread_count: 0 } };
            if (m[2] === 'messages') return { status: 202, body: msg({ id: 99, direction: 'out', body: JSON.parse(String(init?.body)).body, delivery_status: 'queued' }) };
            if (m[2] === 'notes') return { status: 201, body: msg({ id: 98, direction: 'out', kind: 'note', body: JSON.parse(String(init?.body)).body }) };
            if (m[2] === 'assign') return { status: 200, body: { ...details[id], assignee: { id: me.id, name: me.name } } };
            if (m[2] === 'resolve') return { status: 200, body: { ...details[id], status: 'resolved' } };
            if (m[2] === 'quick-replies') return { status: 202, body: msg({ id: 97, direction: 'out', body: 'x', delivery_status: 'queued' }) };
        }
        if (path === '/inbox/assignees') return { status: 200, body: { data: [{ id: 3, name: 'Rina Akter' }] } };
        if (path === '/products') return { status: 200, body: { data: [{ id: 5, name: 'Baby Activity Gym Mat', name_bn: null, image_url: null }] } };
        return { status: 404, body: { type: 'https://smartjunior.com.bd/problems/not-found', title: 'Not found', status: 404 } };
    });
}

const calls = (fetchMock: ReturnType<typeof mockApi>, method: string, fragment: string) =>
    fetchMock.mock.calls.filter(([u, init]) => (init?.method ?? 'GET') === method && String(u).includes(fragment));

describe('Inbox list', () => {
    it('opens on Waiting, and lists each tab with its count, channel chips, needs-human and unread', async () => {
        inboxApi(operator);
        renderApp('/inbox');

        const list = await screen.findByRole('region', { name: 'Conversations' });
        await within(list).findByText('Nusrat Jahan');
        const tabs = within(list).getByRole('navigation', { name: 'Conversation views' });
        expect(within(tabs).getByRole('button', { name: /Waiting\s*1/ }).getAttribute('aria-pressed')).toBe('true');
        expect(within(list).getByText('Longest wait first')).toBeTruthy();
        expect(within(list).queryByText('Shahriar Kabir')).toBeNull();
        expect(within(list).getByText('3 unread')).toBeTruthy();
        expect(within(list).getByText('আমার পার্সেল কোথায়? অর্ডার TMB-26-00121').getAttribute('lang')).toBe('bn');
        // No AI tab: the owner has not chosen an AI provider.
        expect(within(tabs).queryByRole('button', { name: /AI/ })).toBeNull();
        expect(screen.getByText('Pick a conversation')).toBeTruthy();

        fireEvent.click(within(tabs).getByRole('button', { name: /Open\s*2/ }));
        await within(list).findByText('Shahriar Kabir');
        expect(within(list).getAllByText('WhatsApp').length).toBeGreaterThan(0);
        expect(within(list).getByText('Messenger')).toBeTruthy();
        expect(within(list).getAllByText('Needs human')).toHaveLength(1); // the chip; Waiting replaced the tab
        expect(within(list).queryByText('Longest wait first')).toBeNull();

        fireEvent.click(within(tabs).getByRole('button', { name: /Done\s*1/ }));
        await within(list).findByText('Farhana Yasmin');
        expect(within(list).getByText('Live chat')).toBeTruthy();
        expect(within(list).getByText('Resolved')).toBeTruthy();
    });

    it('sends the tab and filters to the server allowlist', async () => {
        const fetchMock = inboxApi(operator);
        renderApp('/inbox');

        const list = await screen.findByRole('region', { name: 'Conversations' });
        await waitFor(() => expect(calls(fetchMock, 'GET', 'filter%5Bview%5D=waiting').length).toBeGreaterThan(0));
        fireEvent.click(await within(list).findByRole('button', { name: /Mine/ }));
        await waitFor(() => expect(calls(fetchMock, 'GET', 'filter%5Bview%5D=mine').length).toBeGreaterThan(0));

        fireEvent.click(within(list).getByRole('button', { name: 'Filter conversations' }));
        fireEvent.change(within(list).getByLabelText('Channel'), { target: { value: 'messenger' } });
        await waitFor(() => expect(calls(fetchMock, 'GET', 'filter%5Bchannel%5D=messenger').length).toBeGreaterThan(0));
    });
});

describe('Inbox thread', () => {
    it('shows bubbles, the internal note, a system line and delivery status, and marks it read', async () => {
        const fetchMock = inboxApi(operator);
        renderApp('/inbox/1');

        const thread = await screen.findByRole('region', { name: 'Messages with Nusrat Jahan' });
        expect(within(thread).getByText('01841 523 907', { exact: false })).toBeTruthy();
        expect((await within(thread).findByText('আমার পার্সেল কোথায়? অর্ডার TMB-26-00121')).getAttribute('lang')).toBe('bn');
        expect(within(thread).getByText('Customer refused at door on 06 Nov.').closest('[data-kind="note"]')).toBeTruthy();
        expect(within(thread).getByText(/not visible to customer/)).toBeTruthy();
        expect(within(thread).getByText('Mominul Islam assigned this conversation to Rina Akter')).toBeTruthy();
        expect(within(thread).getByText('· seen')).toBeTruthy();
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/read')).toHaveLength(1));
    });

    it('shows the masked phone when the API sends no full number', async () => {
        inboxApi(operator, { 'GET /inbox/conversations/1': { status: 200, body: detail({ ...nusrat, unread_count: 0, contact: { ...nusrat.contact, phone: null } }) } });
        renderApp('/inbox/1');

        const thread = await screen.findByRole('region', { name: 'Messages with Nusrat Jahan' });
        expect(within(thread).getByText('018****3907', { exact: false })).toBeTruthy();
        expect(within(thread).queryByText('01841 523 907', { exact: false })).toBeNull();
    });

    it('assigns to me and resolves', async () => {
        const fetchMock = inboxApi(operator);
        renderApp('/inbox/1');

        fireEvent.click(await screen.findByRole('button', { name: 'Assign to me' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/assign')).toHaveLength(1));
        expect(JSON.parse(String(calls(fetchMock, 'POST', '/assign')[0]![1]!.body))).toEqual({ user_id: 3 });

        fireEvent.click(screen.getByRole('button', { name: 'Resolve' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/resolve')).toHaveLength(1));
    });
});

describe('Inbox AI auto-reply', () => {
    const aiOn = (extra: Partial<ConversationDetail['ai']> = {}) => detail({ ...nusrat, unread_count: 0, ai: { state: 'active', mode: 'auto', paused_until: null, handover_reason: null, typing: false, ...extra } });
    const aiThread: InboxMessage[] = [
        msg({ id: 22, direction: 'out', author: 'ai', ai: { confidence: 91, holding: false }, body: 'জি, সিলেটে ডেলিভারি হয়।', delivery_status: 'queued' }),
        msg({ id: 21, direction: 'out', author: 'ai', ai: { confidence: 88, holding: false }, body: 'হ্যালো! কীভাবে সাহায্য করতে পারি?', delivery_status: 'read' }),
        msg({ id: 20, kind: 'system', direction: 'out', author: 'system', system_event: 'ai_paused', actor: 'Rina Akter', until: soon }),
        msg({ id: 19, body: 'সিলেটে ডেলিভারি হয়?' }),
    ];

    it('marks AI replies for staff, shows the typing bubble for a queued one, and the AI controls', async () => {
        const fetchMock = inboxApi(operator, {
            'GET /inbox/conversations/1': { status: 200, body: aiOn({ typing: true }) },
            'GET /inbox/conversations/1/messages': { status: 200, body: { data: aiThread, links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 50 } } },
            'POST /inbox/conversations/1/ai/take-over': { status: 200, body: aiOn({ state: 'handed_over', handover_reason: 'taken_over' }) },
        });
        renderApp('/inbox/1');

        const thread = await screen.findByRole('region', { name: 'Messages with Nusrat Jahan' });
        expect(await within(thread).findByText('AI on')).toBeTruthy();
        // The queued AI reply is a typing bubble — its text is not shown until it is sent.
        expect(within(thread).getByRole('status', { name: 'AI is typing…' })).toBeTruthy();
        expect(within(thread).queryByText('জি, সিলেটে ডেলিভারি হয়।')).toBeNull();
        expect(within(thread).getByText(/sent automatically/).textContent).toContain('88% sure');
        expect(within(thread).getByText(/AI paused — Rina Akter replied/)).toBeTruthy();

        fireEvent.click(within(thread).getByRole('button', { name: 'Take over' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/ai/take-over')).toHaveLength(1));
    });

    it('hands a paused chat back, and turns a switched-off chat on', async () => {
        const fetchMock = inboxApi(operator, { 'GET /inbox/conversations/1': { status: 200, body: aiOn({ state: 'paused', paused_until: soon }) } });
        renderApp('/inbox/1');
        fireEvent.click(await screen.findByRole('button', { name: 'Hand back to AI' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/ai/hand-back')).toHaveLength(1));
        cleanup();

        const second = inboxApi(operator, { 'GET /inbox/conversations/1': { status: 200, body: aiOn({ state: 'off', mode: 'off' }) } });
        renderApp('/inbox/1');
        fireEvent.click(await screen.findByRole('button', { name: 'Turn on AI' }));
        await waitFor(() => expect(calls(second, 'POST', '/inbox/conversations/1/ai')).toHaveLength(1));
        expect(JSON.parse(String(calls(second, 'POST', '/inbox/conversations/1/ai')[0]![1]!.body))).toEqual({ mode: 'auto' });
    });

    it('shows the handover banner with the reason', async () => {
        inboxApi(operator, { 'GET /inbox/conversations/1': { status: 200, body: aiOn({ state: 'handed_over', handover_reason: 'asks_for_person' }) } });
        renderApp('/inbox/1');
        expect(await screen.findByText('The AI handed this chat to your team')).toBeTruthy();
        expect(screen.getByText(/customer asked for a person/)).toBeTruthy();
    });
});

describe('Inbox composer', () => {
    it('sends a reply in Reply mode and a note in Internal note mode', async () => {
        const fetchMock = inboxApi(operator);
        renderApp('/inbox/1');

        const box = await screen.findByRole('textbox', { name: 'Reply' });
        expect(screen.getByText(/WhatsApp 24-hour window open · closes/)).toBeTruthy();
        fireEvent.change(box, { target: { value: 'Delivery charge ৳130 lagbe.' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/messages')).toHaveLength(1));
        expect(JSON.parse(String(calls(fetchMock, 'POST', '/messages')[0]![1]!.body))).toEqual({ body: 'Delivery charge ৳130 lagbe.' });

        fireEvent.click(screen.getByRole('radio', { name: 'Internal note' }));
        const note = screen.getByRole('textbox', { name: 'Internal note' });
        fireEvent.change(note, { target: { value: 'Ask for ৳300 advance' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add note' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/notes')).toHaveLength(1));
        expect(calls(fetchMock, 'POST', '/inbox/conversations/1/messages')).toHaveLength(1);
    });

    it('replaces the reply box with the template panel after the WhatsApp window, but still allows a note', async () => {
        inboxApi(operator, { 'GET /inbox/conversations/1': { status: 200, body: detail({ ...nusrat, unread_count: 0, window: { applies: true, open: false, expires_at: ago(60) }, reply: { state: 'template_only', window_closes_at: ago(60) } }) } });
        renderApp('/inbox/1');

        expect(await screen.findByRole('heading', { name: 'Send a template' })).toBeTruthy();
        expect(screen.getByText(/The 24-hour window closed/)).toBeTruthy();
        expect(screen.queryByRole('textbox', { name: 'Reply' })).toBeNull();
        expect(screen.getByRole('button', { name: /Send product card/ })).toHaveProperty('disabled', true);

        fireEvent.click(screen.getByRole('radio', { name: 'Internal note' }));
        expect(screen.getByRole('textbox', { name: 'Internal note' })).toHaveProperty('disabled', false);
        expect(screen.queryByRole('heading', { name: 'Send a template' })).toBeNull();
    });

    it('shows no composer to someone who can only read', async () => {
        inboxApi(reader);
        renderApp('/inbox/1');

        expect(await screen.findByText('You can read this conversation but not reply.')).toBeTruthy();
        expect(screen.queryByRole('textbox', { name: 'Reply' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Assign to me' })).toBeNull();
    });
});

describe('Inbox customer panel', () => {
    it('shows server figures with the risk labelled as ours, and the last order', async () => {
        inboxApi(operator);
        renderApp('/inbox/1');

        const panel = await screen.findByRole('complementary', { name: 'Customer' });
        expect(within(panel).getByText('2 · 1 delivered')).toBeTruthy();
        expect(within(panel).getByText('Risk (ours)')).toBeTruthy();
        expect(within(panel).getByText('Low 23')).toBeTruthy();
        expect(within(panel).getByText('2,180')).toBeTruthy();
        expect(within(panel).getByText('Returned')).toBeTruthy();
        expect(within(panel).getByText('Baby Activity Gym Mat × 1')).toBeTruthy();
    });

    it('disables bKash with its reason, links Create order, and sends a product card and tracking link', async () => {
        const fetchMock = inboxApi(operator);
        renderApp('/inbox/1');

        const panel = await screen.findByRole('complementary', { name: 'Customer' });
        expect(within(panel).getByRole('button', { name: /Send bKash payment link/ })).toHaveProperty('disabled', true);
        expect(within(panel).getByText('No payment gateway is connected yet.')).toBeTruthy();
        expect(within(panel).getByRole('link', { name: /Create order from chat/ }).getAttribute('href')).toBe('/orders/new?source=whatsapp&customer_id=11');

        fireEvent.click(within(panel).getByRole('button', { name: /Share tracking link/ }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/quick-replies')).toHaveLength(1));
        expect(JSON.parse(String(calls(fetchMock, 'POST', '/quick-replies')[0]![1]!.body))).toEqual({ kind: 'tracking_link', target_id: 121 });

        fireEvent.click(within(panel).getByRole('button', { name: /Send product card/ }));
        fireEvent.click(await within(panel).findByRole('button', { name: 'Send Baby Activity Gym Mat' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/quick-replies')).toHaveLength(2));
        expect(JSON.parse(String(calls(fetchMock, 'POST', '/quick-replies')[1]![1]!.body))).toEqual({ kind: 'product_card', target_id: 5 });
    });

    it('explains a Messenger conversation with no linked customer and disables tracking', async () => {
        inboxApi(operator);
        renderApp('/inbox/2');

        const panel = await screen.findByRole('complementary', { name: 'Customer' });
        expect(within(panel).getByText(/Messenger does not share a phone number/)).toBeTruthy();
        expect(within(panel).getByRole('button', { name: /Share tracking link/ })).toHaveProperty('disabled', true);
    });

    it('links a Messenger chat to a customer by phone, and passes the chat to Create order', async () => {
        const fetchMock = inboxApi(operator, {
            'POST /inbox/conversations/2/customer': (init) =>
                JSON.parse(String(init?.body)).phone === '01712345678'
                    ? { status: 200, body: detail({ ...shahriar, customer_id: 11 }) }
                    : { status: 422, body: { type: 'x', title: 'Unprocessable', status: 422, errors: [{ field: 'phone', message: 'No customer has this phone number.' }] } },
        });
        renderApp('/inbox/2');

        const panel = await screen.findByRole('complementary', { name: 'Customer' });
        expect(within(panel).getByRole('link', { name: /Create order from chat/ }).getAttribute('href')).toBe('/orders/new?source=facebook&conversation_id=2');

        const phone = within(panel).getByLabelText('Customer phone');
        fireEvent.change(phone, { target: { value: '01811111111' } });
        fireEvent.click(within(panel).getByRole('button', { name: 'Link' }));
        expect(await within(panel).findByText('No customer has this phone number.')).toBeTruthy();

        fireEvent.change(phone, { target: { value: '01712345678' } });
        fireEvent.click(within(panel).getByRole('button', { name: 'Link' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/2/customer')).toHaveLength(2));
        expect(JSON.parse(String(calls(fetchMock, 'POST', '/inbox/conversations/2/customer')[1]![1]!.body))).toEqual({ phone: '01712345678' });
    });

    it('hides linking from staff without customers.view, and never offers it on WhatsApp', async () => {
        inboxApi({ ...operator, permissions: operator.permissions.filter((p) => p !== 'customers.view') });
        renderApp('/inbox/2');
        const panel = await screen.findByRole('complementary', { name: 'Customer' });
        expect(within(panel).queryByLabelText('Customer phone')).toBeNull();
        cleanup();

        inboxApi(operator);
        renderApp('/inbox/1');
        const whatsapp = await screen.findByRole('complementary', { name: 'Customer' });
        expect(within(whatsapp).queryByLabelText('Customer phone')).toBeNull();
        expect(within(whatsapp).queryByRole('button', { name: 'Unlink customer' })).toBeNull();
    });

    it('renders in Bangla with Western digits', async () => {
        inboxApi(operator);
        renderApp('/inbox/1', { locale: 'bn' });

        const panel = await screen.findByRole('complementary', { name: 'কাস্টমার' });
        expect(within(panel).getByText('2 · 1টি ডেলিভারি')).toBeTruthy();
        expect(within(panel).getByText('ঝুঁকি (আমাদের)')).toBeTruthy();
    });
});

const confirmed: InboxTemplate = {
    key: 'order.confirmed',
    template: 'order_confirmed',
    language: 'bn',
    locale: 'bn',
    name: null,
    body: 'আপনার অর্ডার *{{1}}* কনফার্ম হয়েছে, প্যাক করা হচ্ছে। ডেলিভারি হবে {{2}}। ঠিকানা বদলাতে 09600123456 নম্বরে ফোন করুন।',
    parameters: [
        { position: 1, name: 'order_number', example: 'TMB-26-00482' },
        { position: 2, name: 'date_range', example: '2-3 দিন' },
    ],
};

const closedWa = detail({ ...nusrat, unread_count: 0, window: { applies: true, open: false, expires_at: ago(600) }, reply: { state: 'template_only', window_closes_at: ago(600) } });

describe('Inbox restart with a template', () => {
    it('picks an approved template, fills its values with a live preview, and sends it', async () => {
        const fetchMock = inboxApi(operator, {
            'GET /inbox/conversations/1': { status: 200, body: closedWa },
            'GET /inbox/conversations/1/templates': { status: 200, body: { data: [confirmed], meta: { locale: 'bn' } } },
            'POST /inbox/conversations/1/template': { status: 202, body: msg({ id: 96, direction: 'out', kind: 'template', body: 'x', delivery_status: 'queued' }) },
        });
        renderApp('/inbox/1');

        const picker = await screen.findByRole('combobox', { name: 'Template' });
        expect(screen.getByText('Sent in Bangla, the customer’s language.')).toBeTruthy();
        fireEvent.change(picker, { target: { value: 'order_confirmed' } });
        expect(within(picker).getByRole('option', { name: 'Order confirmed' })).toBeTruthy();

        const first = screen.getByRole('textbox', { name: '{{1}} · Order number' });
        const second = screen.getByRole('textbox', { name: '{{2}} · Delivery window' });
        expect(first.getAttribute('placeholder')).toBe('TMB-26-00482');

        // Sending with an empty value explains instead of posting.
        fireEvent.click(screen.getByRole('button', { name: 'Send template' }));
        expect((await screen.findByRole('alert')).textContent).toContain('Fill in every value.');
        expect(calls(fetchMock, 'POST', '/template')).toHaveLength(0);

        fireEvent.change(first, { target: { value: 'TMB-26-00121' } });
        fireEvent.change(second, { target: { value: 'আগামীকাল' } });
        const preview = screen.getByRole('note', { name: 'Preview' });
        expect(preview.textContent).toContain('*TMB-26-00121*');
        expect(preview.textContent).toContain('আগামীকাল');
        expect(preview.getAttribute('lang')).toBe('bn');

        fireEvent.click(screen.getByRole('button', { name: 'Send template' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/1/template')).toHaveLength(1));
        expect(JSON.parse(String(calls(fetchMock, 'POST', '/template')[0]![1]!.body))).toEqual({ template: 'order_confirmed', language: 'bn', parameters: ['TMB-26-00121', 'আগামীকাল'] });
        expect(await screen.findByText('Template queued')).toBeTruthy();
        await waitFor(() => expect(document.activeElement).toBe(screen.getByRole('combobox', { name: 'Template' })));
    });

    it('says so when no template is approved', async () => {
        inboxApi(operator, {
            'GET /inbox/conversations/1': { status: 200, body: closedWa },
            'GET /inbox/conversations/1/templates': { status: 200, body: { data: [], meta: { locale: 'bn' } } },
        });
        renderApp('/inbox/1');

        expect(await screen.findByText(/No WhatsApp template is approved for sending/)).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Send template' })).toBeNull();
    });

    it('labels a sent template in the thread', async () => {
        inboxApi(operator, {
            'GET /inbox/conversations/1/messages': {
                status: 200,
                body: { data: [msg({ id: 20, direction: 'out', kind: 'template', body: 'Your order *TMB-26-00121* is confirmed.', template: { name: 'order_confirmed', language: 'en' }, delivery_status: 'delivered' })], links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 50 } },
            },
        });
        renderApp('/inbox/1');

        expect(await screen.findByText('Template · order_confirmed')).toBeTruthy();
    });
});

describe('Inbox Messenger after 24 hours', () => {
    it('allows a reply in the human-agent period and says it goes with the tag', async () => {
        const later = new Date(Date.now() + 4 * 86_400_000).toISOString();
        const fetchMock = inboxApi(operator, { 'GET /inbox/conversations/2': { status: 200, body: detail({ ...shahriar, window: { applies: true, open: false, expires_at: ago(3000) }, reply: { state: 'human_agent', window_closes_at: later } }) } });
        renderApp('/inbox/2');

        expect(await screen.findByText(/This reply goes with Meta’s human-agent tag/)).toBeTruthy();
        expect(screen.getByText(/Messenger human-agent reply · possible until/)).toBeTruthy();
        const box = screen.getByRole('textbox', { name: 'Reply' });
        expect(box).toHaveProperty('disabled', false);
        fireEvent.change(box, { target: { value: 'Sorry for the wait' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/2/messages')).toHaveLength(1));
    });

    it('explains why no reply is possible when the human-agent tag is off, and after 7 days', async () => {
        inboxApi(operator, { 'GET /inbox/conversations/2': { status: 200, body: detail({ ...shahriar, window: { applies: true, open: false, expires_at: ago(600) }, reply: { state: 'closed', window_closes_at: ago(600) } }) } });
        renderApp('/inbox/2');

        expect(await screen.findByText(/the human-agent tag \(up to 7 days\) is switched off/)).toBeTruthy();
        expect(screen.getByRole('textbox', { name: 'Reply' })).toHaveProperty('disabled', true);
        cleanup();

        inboxApi(operator, { 'GET /inbox/conversations/2': { status: 200, body: detail({ ...shahriar, window: { applies: true, open: false, expires_at: ago(8 * 1440) }, reply: { state: 'closed', window_closes_at: ago(8 * 1440) } }) } });
        renderApp('/inbox/2');
        expect(await screen.findByText(/More than 7 days have passed/)).toBeTruthy();
    });
});

// The storefront Contact page form (2026-11-16): inbound only, so the reply state is always `closed`.
const webForm: Conversation = {
    ...nusrat,
    id: 4,
    channel: 'web_form',
    customer_id: null,
    contact: { name: 'Sadia Rahman', phone_masked: '017****5678', phone: '+8801712345678' },
    last_message_preview: 'Topic: Delivery · Order: TMB-26-00042',
    window: { applies: false, open: false, expires_at: null },
    reply: { state: 'closed', window_closes_at: null },
};

describe('Inbox website form', () => {
    it('shows the Website form chip in the list', async () => {
        inboxApi(operator, {
            'GET /inbox/conversations': { status: 200, body: { data: [nusrat, webForm], links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 30, counts: { all: 2, mine: 0, needs_human: 2 } } } },
        });
        renderApp('/inbox');

        const list = await screen.findByRole('region', { name: 'Conversations' });
        await within(list).findByText('Sadia Rahman');
        expect(within(list).getAllByText('Website form').length).toBeGreaterThan(0);
    });

    it('says to reply by WhatsApp or a call, disables the reply, and still allows a note', async () => {
        const fetchMock = inboxApi(operator, { 'GET /inbox/conversations/4': { status: 200, body: detail(webForm) }, 'POST /inbox/conversations/4/read': { status: 200, body: detail({ ...webForm, unread_count: 0 }) } });
        renderApp('/inbox/4');

        expect(await screen.findByText('Sent from the website contact form. Reply by WhatsApp or call 01712 345 678.')).toBeTruthy();
        expect(screen.queryByText(/The customer has not written in yet/)).toBeNull();
        expect(screen.getByRole('textbox', { name: 'Reply' })).toHaveProperty('disabled', true);

        fireEvent.click(screen.getByRole('radio', { name: 'Internal note' }));
        const box = screen.getByRole('textbox', { name: 'Internal note' });
        fireEvent.change(box, { target: { value: 'Called her on WhatsApp' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add note' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/inbox/conversations/4/notes')).toHaveLength(1));
        expect(calls(fetchMock, 'POST', '/inbox/conversations/4/messages')).toHaveLength(0);
    });

    it('renders the notice in Bangla', async () => {
        inboxApi(operator, { 'GET /inbox/conversations/4': { status: 200, body: detail(webForm) }, 'POST /inbox/conversations/4/read': { status: 200, body: detail({ ...webForm, unread_count: 0 }) } });
        renderApp('/inbox/4', { locale: 'bn' });

        expect(await screen.findByText(/ওয়েবসাইটের যোগাযোগ ফর্ম থেকে পাঠানো। WhatsApp-এ উত্তর দিন বা 01712 345 678 নম্বরে কল করুন।/)).toBeTruthy();
    });
});

describe('Live chat visitor (Figma B · 57)', () => {
    const visitor: NonNullable<ConversationDetail['visitor']> = {
        online: true,
        typing: true,
        last_seen_at: ago(0),
        left_at: null,
        returning: true,
        visits: 3,
        device: 'mobile',
        locale: 'bn',
        current_page: '/products/baby-activity-gym-mat',
        source: 'Facebook',
        started_on: { path: '/', source: 'Facebook' },
        pages: [
            { path: '/', at: ago(6) },
            { path: '/products/baby-activity-gym-mat', at: ago(2) },
        ],
        left_message_at: null,
        name: 'Farhana',
        phone_masked: '017****5678',
        phone: '+8801712345678',
        customer: { id: 11, verified: false },
    };
    const live = (v: Partial<typeof visitor> = {}) => detail({ ...farhana, status: 'open', customer_id: null }, { visitor: { ...visitor, ...v } });

    it('shows presence, the unverified customer match, Call and WhatsApp, the pages and the typing bubble', async () => {
        inboxApi(operator, { 'GET /inbox/conversations/3': { status: 200, body: live() } });
        renderApp('/inbox/3');

        const panel = await screen.findByRole('region', { name: 'Visitor' });
        expect(within(panel).getByText('Online')).toBeTruthy();
        expect(within(panel).getByText('Returning · visit 3')).toBeTruthy();
        expect(within(panel).getByText('Matches a customer · not verified')).toBeTruthy();
        expect(within(panel).getByRole('link', { name: 'Open customer' }).getAttribute('href')).toBe('/customers/11');
        expect(within(panel).getByRole('link', { name: 'Call' }).getAttribute('href')).toBe('tel:+8801712345678');
        expect(within(panel).getByRole('link', { name: 'WhatsApp' }).getAttribute('href')).toBe('https://wa.me/8801712345678');
        expect(within(panel).getAllByText('/products/baby-activity-gym-mat').length).toBeGreaterThan(0);
        expect(within(panel).getByText('Facebook')).toBeTruthy();
        expect(screen.getAllByRole('status', { name: 'Visitor is typing…' }).length).toBeGreaterThan(0);
    });

    it('shows only the masked phone and no Call or WhatsApp without the full number (rule 20)', async () => {
        inboxApi(operator, { 'GET /inbox/conversations/3': { status: 200, body: live({ phone: null, typing: false }) } });
        renderApp('/inbox/3');

        const panel = await screen.findByRole('region', { name: 'Visitor' });
        expect(within(panel).getByText('017****5678')).toBeTruthy();
        expect(within(panel).queryByRole('link', { name: 'Call' })).toBeNull();
        expect(within(panel).queryByRole('link', { name: 'WhatsApp' })).toBeNull();
    });

    it('says the reply waits when the visitor has left', async () => {
        inboxApi(operator, { 'GET /inbox/conversations/3': { status: 200, body: live({ online: false, typing: false, left_at: ago(3), name: null, phone_masked: null, phone: null, customer: null }) } });
        renderApp('/inbox/3');

        expect(await screen.findByText('The visitor has left. Your reply waits in their chat until they come back on the same browser.')).toBeTruthy();
        const panel = screen.getByRole('region', { name: 'Visitor' });
        expect(within(panel).getByText('Did not say who they are')).toBeTruthy();
        expect(within(panel).getByText(/^Left · /)).toBeTruthy();
    });
});
