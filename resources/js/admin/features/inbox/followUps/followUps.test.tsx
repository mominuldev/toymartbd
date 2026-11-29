import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import { I18nProvider } from '@/i18n/I18nProvider';
import type { InboxMessage } from '../api';
import type { SavedReply } from '../savedReplies/api';
import { MessageItem } from '../Thread';
import type { FollowUp, FollowUpSettings, FollowUpStats } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const manager: Me = { ...viewer, id: 2, name: 'Mominul Islam', roles: ['manager'], permissions: ['dashboard.view', 'inbox.view', 'inbox.reply', 'inbox.manage_saved_replies'] };
const operator: Me = { ...viewer, id: 3, name: 'Rina Akter', roles: ['order_operator'], permissions: ['dashboard.view', 'inbox.view', 'inbox.reply'] };

const reply = (id: number, name: string, shortcut: string, extra: Partial<SavedReply> = {}): SavedReply =>
    ({
        id,
        name,
        shortcut,
        folder: 'Follow-ups',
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
        messages: [{ kind: 'text', body: 'অর্ডারটা কনফার্ম করবেন?', product: null }],
        ...extra,
    }) as SavedReply;

const replies: SavedReply[] = [
    reply(1, 'Confirm the order', 'fu-hot'),
    reply(2, 'Last chance', 'fu-hot-2'),
    reply(3, 'Anything else?', 'fu-warm'),
    reply(4, 'My own', 'mine', { shared: false, mine: true }),
];

const settingsOff: FollowUpSettings = {
    enabled: false,
    hot: { enabled: true, first_reply_id: null, second_reply_id: null },
    warm: { enabled: true, reply_id: null },
    channels: { whatsapp: true, messenger: true, instagram: false },
    can_update: true,
};

const stats: FollowUpStats = { watching: 3, planned: 5, sent: 12, replied: 4, ordered: 2, days: 14 };

const row = (r: Partial<FollowUp> & Pick<FollowUp, 'id' | 'status'>): FollowUp => ({
    conversation: { id: 10 + r.id, contact_name: 'Nusrat Jahan', channel: 'whatsapp' },
    temperature: 'hot',
    step: 0,
    skip_reason: null,
    visit_started_at: '2026-11-29T04:00:00Z',
    inbound_at: '2026-11-29T04:00:00Z',
    judge_at: '2026-11-29T07:00:00Z',
    judged_at: null,
    next_due_at: null,
    last_sent_at: null,
    replied_at: null,
    ordered_at: null,
    ...r,
});

const lists: Record<string, FollowUp[]> = {
    watching: [row({ id: 1, status: 'watching', temperature: 'none' })],
    upcoming: [row({ id: 2, status: 'planned', temperature: 'warm', next_due_at: '2026-11-30T00:00:00Z', conversation: { id: 12, contact_name: 'Shahriar Kabir', channel: 'messenger' } })],
    sent: [row({ id: 3, status: 'sent', step: 2, last_sent_at: '2026-11-29T10:00:00Z' }), row({ id: 4, status: 'replied', step: 1 })],
    skipped: [row({ id: 5, status: 'skipped', temperature: 'warm', skip_reason: 'said_no' })],
};

function followUpApi(me: Me, settings: FollowUpSettings = settingsOff) {
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        const parsed = new URL(url, 'http://x');
        const path = parsed.pathname.replace('/api/v1/admin', '');
        if (path === '/auth/me') return { status: 200, body: me };
        if (path === '/inbox/saved-replies') return { status: 200, body: { data: replies, meta: { can_manage_shared: true, can_create_own: true } } };
        if (path === '/inbox/follow-ups/stats') return { status: 200, body: stats };
        if (path === '/inbox/follow-ups/settings' && method === 'GET') return { status: 200, body: { ...settings, can_update: me.permissions.includes('inbox.manage_saved_replies') } };
        if (path === '/inbox/follow-ups/settings' && method === 'PUT') return { status: 200, body: { ...settings, ...(JSON.parse(String(init?.body)) as object) } };
        if (path === '/inbox/follow-ups') {
            const tab = parsed.searchParams.get('filter[status]') ?? 'watching';
            return { status: 200, body: { data: lists[tab] ?? [], links: {}, meta: { per_page: 25, next_cursor: null, prev_cursor: null } } };
        }
        return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
    });
}

describe('Follow-ups page (F8)', () => {
    it('shows the server’s counts, the subtitle and the watching list', async () => {
        followUpApi(manager);
        renderApp('/inbox/follow-ups');

        expect(await screen.findByRole('heading', { level: 1, name: 'Follow-ups' })).toBeTruthy();
        expect(screen.getByText(/Judged 3 hours after their last message — by rules, no AI\./)).toBeTruthy();
        const kpis = screen.getByRole('region', { name: 'Follow-up figures' });
        expect(await within(kpis).findByText('12')).toBeTruthy();
        for (const label of ['Watching', 'Planned', 'Sent · 14 days', 'Replied · 14 days', 'Ordered after · 14 days']) expect(within(kpis).getByText(label)).toBeTruthy();

        const list = screen.getByRole('region', { name: 'Customers' });
        expect(await within(list).findByRole('link', { name: 'Open the chat with Nusrat Jahan' })).toBeTruthy();
        expect(within(list).getByText(/^Judged at /)).toBeTruthy();
    });

    it('switches tabs: upcoming, sent and skipped rows say what happens', async () => {
        followUpApi(manager);
        renderApp('/inbox/follow-ups');
        const list = await screen.findByRole('region', { name: 'Customers' });

        fireEvent.click(within(list).getByRole('button', { name: 'Upcoming' }));
        expect(await within(list).findByText(/^Next: 1st reminder at /)).toBeTruthy();
        expect(within(list).getByText('Warm')).toBeTruthy();

        fireEvent.click(within(list).getByRole('button', { name: 'Sent' }));
        expect(await within(list).findByText(/^Sent 2nd reminder · /)).toBeTruthy();
        expect(within(list).getByText('Replied')).toBeTruthy();
        expect(within(list).getAllByText('Hot').length).toBe(2);

        fireEvent.click(within(list).getByRole('button', { name: 'Skipped' }));
        expect(await within(list).findByText('Skipped · said no')).toBeTruthy();
    });

    it('saves the whole settings card with only the team’s live replies on offer', async () => {
        const fetchMock = followUpApi(manager);
        renderApp('/inbox/follow-ups');

        const card = await screen.findByRole('region', { name: 'Follow-up settings' });
        const first = (await within(card).findByLabelText('1st reminder at 3 h')) as HTMLSelectElement;
        expect(Array.from(first.options).map((o) => o.textContent)).toEqual(['Choose a saved reply…', 'Confirm the order (/fu-hot)', 'Last chance (/fu-hot-2)', 'Anything else? (/fu-warm)']);

        // On without a reply: refused before it reaches the server.
        fireEvent.click(within(card).getByRole('switch', { name: 'Send follow-ups' }));
        fireEvent.click(within(card).getByRole('button', { name: 'Save follow-ups' }));
        await waitFor(() => expect(first.getAttribute('aria-invalid')).toBe('true'));
        expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'PUT')).toBe(false);

        fireEvent.change(first, { target: { value: '1' } });
        fireEvent.change(within(card).getByLabelText('2nd reminder at 20 h'), { target: { value: '2' } });
        fireEvent.change(within(card).getByLabelText('Reminder at 20 h'), { target: { value: '3' } });
        fireEvent.click(within(card).getByRole('checkbox', { name: 'Messenger' }));
        expect(within(card).getByText('Never after 23 hours, never more than 2 per visit, never when a teammate has the chat, the customer ordered, or said no.')).toBeTruthy();
        fireEvent.click(within(card).getByRole('button', { name: 'Save follow-ups' }));

        await waitFor(() => expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'PUT')).toBe(true));
        const put = JSON.parse(String(fetchMock.mock.calls.find(([, i]) => i?.method === 'PUT')?.[1]?.body)) as unknown;
        expect(put).toEqual({
            enabled: true,
            hot: { enabled: true, first_reply_id: 1, second_reply_id: 2 },
            warm: { enabled: true, reply_id: 3 },
            channels: { whatsapp: true, messenger: false, instagram: false },
        });
    });

    it('is read-only without “Manage saved replies”', async () => {
        followUpApi(operator);
        renderApp('/inbox/follow-ups');

        const card = await screen.findByRole('region', { name: 'Follow-up settings' });
        expect(((await within(card).findByRole('switch', { name: 'Send follow-ups' })) as HTMLButtonElement).disabled).toBe(true);
        expect(within(card).queryByRole('button', { name: 'Save follow-ups' })).toBeNull();
    });
});

describe('Thread bubble (F8)', () => {
    const message = (over: Partial<InboxMessage>): InboxMessage =>
        ({
            id: 31,
            direction: 'out',
            kind: 'text',
            body: 'অর্ডারটা কনফার্ম করবেন?',
            author: 'follow_up',
            ai: null,
            auto: null,
            welcome: null,
            follow_up: { step: 1, temperature: 'hot', shortcut: 'fu-hot' },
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

    const show = (m: InboxMessage) =>
        render(
            <I18nProvider initialLocale="en">
                <ul>
                    <MessageItem message={m} channel="whatsapp" />
                </ul>
            </I18nProvider>,
        );

    it('says it was a free follow-up, how the customer was judged and what comes next', () => {
        show(message({}));
        expect(screen.getByText('🔔 Follow-up · hot · 1st reminder /fu-hot · sent automatically · free')).toBeTruthy();
        expect(screen.getByText('Judged hot: asked about a product and about delivery, an address or a quantity. Next reminder at 20 h unless they reply.')).toBeTruthy();
        expect(screen.getByText('অর্ডারটা কনফার্ম করবেন?').closest('div')?.className).toContain('bg-grape-subtle');
    });

    it('marks a warm or second reminder as the last one, and shows typing while queued', () => {
        show(message({ follow_up: { step: 1, temperature: 'warm', shortcut: 'fu-warm' } }));
        expect(screen.getByText('🔔 Follow-up · warm · 1st reminder /fu-warm · sent automatically · free')).toBeTruthy();
        expect(screen.getByText('Judged warm: asked about a product or its price. Last reminder.')).toBeTruthy();
        cleanup();

        show(message({ follow_up: { step: 2, temperature: 'hot', shortcut: 'fu-hot-2' } }));
        expect(screen.getByText(/2nd reminder \/fu-hot-2/)).toBeTruthy();
        expect(screen.getByText(/Last reminder\.$/)).toBeTruthy();
        cleanup();

        show(message({ delivery_status: 'queued' }));
        expect(screen.getByRole('status', { name: 'Follow-up being typed…' })).toBeTruthy();
    });
});
