import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { Conversation, ConversationDetail } from '../api';
import type { Blank, RenderedSavedReply, SavedReply, WelcomeSettings } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const manager: Me = { ...viewer, id: 2, name: 'Mominul Islam', roles: ['manager'], permissions: ['dashboard.view', 'inbox.view', 'inbox.reply', 'inbox.manage_saved_replies', 'catalog.view'] };
const operator: Me = { ...viewer, id: 3, name: 'Rina Akter', roles: ['order_operator'], permissions: ['dashboard.view', 'inbox.view', 'inbox.reply', 'customers.view'] };

const reply = (r: Partial<SavedReply> & Pick<SavedReply, 'id' | 'name' | 'shortcut'>): SavedReply => ({
    folder: null,
    shared: true,
    mine: false,
    editable: true,
    archived: false,
    auto_send: false,
    comment_enabled: false,
    comment_public_text: null,
    comment_variants: [],
    triggers: { exact: [], words: [] },
    use_count: 0,
    last_used_at: null,
    updated_by: { id: 2, name: 'Mominul Islam' },
    updated_at: '2026-11-29T04:12:00Z',
    messages: [],
    ...r,
});

const replies: SavedReply[] = [
    reply({ id: 1, name: 'Delivery charge', shortcut: 'delivery', folder: 'Delivery', auto_send: true, triggers: { exact: ['delivery charge koto'], words: ['delivery + charge'] }, messages: [{ kind: 'text', body: 'ঢাকার ভিতরে ডেলিভারি চার্জ {delivery_inside_dhaka}।', product: null, media: null, file: null }] }),
    reply({ id: 2, name: 'How to pay', shortcut: 'pay', folder: 'Payment', messages: [{ kind: 'text', body: 'Cash on delivery, or bKash.', product: null, media: null, file: null }] }),
    reply({
        id: 3,
        name: 'LEGO Classic',
        shortcut: 'lego',
        folder: 'Products',
        messages: [
            { kind: 'text', body: 'Here it is:', product: null, media: null, file: null },
            { kind: 'product', body: null, product: { id: 5, name: 'LEGO Classic 11005' }, media: null, file: null },
        ],
    }),
    reply({ id: 4, name: 'Thank you', shortcut: 'thanks', shared: false, mine: true, messages: [{ kind: 'text', body: 'ধন্যবাদ {customer_name}!', product: null, media: null, file: null }] }),
];

const blanks: Blank[] = [
    { key: 'customer_name', group: 'customer', example: null },
    { key: 'delivery_inside_dhaka', group: 'shop', example: '৳70' },
    { key: 'hotline', group: 'shop', example: null },
    { key: 'order_number', group: 'order', example: null },
];

const welcomeOff: WelcomeSettings = { enabled: false, new_reply_id: null, returning_reply_id: null, quiet_hours: 168, channels: { whatsapp: true, messenger: true, instagram: false }, can_update: true };

function savedApi(me: Me, meta = { can_manage_shared: true, can_create_own: true }, welcome: WelcomeSettings = welcomeOff) {
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/inbox/saved-replies' && method === 'GET') return { status: 200, body: { data: replies, meta } };
        if (path === '/inbox/saved-replies/blanks') return { status: 200, body: { data: blanks } };
        if (path === '/inbox/welcome' && method === 'GET') return { status: 200, body: welcome };
        if (path === '/inbox/welcome' && method === 'PUT') return { status: 200, body: { ...welcome, ...(JSON.parse(String(init?.body)) as object) } };
        if (path === '/inbox/saved-replies' && method === 'POST') return { status: 201, body: { ...replies[0], id: 9 } };
        if (path === '/inbox/saved-replies/match') {
            const { text } = JSON.parse(String(init?.body)) as { text: string };
            return text.includes('delivery')
                ? { status: 200, body: { matched: true, filler: false, reply: { id: 1, name: 'Delivery charge', shortcut: 'delivery' }, kind: 'words', trigger: 'delivery + charge' } }
                : { status: 200, body: { matched: false, filler: text.trim() === 'hi', reply: null, kind: null, trigger: null } };
        }
        if (/^\/inbox\/saved-replies\/\d+\/archive$/.test(path)) return { status: 200, body: { ...replies[1], archived: true } };
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

describe('Saved replies (Figma B · 48)', () => {
    it('lists the team’s and my replies by folder, with the shortcut and blanks shown by name', async () => {
        savedApi(manager);
        renderApp('/inbox/saved-replies');

        expect(await screen.findByText('/delivery')).toBeTruthy();
        expect(screen.getByText('{Delivery inside Dhaka}')).toBeTruthy();
        expect(screen.getByText('2 messages · 1 product card')).toBeTruthy();
        expect(screen.getByText('Only me')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: /^Payment/ }));
        expect(screen.queryByText('/delivery')).toBeNull();
        expect(screen.getByText('/pay')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: /^All/ }));
        fireEvent.change(screen.getByRole('combobox', { name: 'Whose replies' }), { target: { value: 'mine' } });
        expect(screen.getByText('/thanks')).toBeTruthy();
        expect(screen.queryByText('/pay')).toBeNull();
    });

    it('writes a new shared reply with a blank and saves the exact body', async () => {
        const fetchMock = savedApi(manager);
        renderApp('/inbox/saved-replies');

        fireEvent.click(await screen.findByRole('button', { name: 'New reply' }));
        const dialog = await screen.findByRole('dialog', { name: 'New saved reply' });
        fireEvent.change(within(dialog).getByLabelText('Name'), { target: { value: 'Delivery charge' } });
        fireEvent.change(within(dialog).getByLabelText(/^Shortcut/), { target: { value: 'Delivery Time' } });
        const body = within(dialog).getByLabelText('Message 1 · Text');
        fireEvent.change(body, { target: { value: 'ঢাকার ভিতরে ' } });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Add a blank' }));
        fireEvent.click(await within(dialog).findByRole('button', { name: /Delivery inside Dhaka/ }));
        expect((body as HTMLTextAreaElement).value).toBe('ঢাকার ভিতরে {delivery_inside_dhaka}');
        // The preview names the blank; the server fills it.
        expect(within(dialog).getByText('Delivery inside Dhaka', { selector: 'mark' })).toBeTruthy();

        fireEvent.click(within(dialog).getByRole('button', { name: 'Save reply' }));
        await waitFor(() => expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'POST')).toBe(true));
        const post = fetchMock.mock.calls.find(([, i]) => i?.method === 'POST');
        expect(JSON.parse(String(post?.[1]?.body))).toEqual({
            name: 'Delivery charge',
            shortcut: 'delivery-time',
            folder: null,
            shared: true,
            messages: [{ kind: 'text', body: 'ঢাকার ভিতরে {delivery_inside_dhaka}' }],
            auto_send: false,
            triggers: { exact: [], words: [] },
            // F6: the comment answer is sent with every save (off by default).
            comment_enabled: false,
            comment_public_text: null,
            comment_variants: [],
        });
    });

    it('keeps a replier without “Manage saved replies” to their own replies', async () => {
        savedApi(operator, { can_manage_shared: false, can_create_own: true });
        renderApp('/inbox/saved-replies');

        fireEvent.click(await screen.findByRole('button', { name: 'New reply' }));
        const dialog = await screen.findByRole('dialog');
        const shared = within(dialog).getByRole('radio', { name: /Shared with the team/ }) as HTMLInputElement;
        const mine = within(dialog).getByRole('radio', { name: /Only me/ }) as HTMLInputElement;
        expect(shared.disabled).toBe(true);
        expect(mine.checked).toBe(true);
    });

    it('refuses an empty reply before it reaches the server', async () => {
        const fetchMock = savedApi(manager);
        renderApp('/inbox/saved-replies');

        fireEvent.click(await screen.findByRole('button', { name: 'New reply' }));
        fireEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Save reply' }));
        await waitFor(() => expect(within(screen.getByRole('dialog')).getByLabelText('Name').getAttribute('aria-invalid')).toBe('true'));
        expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'POST')).toBe(false);
    });
});

const soon = new Date(Date.now() + 20 * 3600_000).toISOString();
const nusrat: Conversation = {
    id: 1,
    channel: 'whatsapp',
    status: 'open',
    contact: { name: 'Nusrat Jahan', phone_masked: '018****3907', phone: null },
    customer_id: 11,
    assignee: null,
    needs_human: true,
    unread_count: 0,
    last_message_at: new Date().toISOString(),
    last_message_preview: 'ডেলিভারি চার্জ কত?',
    last_message_direction: 'in',
    window: { applies: true, open: true, expires_at: soon },
    reply: { state: 'open', window_closes_at: soon },
    ai: { state: 'unavailable', mode: 'auto', paused_until: null, handover_reason: null, typing: false },
    visitor: null,
};
const detail: ConversationDetail = { ...nusrat, customer: null } as ConversationDetail;

const rendered: RenderedSavedReply[] = [
    { id: 1, name: 'Delivery charge', shortcut: 'delivery', folder: 'Delivery', shared: true, text: 'ঢাকার ভিতরে ডেলিভারি চার্জ ৳70।', products: [], attachments: [], missing: [], ready: true },
    {
        id: 7,
        name: 'Delivery of my order',
        shortcut: 'delivery-order',
        folder: null,
        shared: true,
        text: 'আপনার অর্ডার {order_number} পথে আছে।',
        products: [{ id: 5, name: 'LEGO Classic 11005', available: true }],
        attachments: [],
        missing: ['order_number'],
        ready: false,
    },
];

const threadMessages = [
    {
        id: 21,
        direction: 'out',
        kind: 'text',
        body: 'ঢাকার বাইরে ডেলিভারি চার্জ ৳130।',
        author: 'auto',
        ai: null,
        auto: { saved_reply_id: 1, shortcut: 'delivery', match: 'words', trigger: 'delivery + charge' },
        welcome: null,
        reason: null,
        until: null,
        system_event: null,
        assignee_name: null,
        actor: null,
        unsupported_type: null,
        template: null,
        tag: null,
        sender: null,
        delivery_status: 'read',
        failure_code: null,
        failure_reason: null,
        at: new Date().toISOString(),
        read_at: null,
    },
    {
        id: 20,
        direction: 'out',
        kind: 'text',
        body: 'স্বাগতম Smart Junior-তে! কীভাবে সাহায্য করতে পারি?',
        author: 'welcome',
        ai: null,
        auto: null,
        welcome: { saved_reply_id: 2, shortcut: 'hello', returning: false },
        reason: null,
        until: null,
        system_event: null,
        assignee_name: null,
        actor: null,
        unsupported_type: null,
        template: null,
        tag: null,
        sender: null,
        delivery_status: 'delivered',
        failure_code: null,
        failure_reason: null,
        at: new Date().toISOString(),
        read_at: null,
    },
];

function composerApi() {
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const parsed = new URL(url, 'http://x');
        const path = parsed.pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: operator };
        if (path === '/inbox/conversations') return { status: 200, body: { data: [nusrat], links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 30, counts: { all: 1, mine: 0, needs_human: 1 } } } };
        if (path === '/inbox/conversations/1') return { status: 200, body: detail };
        if (path === '/inbox/conversations/1/read') return { status: 200, body: detail };
        if (path === '/inbox/conversations/1/messages' && method === 'GET') return { status: 200, body: { data: threadMessages, links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 50 } } };
        if (path === '/inbox/conversations/1/saved-replies') {
            const q = parsed.searchParams.get('filter[search]') ?? '';
            return { status: 200, body: { data: rendered.filter((r) => r.shortcut.startsWith(q)) } };
        }
        if (/^\/inbox\/conversations\/1\/saved-replies\/\d+\/send$/.test(path)) return { status: 202, body: { data: [] } };
        if (path === '/inbox/conversations/1/messages') return { status: 202, body: {} };
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

describe('Free answers (F2, Figma B · 48 Auto + test)', () => {
    it('marks the replies that answer by themselves and tests a customer message', async () => {
        savedApi(manager);
        renderApp('/inbox/saved-replies');

        expect(await screen.findByText('⚡ Auto · free')).toBeTruthy();
        const tester = screen.getByRole('region', { name: 'Would a customer get a free answer?' });
        fireEvent.change(within(tester).getByLabelText('Customer message'), { target: { value: 'Sylhet e delivery charge?' } });
        fireEvent.click(within(tester).getByRole('button', { name: 'Test' }));
        expect(await within(tester).findByText('Answered free')).toBeTruthy();
        expect(within(tester).getByText('by /delivery · matched the word rule “delivery + charge”')).toBeTruthy();

        fireEvent.change(within(tester).getByLabelText('Customer message'), { target: { value: 'hi' } });
        fireEvent.click(within(tester).getByRole('button', { name: 'Test' }));
        expect(await within(tester).findByText('Only a greeting or punctuation — nothing to answer on its own.')).toBeTruthy();
    });

    it('saves the switch, the lines and the word rules, and keeps a private reply from answering by itself', async () => {
        const fetchMock = savedApi(manager);
        renderApp('/inbox/saved-replies');

        fireEvent.click(await screen.findByRole('button', { name: 'Edit Delivery charge' }));
        const dialog = await screen.findByRole('dialog', { name: 'Edit saved reply' });
        const auto = within(dialog).getByRole('region', { name: '⚡ Answer automatically — free' });
        expect(within(auto).getByRole('switch', { name: 'Answer automatically' }).getAttribute('aria-checked')).toBe('true');
        fireEvent.change(within(auto).getByLabelText('When a customer writes…'), { target: { value: 'delivery charge koto\n\nডেলিভারি চার্জ কত' } });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Save reply' }));

        await waitFor(() => expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'PUT')).toBe(true));
        const put = JSON.parse(String(fetchMock.mock.calls.find(([, i]) => i?.method === 'PUT')?.[1]?.body)) as Record<string, unknown>;
        expect(put.auto_send).toBe(true);
        expect(put.triggers).toEqual({ exact: ['delivery charge koto', 'ডেলিভারি চার্জ কত'], words: ['delivery + charge'] });

        fireEvent.click(screen.getByRole('button', { name: 'New reply' }));
        const fresh = await screen.findByRole('dialog', { name: 'New saved reply' });
        fireEvent.click(within(fresh).getByRole('radio', { name: /Only me/ }));
        expect((within(fresh).getByRole('switch', { name: 'Answer automatically' }) as HTMLButtonElement).disabled).toBe(true);
    });
});

describe('Composer / picker (Figma B · 49)', () => {
    it('opens on /, inserts the server-filled text with Enter, and sends it as that saved reply', async () => {
        const fetchMock = composerApi();
        renderApp('/inbox/1');

        const box = (await screen.findByLabelText('Reply', { selector: 'textarea' })) as HTMLTextAreaElement;
        fireEvent.change(box, { target: { value: '/del' } });
        const list = await screen.findByRole('listbox', { name: 'Saved replies' });
        expect(await within(list).findByText('ঢাকার ভিতরে ডেলিভারি চার্জ ৳70।')).toBeTruthy();
        expect(within(list).getByText('Fill in {order_number} before sending.')).toBeTruthy();

        fireEvent.keyDown(box, { key: 'Enter' });
        expect(box.value).toBe('ঢাকার ভিতরে ডেলিভারি চার্জ ৳70।');
        expect(screen.queryByRole('listbox')).toBeNull();
        expect(screen.getByText('Saved reply /delivery')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        await waitFor(() => expect(fetchMock.mock.calls.some(([u, i]) => i?.method === 'POST' && String(u).includes('/saved-replies/1/send'))).toBe(true));
        const post = fetchMock.mock.calls.find(([u, i]) => i?.method === 'POST' && String(u).includes('/saved-replies/1/send'));
        expect(JSON.parse(String(post?.[1]?.body))).toEqual({ text: 'ঢাকার ভিতরে ডেলিভারি চার্জ ৳70।' });
        expect(fetchMock.mock.calls.some(([u, i]) => i?.method === 'POST' && String(u).endsWith('/inbox/conversations/1/messages'))).toBe(false);
    });

    it('shows a free answer in the thread, green, with the saved reply and what it matched (Figma 735:64549)', async () => {
        composerApi();
        renderApp('/inbox/1');

        expect(await screen.findByText('⚡ Saved reply /delivery · sent automatically · free')).toBeTruthy();
        expect(screen.getByText('Matched the word rule “delivery + charge”. No AI was asked. Staff only — the customer sees an ordinary reply.')).toBeTruthy();
    });

    it('moves with the arrows, shows the product cards that go along and the blank still to fill, and closes on Esc', async () => {
        composerApi();
        renderApp('/inbox/1');

        const box = (await screen.findByLabelText('Reply', { selector: 'textarea' })) as HTMLTextAreaElement;
        fireEvent.change(box, { target: { value: '/' } });
        await screen.findAllByRole('option');
        fireEvent.keyDown(box, { key: 'ArrowDown' });
        expect(screen.getAllByRole('option')[1]?.getAttribute('aria-selected')).toBe('true');
        fireEvent.keyDown(box, { key: 'Enter' });

        expect(box.value).toBe('আপনার অর্ডার {order_number} পথে আছে।');
        expect(screen.getByText('Also sends: LEGO Classic 11005')).toBeTruthy();
        expect(screen.getByText('Fill in {order_number} before sending.')).toBeTruthy();

        fireEvent.change(box, { target: { value: '/pay' } });
        await screen.findByRole('listbox');
        fireEvent.keyDown(box, { key: 'Escape' });
        expect(screen.queryByRole('listbox')).toBeNull();
    });
});

describe('Welcome message (F3, Figma B · 48 Welcome message)', () => {
    it('shows the server’s settings', async () => {
        savedApi(manager, undefined, { enabled: true, new_reply_id: 2, returning_reply_id: 1, quiet_hours: 36, channels: { whatsapp: true, messenger: false, instagram: false }, can_update: true });
        renderApp('/inbox/saved-replies');

        const card = await screen.findByRole('region', { name: '👋 Welcome message' });
        expect((await within(card).findByRole('switch', { name: 'Send a welcome message' })).getAttribute('aria-checked')).toBe('true');
        expect((within(card).getByLabelText('New customers') as HTMLSelectElement).value).toBe('2');
        expect((within(card).getByLabelText('Returning customers · optional') as HTMLSelectElement).value).toBe('1');
        expect((within(card).getByLabelText('Send again after') as HTMLInputElement).value).toBe('36');
        expect((within(card).getByRole('combobox', { name: 'Unit' }) as HTMLSelectElement).value).toBe('hours');
        expect((within(card).getByRole('checkbox', { name: 'Messenger' }) as HTMLInputElement).checked).toBe(false);
        // Only the team's live replies can welcome — never a private one.
        const options = within(within(card).getByLabelText('New customers')).getAllByRole('option').map((o) => o.textContent);
        expect(options).toEqual(['Choose a saved reply…', 'Delivery charge (/delivery)', 'How to pay (/pay)', 'LEGO Classic (/lego)']);
    });

    it('turns it on with a reply and a 2-week gap, and saves the exact body', async () => {
        const fetchMock = savedApi(manager);
        renderApp('/inbox/saved-replies');

        const card = await screen.findByRole('region', { name: '👋 Welcome message' });
        fireEvent.click(await within(card).findByRole('switch', { name: 'Send a welcome message' }));
        fireEvent.change(within(card).getByLabelText('New customers'), { target: { value: '1' } });
        fireEvent.change(within(card).getByLabelText('Send again after'), { target: { value: '14' } });
        expect((within(card).getByRole('combobox', { name: 'Unit' }) as HTMLSelectElement).value).toBe('days');
        fireEvent.click(within(card).getByRole('button', { name: 'Save welcome' }));

        await waitFor(() => expect(fetchMock.mock.calls.some(([u, i]) => i?.method === 'PUT' && String(u).includes('/inbox/welcome'))).toBe(true));
        const put = fetchMock.mock.calls.find(([u, i]) => i?.method === 'PUT' && String(u).includes('/inbox/welcome'));
        expect(JSON.parse(String(put?.[1]?.body))).toEqual({ enabled: true, new_reply_id: 1, returning_reply_id: null, quiet_hours: 336, channels: { whatsapp: true, messenger: true, instagram: false } });
        expect(await screen.findByText('Welcome message saved.')).toBeTruthy();
    });

    it('is read-only without the right to change it', async () => {
        savedApi(operator, { can_manage_shared: false, can_create_own: true }, { ...welcomeOff, can_update: false });
        renderApp('/inbox/saved-replies');

        const card = await screen.findByRole('region', { name: '👋 Welcome message' });
        expect((await within(card).findByRole('switch', { name: 'Send a welcome message' }) as HTMLButtonElement).disabled).toBe(true);
        expect((within(card).getByLabelText('New customers') as HTMLSelectElement).disabled).toBe(true);
        expect((within(card).getByRole('checkbox', { name: 'WhatsApp' }) as HTMLInputElement).disabled).toBe(true);
        expect(within(card).queryByRole('button', { name: 'Save welcome' })).toBeNull();
    });

    it('shows a welcome message in the thread, info-toned, never counted as an answer', async () => {
        composerApi();
        renderApp('/inbox/1');

        expect(await screen.findByText('👋 Welcome message /hello · sent automatically · free')).toBeTruthy();
        expect(screen.getByText('First message from this customer. Not counted as an answer — the chat stays in Needs you.')).toBeTruthy();
    });
});
