import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { Conversation, ConversationDetail } from '../api';
import type { RenderedSavedReply, SavedReply, TeachOffer, UnansweredQuestion } from './api';

/* F4 learning loop (Figma B · 48 "Questions nobody answered", B · 49 composer suggestions + teach banner). */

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
    updated_by: null,
    updated_at: '2026-11-29T04:12:00Z',
    messages: [{ kind: 'text', body: 'x', product: null, media: null, file: null }],
    ...r,
});

const replies: SavedReply[] = [
    reply({ id: 1, name: 'Delivery charge', shortcut: 'delivery', auto_send: true }),
    reply({ id: 2, name: 'LEGO Classic', shortcut: 'lego' }),
    reply({ id: 3, name: 'Old offer', shortcut: 'old', archived: true }),
    reply({ id: 4, name: 'Thank you', shortcut: 'thanks', shared: false, mine: true }),
];

const hoursAgo = (h: number) => new Date(Date.now() - h * 3600_000).toISOString();
const questions: UnansweredQuestion[] = [
    { id: 11, text: 'রিমোট কন্ট্রোল গাড়ি আছে?', count: 14, last_seen_at: hoursAgo(2) },
    { id: 12, text: 'Lego duplo ache?', count: 1, last_seen_at: hoursAgo(50) },
];

function learnApi(me: Me, { canManage = true, rows = questions }: { canManage?: boolean; rows?: UnansweredQuestion[] } = {}) {
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/inbox/saved-replies' && method === 'GET') return { status: 200, body: { data: replies, meta: { can_manage_shared: canManage, can_create_own: true } } };
        if (path === '/inbox/welcome') return { status: 200, body: { enabled: false, new_reply_id: null, returning_reply_id: null, quiet_hours: 168, channels: { whatsapp: true, messenger: true }, can_update: canManage } };
        if (path === '/inbox/unanswered-questions') return { status: 200, body: { data: rows, meta: { can_manage: canManage } } };
        if (path === '/inbox/unanswered-questions/11/add-to-reply') return { status: 200, body: { ...replies[1], triggers: { exact: ['রিমোট কন্ট্রোল গাড়ি আছে?'], words: [] } } };
        if (path === '/inbox/unanswered-questions/12/add-to-reply')
            return { status: 422, body: { type: 'validation-error', title: 'Invalid', status: 422, detail: 'Invalid', errors: [{ field: 'saved_reply_id', message: '/delivery already answers this. One customer message can answer with only one reply.' }] } };
        if (/^\/inbox\/unanswered-questions\/\d+\/dismiss$/.test(path)) return { status: 204, body: undefined };
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

describe('Questions nobody answered for free (F4, Figma B · 48)', () => {
    it('lists the questions with how often and when they were asked, Bangla marked as Bangla', async () => {
        learnApi(manager);
        renderApp('/inbox/saved-replies');

        const card = await screen.findByRole('region', { name: 'Questions nobody answered for free' });
        const bangla = await within(card).findByText('রিমোট কন্ট্রোল গাড়ি আছে?');
        expect(bangla.getAttribute('lang')).toBe('bn');
        expect(within(card).getByText('Asked 14 times · last 2 h ago')).toBeTruthy();
        expect(within(card).getByText('Asked once · last 2 d ago')).toBeTruthy();
        expect(within(card).getByText('Dismissed questions come back if customers keep asking.')).toBeTruthy();
        // Only the team's live replies can take a line — never a private or archived one.
        const options = within(within(card).getAllByRole('combobox', { name: 'Add to a reply…' })[0]!).getAllByRole('option').map((o) => o.textContent);
        expect(options).toEqual(['Add to a reply…', 'Delivery charge (/delivery)', 'LEGO Classic (/lego)']);
    });

    it('adds a question to the chosen reply as a line and says it will answer by itself once switched on', async () => {
        const fetchMock = learnApi(manager);
        renderApp('/inbox/saved-replies');

        const card = await screen.findByRole('region', { name: 'Questions nobody answered for free' });
        const add = (await within(card).findAllByRole('button', { name: 'Add as a line' }))[0]!;
        expect((add as HTMLButtonElement).disabled).toBe(true);
        fireEvent.change(within(card).getAllByRole('combobox', { name: 'Add to a reply…' })[0]!, { target: { value: '2' } });
        fireEvent.click(add);

        await waitFor(() => expect(fetchMock.mock.calls.some(([u, i]) => i?.method === 'POST' && String(u).includes('/unanswered-questions/11/add-to-reply'))).toBe(true));
        const post = fetchMock.mock.calls.find(([u, i]) => i?.method === 'POST' && String(u).includes('/unanswered-questions/11/add-to-reply'));
        expect(JSON.parse(String(post?.[1]?.body))).toEqual({ saved_reply_id: 2 });
        expect(await screen.findByText('Added. Switch on “Answer automatically” for /lego to send it by itself.')).toBeTruthy();
    });

    it('shows the server’s reason when another reply already answers the line', async () => {
        learnApi(manager);
        renderApp('/inbox/saved-replies');

        const card = await screen.findByRole('region', { name: 'Questions nobody answered for free' });
        await within(card).findByText('Lego duplo ache?');
        fireEvent.change(within(card).getAllByRole('combobox', { name: 'Add to a reply…' })[1]!, { target: { value: '2' } });
        fireEvent.click(within(card).getAllByRole('button', { name: 'Add as a line' })[1]!);
        expect(await screen.findByText('/delivery already answers this. One customer message can answer with only one reply.')).toBeTruthy();
    });

    it('dismisses a question', async () => {
        const fetchMock = learnApi(manager);
        renderApp('/inbox/saved-replies');

        fireEvent.click(await screen.findByRole('button', { name: 'Dismiss Lego duplo ache?' }));
        await waitFor(() => expect(fetchMock.mock.calls.some(([u, i]) => i?.method === 'POST' && String(u).endsWith('/unanswered-questions/12/dismiss'))).toBe(true));
        expect(await screen.findByText('Dismissed. It comes back if customers keep asking.')).toBeTruthy();
    });

    it('hides the actions without “Manage saved replies”, and says when there is nothing to teach', async () => {
        learnApi(operator, { canManage: false });
        renderApp('/inbox/saved-replies');

        const card = await screen.findByRole('region', { name: 'Questions nobody answered for free' });
        await within(card).findByText('Lego duplo ache?');
        expect(within(card).queryByRole('button', { name: 'Add as a line' })).toBeNull();
        expect(within(card).queryByRole('button', { name: /^Dismiss/ })).toBeNull();
        cleanup();

        learnApi(manager, { rows: [] });
        renderApp('/inbox/saved-replies');
        expect(await screen.findByText('Every question was answered — nothing to teach yet.')).toBeTruthy();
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
    last_message_preview: 'ঢাকার বাইরে ডেলিভারি চার্জটা কত?',
    last_message_direction: 'in',
    window: { applies: true, open: true, expires_at: soon },
    reply: { state: 'open', window_closes_at: soon },
    ai: { state: 'unavailable', mode: 'auto', paused_until: null, handover_reason: null, typing: false },
    visitor: null,
};
const detail: ConversationDetail = { ...nusrat, customer: null } as ConversationDetail;

const suggested: RenderedSavedReply[] = [
    { id: 1, name: 'Delivery charge', shortcut: 'delivery', folder: null, shared: true, text: 'ঢাকার বাইরে ডেলিভারি চার্জ ৳130।', products: [], attachments: [], missing: [], ready: true },
    { id: 5, name: 'ডেলিভারি সময়', shortcut: 'delivery-time', folder: null, shared: true, text: 'ঢাকার বাইরে 2–3 দিন।', products: [], attachments: [], missing: [], ready: true },
];

function composerApi(teach: TeachOffer | null) {
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: manager };
        if (path === '/inbox/conversations') return { status: 200, body: { data: [nusrat], links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 30, counts: { all: 1, mine: 0, needs_human: 1 } } } };
        if (path === '/inbox/conversations/1' || path === '/inbox/conversations/1/read') return { status: 200, body: detail };
        if (path === '/inbox/conversations/1/messages' && method === 'GET') return { status: 200, body: { data: [], links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 50 } } };
        if (path === '/inbox/conversations/1/saved-reply-suggestions') return { status: 200, body: { data: suggested } };
        if (path === '/inbox/conversations/1/saved-replies/1/send') return { status: 202, body: { data: [], meta: { teach } } };
        if (path === '/inbox/saved-replies/1/triggers') return { status: 200, body: reply({ id: 1, name: 'Delivery charge', shortcut: 'delivery', auto_send: true }) };
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

describe('Composer suggestions and teaching (F4, Figma B · 49)', () => {
    it('suggests replies while the box is empty and inserts one like the / picker', async () => {
        composerApi(null);
        renderApp('/inbox/1');

        const group = await screen.findByRole('group', { name: 'Suggested saved replies' });
        expect(within(group).getByText('Suggested')).toBeTruthy();
        expect(within(group).getByText('/delivery-time')).toBeTruthy();
        fireEvent.click(within(group).getByRole('button', { name: /^\/delivery\s*Delivery charge$/ }));

        const box = screen.getByLabelText('Reply', { selector: 'textarea' }) as HTMLTextAreaElement;
        expect(box.value).toBe('ঢাকার বাইরে ডেলিভারি চার্জ ৳130।');
        expect(screen.getByText('Saved reply /delivery')).toBeTruthy();
        expect(screen.queryByRole('group', { name: 'Suggested saved replies' })).toBeNull();
    });

    it('offers to teach the reply the customer’s line after a saved-reply send, and adds it', async () => {
        const fetchMock = composerApi({ saved_reply_id: 1, shortcut: 'delivery', text: 'ঢাকার বাইরে ডেলিভারি চার্জটা কত?', auto_send: true });
        renderApp('/inbox/1');

        fireEvent.click(within(await screen.findByRole('group', { name: 'Suggested saved replies' })).getByRole('button', { name: /^\/delivery\s*Delivery charge$/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));

        const banner = await screen.findByText('⚡ Answer “ঢাকার বাইরে ডেলিভারি চার্জটা কত?” with /delivery by itself next time?');
        expect(banner.closest('p')?.getAttribute('lang')).toBe('bn');
        fireEvent.click(screen.getByRole('button', { name: 'Add as a line' }));

        await waitFor(() => expect(fetchMock.mock.calls.some(([u, i]) => i?.method === 'POST' && String(u).endsWith('/inbox/saved-replies/1/triggers'))).toBe(true));
        const post = fetchMock.mock.calls.find(([u, i]) => i?.method === 'POST' && String(u).endsWith('/inbox/saved-replies/1/triggers'));
        expect(JSON.parse(String(post?.[1]?.body))).toEqual({ text: 'ঢাকার বাইরে ডেলিভারি চার্জটা কত?' });
        expect(await screen.findByText('Added — /delivery will answer it by itself.')).toBeTruthy();
        expect(screen.queryByText(/by itself next time\?/)).toBeNull();
    });

    it('shows no banner when the server makes no offer, and Not now closes it', async () => {
        composerApi(null);
        renderApp('/inbox/1');
        fireEvent.click(within(await screen.findByRole('group', { name: 'Suggested saved replies' })).getByRole('button', { name: /^\/delivery\s*Delivery charge$/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        expect(await screen.findByText('Reply queued')).toBeTruthy();
        expect(screen.queryByText(/by itself next time\?/)).toBeNull();
        cleanup();

        composerApi({ saved_reply_id: 1, shortcut: 'delivery', text: 'Sylhet e charge koto?', auto_send: false });
        renderApp('/inbox/1');
        fireEvent.click(within(await screen.findByRole('group', { name: 'Suggested saved replies' })).getByRole('button', { name: /^\/delivery\s*Delivery charge$/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        await screen.findByText(/Sylhet e charge koto\?/);
        fireEvent.click(screen.getByRole('button', { name: 'Not now' }));
        expect(screen.queryByText(/by itself next time\?/)).toBeNull();
    });
});
