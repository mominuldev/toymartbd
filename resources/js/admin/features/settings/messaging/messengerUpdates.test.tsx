import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { MessagingSettings, MessengerTemplateRow } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const owner: Me = { ...viewer, roles: ['super_admin'], permissions: ['dashboard.view', 'settings.view', 'settings.manage_integrations'] };

const saved: MessagingSettings = {
    sms_driver: 'log',
    reve_base_url: null,
    reve_sender_id: null,
    sms_cost_per_segment: '0.26',
    whatsapp_enabled: false,
    whatsapp_driver: 'log',
    messenger_enabled: false,
    reve_api_key_set: false,
    reve_api_key_hint: null,
    reve_api_key_source: null,
    reve_secret_key_set: false,
    reve_secret_key_hint: null,
    reve_secret_key_source: null,
    sources: { sms_driver: 'env', reve_base_url: 'env', reve_sender_id: 'env', sms_cost_per_segment: 'env', whatsapp_enabled: 'env', whatsapp_driver: 'env', messenger_enabled: 'settings' },
};

const row = (key: string, locale: 'en' | 'bn', status: MessengerTemplateRow['status'], error: string | null = null): MessengerTemplateRow => ({
    key,
    locale,
    meta_name: `${key.replace('.', '_')}_3f9a1c07be`,
    status,
    error,
    synced_at: null,
});

function messengerApi() {
    return mockApi((url, init) => {
        const method = init?.method ?? 'GET';
        if (url.endsWith('/auth/me')) return { status: 200, body: owner };
        if (url.endsWith('/settings/messaging') && method === 'PUT') return { status: 200, body: { ...saved, ...(JSON.parse(String(init?.body)) as object) } };
        if (url.endsWith('/settings/messaging')) return { status: 200, body: saved };
        if (url.endsWith('/messenger-templates/sync')) return { status: 200, body: { templates: 4, approved: 3, pending: 0, rejected: 0, failed: 1, problems: [] } };
        if (url.endsWith('/messenger-templates'))
            return {
                status: 200,
                body: { data: [row('order.placed', 'en', 'approved'), row('order.placed', 'bn', 'approved'), row('order.shipped', 'en', 'not_synced'), row('order.shipped', 'bn', 'draft', 'provider_error:100: TAG_SHOULD_BE_MARKETING')] },
            };
        return { status: 404, body: { type: 'x', title: 'Not found', status: 404 } };
    });
}

describe('integrations → messaging → Messenger order updates', () => {
    it('lists each order update per language with Meta’s status and why one was refused', async () => {
        messengerApi();
        renderApp('/integrations/messaging/messenger');

        await screen.findByText('Order confirmation');
        const table = screen.getByRole('table');
        const placed = within(table).getByText('Order confirmation').closest('tr')!;
        expect(within(placed).getAllByText('Approved')).toHaveLength(2);
        const shipped = within(table).getByText('Order shipped').closest('tr')!;
        expect(within(shipped).getByText('Not synced')).toBeTruthy();
        expect(within(shipped).getByText('provider_error:100: TAG_SHOULD_BE_MARKETING')).toBeTruthy();
    });

    it('saves the switch at once with the rest of the saved settings, and syncs on request', async () => {
        const fetchMock = messengerApi();
        renderApp('/integrations/messaging/messenger');

        const toggle = await screen.findByRole('switch', { name: 'Send order updates on Messenger first' });
        expect(toggle.getAttribute('aria-checked')).toBe('false');
        fireEvent.click(toggle);
        await waitFor(() => expect(fetchMock.mock.calls.some(([u, i]) => String(u).endsWith('/settings/messaging') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true));
        const put = fetchMock.mock.calls.find(([u, i]) => String(u).endsWith('/settings/messaging') && (i as RequestInit | undefined)?.method === 'PUT')!;
        expect(JSON.parse(String((put[1] as RequestInit).body))).toMatchObject({ messenger_enabled: true, sms_driver: 'log', whatsapp_enabled: false, reve_api_key: null });

        fireEvent.click(screen.getByRole('button', { name: 'Sync to Messenger' }));
        expect(await screen.findByText('3 of 4 Messenger templates approved.')).toBeTruthy();
    });
});
