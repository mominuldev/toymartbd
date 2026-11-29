import { act, cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { Conversation, ConversationPage } from '../api';
import type { InboxAnalytics } from './api';
import { HANDOVER_ALERTS_KEY } from './HandoverAlerts';
import { durationText } from './InboxAnalyticsPage';

const owner: Me = { ...viewer, roles: ['manager'], permissions: ['dashboard.view', 'reports.view', 'inbox.view'] };

function report(over: Partial<InboxAnalytics> = {}): InboxAnalytics {
    return {
        range: { preset: '7d', from: '2026-11-11', to: '2026-11-17' },
        customers_who_wrote: 128,
        answered: { free: 52, ai: 30, team: 38, unanswered: 8 },
        automatic_share: { total: '64.1', free: '40.6', ai: '23.4' },
        first_reply_seconds: { automatic_median: 9, team_median: 840 },
        ai_spend_usd: '3.42',
        saved_by_free_usd: '5.93',
        daily: [
            { date: '2026-11-16', free: 8, ai: 4, team: 5 },
            { date: '2026-11-17', free: 6, ai: 3, team: 2 },
        ],
        top_saved_replies: [
            { saved_reply_id: 4, shortcut: 'price', name: 'দাম Price', free: 21, sent_by_staff: null },
            { saved_reply_id: 7, shortcut: 'delivery', name: 'Delivery charge', free: 14, sent_by_staff: null },
        ],
        orders_from_chat: { count: 17, total: '24650.00', basis: 'customer_wrote_within_7_days' },
        welcomes_sent: 40,
        follow_ups_sent: 0,
        ...over,
    };
}

function conversation(id: number, name: string, preview: string): Conversation {
    return {
        id,
        channel: 'whatsapp',
        status: 'open',
        contact: { name, phone_masked: null, phone: null },
        customer_id: null,
        assignee: null,
        needs_human: true,
        unread_count: 1,
        last_message_at: '2026-11-17T08:00:00Z',
        last_message_preview: preview,
        last_message_direction: 'in',
    } as unknown as Conversation;
}

const page = (data: Conversation[]): ConversationPage => ({ data, meta: { next_cursor: null, prev_cursor: null, per_page: 25, counts: { needs_human: data.length } as ConversationPage['meta']['counts'] } });

function api(body: InboxAnalytics = report(), waiting: () => Conversation[] = () => []) {
    return mockApi((url) => {
        if (url.endsWith('/auth/me')) return { status: 200, body: owner };
        if (url.includes('/inbox/analytics')) return { status: 200, body };
        if (url.includes('/inbox/conversations')) return { status: 200, body: page(waiting()) };
        if (url.includes('/inbox/unread-count')) return { status: 200, body: { count: 0 } };
        if (url.includes('/inventory/low-stock-count')) return { status: 200, body: { location_id: 1, count: 0 } };
        return { status: 404 };
    });
}

/** A fake browser Notification: records each one, permission settable per test. */
class FakeNotification {
    static permission: NotificationPermission = 'default';
    static requestPermission = vi.fn(async (): Promise<NotificationPermission> => 'granted');
    static shown: FakeNotification[] = [];
    onclick: (() => void) | null = null;
    close = vi.fn();
    constructor(
        public title: string,
        public options: NotificationOptions = {},
    ) {
        FakeNotification.shown.push(this);
    }
}

beforeEach(() => {
    FakeNotification.permission = 'default';
    FakeNotification.requestPermission = vi.fn(async () => {
        FakeNotification.permission = 'granted';
        return 'granted' as NotificationPermission;
    });
    FakeNotification.shown = [];
    vi.stubGlobal('Notification', FakeNotification);
});

afterEach(() => {
    cleanup();
    localStorage.clear();
    vi.unstubAllGlobals();
});

describe('inbox analytics', () => {
    it('shows the four KPI cards from the server’s figures and strings', async () => {
        api();
        renderApp('/inbox/analytics');

        expect(await screen.findByRole('heading', { name: 'Inbox analytics' })).toBeTruthy();
        const crumbs = screen.getByRole('navigation', { name: /breadcrumb/i });
        expect(within(crumbs).getByRole('link', { name: 'Inbox' }).getAttribute('href')).toBe('/inbox');

        expect(await screen.findByText('128')).toBeTruthy();
        expect(screen.getByText('64.1%')).toBeTruthy();
        expect(screen.getByText('free 40.6% · AI 23.4% · 8 not answered')).toBeTruthy();
        expect(screen.getByText('automatic 9 s · team 14 min')).toBeTruthy();
        expect(screen.getByText('$3.42')).toBeTruthy();
        expect(screen.getByText('saved by free answers ≈ $5.93')).toBeTruthy();
        // Figma 739:65589: a label, then the value.
        expect(screen.getByRole('heading', { name: 'Orders from chat' })).toBeTruthy();
        expect(screen.getByText('17 · ৳24,650')).toBeTruthy();
        expect(screen.getByText('9 s')).toBeTruthy();
        expect(screen.getByText(/customers who wrote to us within the 7 days before/)).toBeTruthy();
    });

    it('renders the stacked chart with a readable table, and the top saved replies', async () => {
        api();
        renderApp('/inbox/analytics');

        expect(await screen.findByRole('heading', { name: 'Who answered, by day' })).toBeTruthy();
        expect(screen.getByTestId('inbox-analytics-chart')).toBeTruthy();
        const table = screen.getByRole('table', { name: 'Answers by day' });
        const rows = within(table).getAllByRole('row');
        expect(rows).toHaveLength(3);
        expect(within(rows[1]!).getByText('8')).toBeTruthy();

        const replies = screen.getByRole('heading', { name: 'Saved replies that answer most' }).closest('section')!;
        expect(within(replies).getByText('/price')).toBeTruthy();
        expect(within(replies).getByText('দাম Price')).toBeTruthy();
        expect(within(replies).getByText('21')).toBeTruthy();
        expect(within(replies).getAllByText('—')).toHaveLength(2);
    });

    it('says when nothing prices the free answers, and dashes with no medians', async () => {
        api(report({ saved_by_free_usd: null, automatic_share: null, first_reply_seconds: { automatic_median: null, team_median: null } }));
        renderApp('/inbox/analytics');

        expect(await screen.findByText('No AI reply in this period to price the free answers by')).toBeTruthy();
        expect(screen.getByText('No customer messages in this period')).toBeTruthy();
        expect(screen.getByText('automatic — · team —')).toBeTruthy();
    });

    it('asks the server for the chosen period', async () => {
        const calls = api();
        renderApp('/inbox/analytics');
        await screen.findByText('128');

        fireEvent.click(screen.getByRole('button', { name: 'Today' }));
        await waitFor(() => expect(calls.mock.calls.some(([url]) => String(url).includes('/inbox/analytics?range=today'))).toBe(true));
        expect(calls.mock.calls.some(([url]) => String(url).endsWith('/inbox/analytics'))).toBe(true);
    });

    it('formats seconds for display only', () => {
        const t = (key: string, vars?: Record<string, string | number>) => `${key}:${vars?.n ?? ''}`;
        expect(durationText(9, t as never)).toBe('inboxAnalytics.seconds:9');
        expect(durationText(840, t as never)).toBe('inboxAnalytics.minutes:14');
        expect(durationText(3570, t as never)).toBe('inboxAnalytics.hours:1');
        expect(durationText(7200, t as never)).toBe('inboxAnalytics.hours:2');
    });
});

describe('handover alerts', () => {
    it('asks for permission on enable, remembers it on this device, and alerts on a newly waiting chat', async () => {
        let waiting = [conversation(1, 'Rahim', 'দাম কত?')];
        api(report(), () => waiting);
        const { client, router } = renderApp('/inbox/analytics');

        const toggle = await screen.findByRole('switch', { name: 'Alert me when a chat needs a person' });
        expect(toggle.getAttribute('aria-checked')).toBe('false');
        expect(screen.getByText('Uses your browser’s notifications while the admin is open.')).toBeTruthy();

        fireEvent.click(toggle);
        await waitFor(() => expect(toggle.getAttribute('aria-checked')).toBe('true'));
        expect(FakeNotification.requestPermission).toHaveBeenCalledTimes(1);
        expect(localStorage.getItem(HANDOVER_ALERTS_KEY)).toBe('on');

        // The chat already waiting when alerts start is not announced.
        await waitFor(() => expect(client.getQueryData(['inbox', 'list', { view: 'waiting', channel: '', status: '', search: '' }])).toBeTruthy());
        expect(FakeNotification.shown).toHaveLength(0);

        waiting = [conversation(2, 'Karim', 'Need a bigger size'), ...waiting];
        await act(() => client.invalidateQueries({ queryKey: ['inbox', 'list'] }));
        await waitFor(() => expect(FakeNotification.shown).toHaveLength(1));
        const n = FakeNotification.shown[0]!;
        expect(n.title).toBe('A chat needs a person');
        expect(n.options.body).toBe('Karim: Need a bigger size');

        const focus = vi.spyOn(window, 'focus').mockImplementation(() => undefined);
        act(() => n.onclick?.());
        expect(focus).toHaveBeenCalled();
        expect(n.close).toHaveBeenCalled();
        await waitFor(() => expect(router.state.location.pathname).toBe('/inbox/2'));
    });

    it('stays off and explains when the browser blocks notifications', async () => {
        FakeNotification.permission = 'denied';
        api();
        renderApp('/inbox/analytics');

        const toggle = await screen.findByRole('switch', { name: 'Alert me when a chat needs a person' });
        expect(screen.getByText(/Notifications are blocked for this site/)).toBeTruthy();
        fireEvent.click(toggle);
        await waitFor(() => expect(toggle.getAttribute('aria-checked')).toBe('false'));
        expect(localStorage.getItem(HANDOVER_ALERTS_KEY)).toBeNull();
        expect(FakeNotification.requestPermission).not.toHaveBeenCalled();
    });

    it('turns off and forgets the device preference', async () => {
        FakeNotification.permission = 'granted';
        localStorage.setItem(HANDOVER_ALERTS_KEY, 'on');
        api();
        renderApp('/inbox/analytics');

        const toggle = await screen.findByRole('switch', { name: 'Alert me when a chat needs a person' });
        expect(toggle.getAttribute('aria-checked')).toBe('true');
        fireEvent.click(toggle);
        await waitFor(() => expect(toggle.getAttribute('aria-checked')).toBe('false'));
        expect(localStorage.getItem(HANDOVER_ALERTS_KEY)).toBeNull();
    });
});
