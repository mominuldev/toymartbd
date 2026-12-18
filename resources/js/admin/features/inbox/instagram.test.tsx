import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { InboxChannelCredentials, InboxChannelSettings } from '@/features/settings/messaging/api';
import type { FollowUpSettings } from './followUps/api';
import type { Conversation } from './api';

/*
 * Instagram Direct as an inbox channel (F7): the channel chip and filter, the Instagram card on
 * Integrations › Facebook Page, the "Also ask for Instagram permissions" box, and the Instagram
 * switch on the follow-up settings. The server decides everything; these only check the screens.
 */

afterEach(() => {
    cleanup();
    localStorage.clear();
    vi.restoreAllMocks();
});

const owner: Me = {
    ...viewer,
    roles: ['super_admin'],
    permissions: ['dashboard.view', 'inbox.view', 'inbox.reply', 'inbox.manage_saved_replies', 'settings.view', 'settings.manage_integrations'],
};

const soon = new Date(Date.now() + 20 * 3600_000).toISOString();

const igChat: Conversation = {
    id: 7,
    channel: 'instagram',
    status: 'open',
    contact: { name: 'Nadia Rahman', phone_masked: null, phone: null },
    customer_id: null,
    assignee: null,
    needs_human: true,
    unread_count: 1,
    last_message_at: new Date().toISOString(),
    last_message_preview: 'Apu, ei lego set er dam koto?',
    last_message_direction: 'in',
    window: { applies: true, open: true, expires_at: soon },
    reply: { state: 'open', window_closes_at: soon },
    ai: { state: 'unavailable', mode: 'auto', paused_until: null, handover_reason: null, typing: false },
    visitor: null,
};

const calls = (fetchMock: ReturnType<typeof mockApi>, method: string, fragment: string) =>
    fetchMock.mock.calls.filter(([url, init]) => (init?.method ?? 'GET') === method && String(url).includes(fragment));

describe('Instagram in the inbox list', () => {
    it('shows the Instagram chip and filters by the Instagram channel', async () => {
        const fetchMock = mockApi((url) => {
            const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
            if (path === '/auth/me') return { status: 200, body: owner };
            if (path === '/inbox/conversations') {
                const counts = { waiting: 1, unread: 1, mine: 0, open: 1, done: 0, all: 1, needs_human: 1 };
                return { status: 200, body: { data: [igChat], links: {}, meta: { next_cursor: null, prev_cursor: null, per_page: 30, counts } } };
            }
            return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
        });
        renderApp('/inbox');

        const list = await screen.findByRole('region', { name: 'Conversations' });
        expect(await within(list).findByText('Instagram')).toBeTruthy();

        fireEvent.click(within(list).getByRole('button', { name: 'Filter conversations' }));
        const select = within(list).getByLabelText('Channel') as HTMLSelectElement;
        expect(Array.from(select.options).map((o) => o.textContent)).toContain('Instagram');
        fireEvent.change(select, { target: { value: 'instagram' } });
        await waitFor(() => expect(calls(fetchMock, 'GET', 'filter%5Bchannel%5D=instagram').length).toBeGreaterThan(0));
    });
});

const unset = { set: false, hint: null, source: null } as const;
const noActivity = { open: 0, waiting: 0, unread: 0, oldest_waiting_at: null, last_inbound_at: null, last_inbound_from: null, last_event_at: null };

function channel(overrides: Partial<InboxChannelCredentials> & Pick<InboxChannelCredentials, 'channel'>): InboxChannelCredentials {
    return {
        driver: 'log',
        driver_source: 'env',
        account_id: null,
        account_id_source: null,
        business_account_id: null,
        business_account_id_source: null,
        human_agent: false,
        human_agent_source: 'env',
        send_token: unset,
        app_secret: unset,
        verify_token: unset,
        webhook_url: `https://portal.smartjunior.com.bd/api/v1/webhooks/inbox/${overrides.channel}`,
        webhook_ready: false,
        send_ready: false,
        verified: false,
        last_check: null,
        connection: { state: 'not_connected', reason: null, since: null },
        activity: noActivity,
        page_name: null,
        connected_at: null,
        connected_by: null,
        app_id: null,
        app_id_source: null,
        login_config_id: null,
        login_config_id_source: null,
        login_ready: false,
        oauth_redirect_uri: overrides.channel === 'messenger' ? 'https://portal.smartjunior.com.bd/admin/integrations/messenger' : null,
        ...overrides,
    };
}

const instagram = (overrides: Partial<InboxChannelSettings['instagram']> = {}): InboxChannelSettings['instagram'] => ({
    state: 'needs_facebook',
    account_id: null,
    username: null,
    connected_at: null,
    enabled: false,
    driver: 'log',
    webhook_url: 'https://portal.smartjunior.com.bd/api/v1/webhooks/inbox/instagram',
    webhook_ready: true,
    send_ready: false,
    verified: false,
    last_check: null,
    ...overrides,
});

const pageConnected = channel({
    channel: 'messenger',
    driver: 'messenger',
    account_id: '151784545352643',
    account_id_source: 'settings',
    webhook_ready: true,
    send_ready: true,
    connection: { state: 'connected', reason: null, since: null },
    page_name: 'Smart Junior',
    login_ready: true,
    app_id: '987654321012345',
    app_id_source: 'settings',
});

type Handler = (url: string, init?: RequestInit) => { status: number; body?: unknown } | undefined;

function settingsApi(settings: InboxChannelSettings, extra?: Handler) {
    return mockApi((url, init) => {
        if (url.endsWith('/auth/me')) return { status: 200, body: owner };
        const handled = extra?.(url, init);
        if (handled) return handled;
        if (url.endsWith('/settings/inbox-channels')) return { status: 200, body: settings };
        if (url.includes('/inbox/unread-count')) return { status: 200, body: { count: 0 } };
        return { status: 404 };
    });
}

describe('Integrations › Facebook Page › Instagram', () => {
    it('says to connect Facebook first, and asks for the Instagram permissions unless unticked', async () => {
        const assign = vi.fn();
        vi.spyOn(window, 'location', 'get').mockReturnValue({ ...window.location, assign } as Location);
        const fetchMock = settingsApi(
            { whatsapp: channel({ channel: 'whatsapp' }), messenger: channel({ channel: 'messenger', login_ready: true, app_id: '1', app_id_source: 'settings' }), instagram: instagram() },
            (url, init) => (url.endsWith('/messenger/login') && init?.method === 'POST' ? { status: 200, body: { url: 'https://www.facebook.com/v27.0/dialog/oauth?client_id=1', redirect_uri: 'x' } } : undefined),
        );
        renderApp('/integrations/messenger');

        const card = (await screen.findByRole('heading', { name: 'Instagram' })).closest('section') as HTMLElement;
        expect(within(card).getByText('Connect Facebook first')).toBeTruthy();
        expect(within(card).queryByRole('switch')).toBeNull();

        const box = screen.getByRole('checkbox', { name: /Also ask for Instagram permissions/ }) as HTMLInputElement;
        expect(box.checked).toBe(true);
        expect(screen.getByText(/untick if there is no Instagram account; asking later costs a second sign-in/)).toBeTruthy();
        fireEvent.click(box);
        fireEvent.click(screen.getByRole('button', { name: 'Continue with Facebook' }));

        await waitFor(() => expect(assign).toHaveBeenCalled());
        const body = JSON.parse(String(calls(fetchMock, 'POST', '/messenger/login')[0]?.[1]?.body)) as unknown;
        expect(body).toEqual({ instagram: false });
    });

    it('shows a connected account and switches Instagram replies on through the server', async () => {
        const after: InboxChannelSettings = {
            whatsapp: channel({ channel: 'whatsapp' }),
            messenger: pageConnected,
            instagram: instagram({ state: 'connected', account_id: '17841400000000001', username: 'smartjunior.bd', enabled: true, driver: 'instagram', send_ready: true }),
        };
        const fetchMock = settingsApi(
            { ...after, instagram: { ...after.instagram, enabled: false, driver: 'log' } },
            (url, init) => (url.endsWith('/settings/inbox-channels/instagram') && init?.method === 'PUT' ? { status: 200, body: after } : undefined),
        );
        renderApp('/integrations/messenger');

        const card = (await screen.findByRole('heading', { name: 'Instagram' })).closest('section') as HTMLElement;
        expect(within(card).getByText('Connected as @smartjunior.bd')).toBeTruthy();
        expect(within(card).getByText('Not verified yet: built from Meta’s documentation, and no Instagram account has been connected.')).toBeTruthy();
        const toggle = within(card).getByRole('switch', { name: 'Also answer Instagram messages' });
        expect(toggle.getAttribute('aria-checked')).toBe('false');

        fireEvent.click(toggle);
        await waitFor(() => expect(calls(fetchMock, 'PUT', '/settings/inbox-channels/instagram').length).toBe(1));
        expect(JSON.parse(String(calls(fetchMock, 'PUT', '/settings/inbox-channels/instagram')[0]?.[1]?.body))).toEqual({ enabled: true });
        await waitFor(() => expect(within(card).getByRole('switch', { name: 'Also answer Instagram messages' }).getAttribute('aria-checked')).toBe('true'));
    });

    it('tests the Instagram connection and explains a changed account', async () => {
        const settings: InboxChannelSettings = {
            whatsapp: channel({ channel: 'whatsapp' }),
            messenger: pageConnected,
            instagram: instagram({
                state: 'connected',
                account_id: '17841400000000001',
                username: 'smartjunior.bd',
                last_check: { ok: false, checked_at: new Date().toISOString(), display_name: null, display_number: null, quality_rating: null, error_code: 'account_changed', error_message: null },
            }),
        };
        const fetchMock = settingsApi(settings, (url) =>
            url.endsWith('/instagram/test') ? { status: 200, body: { channel: 'instagram', ok: true, checked_at: new Date().toISOString(), display_name: '@smartjunior.bd', display_number: null, quality_rating: null, error_code: null, error_message: null } } : undefined,
        );
        renderApp('/integrations/messenger');

        const card = (await screen.findByRole('heading', { name: 'Instagram' })).closest('section') as HTMLElement;
        expect(within(card).getByText(/the Facebook Page is now linked to a different Instagram account/)).toBeTruthy();
        fireEvent.click(within(card).getByRole('button', { name: 'Test connection' }));
        await waitFor(() => expect(calls(fetchMock, 'POST', '/settings/inbox-channels/instagram/test').length).toBe(1));
    });
});

describe('Follow-up settings', () => {
    it('offers an Instagram switch, off by default, and saves it', async () => {
        const settings: FollowUpSettings = {
            enabled: false,
            hot: { enabled: true, first_reply_id: null, second_reply_id: null },
            warm: { enabled: true, reply_id: null },
            channels: { whatsapp: true, messenger: true, instagram: false },
            can_update: true,
        };
        const fetchMock = mockApi((url, init) => {
            const method = init?.method ?? 'GET';
            const path = new URL(url, 'http://x').pathname.replace('/api/v1/admin', '');
            if (path === '/auth/me') return { status: 200, body: owner };
            if (path === '/inbox/saved-replies') return { status: 200, body: { data: [], meta: { can_manage_shared: true, can_create_own: true } } };
            if (path === '/inbox/follow-ups/stats') return { status: 200, body: { watching: 0, planned: 0, sent: 0, replied: 0, ordered: 0, days: 14 } };
            if (path === '/inbox/follow-ups/settings' && method === 'GET') return { status: 200, body: settings };
            if (path === '/inbox/follow-ups/settings' && method === 'PUT') return { status: 200, body: { ...settings, ...(JSON.parse(String(init?.body)) as object) } };
            if (path === '/inbox/follow-ups') return { status: 200, body: { data: [], links: {}, meta: { per_page: 25, next_cursor: null, prev_cursor: null } } };
            return { status: 404, body: { type: 'about:blank', title: 'Not found', status: 404 } };
        });
        renderApp('/inbox/follow-ups');

        const card = await screen.findByRole('region', { name: 'Follow-up settings' });
        const box = (await within(card).findByRole('checkbox', { name: 'Instagram' })) as HTMLInputElement;
        expect(box.checked).toBe(false);
        fireEvent.click(box);
        fireEvent.click(within(card).getByRole('button', { name: 'Save follow-ups' }));

        await waitFor(() => expect(calls(fetchMock, 'PUT', '/inbox/follow-ups/settings').length).toBe(1));
        const put = JSON.parse(String(calls(fetchMock, 'PUT', '/inbox/follow-ups/settings')[0]?.[1]?.body)) as { channels: Record<string, boolean> };
        expect(put.channels).toEqual({ whatsapp: true, messenger: true, instagram: true });
    });
});
