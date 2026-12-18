import { cleanup, fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { MessagingSettings, SmsBalance } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const owner: Me = { ...viewer, roles: ['super_admin'], permissions: ['dashboard.view', 'settings.view', 'settings.manage_integrations'] };

const saved: MessagingSettings = {
    sms_driver: 'reve',
    reve_base_url: 'https://smpp.ajuratech.com:7790',
    reve_sender_id: '8809612345678',
    sms_cost_per_segment: '0.26',
    whatsapp_enabled: false,
    whatsapp_driver: 'log',
    messenger_enabled: false,
    reve_api_key_set: true,
    reve_api_key_hint: '••••1234',
    reve_api_key_source: 'settings',
    reve_secret_key_set: true,
    reve_secret_key_hint: '••••',
    reve_secret_key_source: 'settings',
    sources: { sms_driver: 'settings', reve_base_url: 'settings', reve_sender_id: 'settings', sms_cost_per_segment: 'settings', whatsapp_enabled: 'env', whatsapp_driver: 'env', messenger_enabled: 'env' },
};

const balance = (over: Partial<SmsBalance> = {}): SmsBalance => ({
    driver: 'reve',
    status: 'available',
    amount: '124300.5',
    error: null,
    checked_at: new Date().toISOString(),
    ...over,
});

function api(settings: MessagingSettings, responses: { status: number; body?: unknown }[]) {
    let call = 0;
    return mockApi((url) => {
        if (url.endsWith('/auth/me')) return { status: 200, body: owner };
        if (url.endsWith('/settings/messaging/balance')) return responses[Math.min(call++, responses.length - 1)]!;
        if (url.endsWith('/settings/messaging')) return { status: 200, body: settings };
        return { status: 404 };
    });
}

describe('integrations → messaging → SMS overview', () => {
    it('shows the live balance, the status and the tariff, and refreshes on demand', async () => {
        const calls = api(saved, [
            { status: 200, body: balance() },
            { status: 200, body: balance({ amount: '99' }) },
        ]);
        renderApp('/integrations/messaging');

        await waitFor(() => expect(screen.getByTestId('sms-balance').textContent).toBe('1,24,300.50'));
        expect(screen.getByText('Ready to send')).toBeTruthy();
        expect(screen.getByText('৳0.26')).toBeTruthy();
        expect(screen.getByText(/As reported by REVE/)).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Refresh balance' }));
        await waitFor(() => expect(screen.getByTestId('sms-balance').textContent).toBe('99'));
        expect(calls.mock.calls.filter(([url]) => String(url).endsWith('/balance')).length).toBe(2);
    });

    it('shows a provider failure as itself, never as zero', async () => {
        api(saved, [{ status: 200, body: balance({ status: 'unavailable', amount: null, error: 'reve 109: Invalid api key/secret key' }) }]);
        renderApp('/integrations/messaging');

        expect(await screen.findByText('Could not check')).toBeTruthy();
        expect(screen.getByText('reve 109: Invalid api key/secret key')).toBeTruthy();
        expect(screen.getByTestId('sms-balance').textContent).not.toMatch(/\d/);
    });

    it('says what is missing when REVE is not fully set up', async () => {
        api({ ...saved, reve_secret_key_set: false, reve_secret_key_hint: null, reve_secret_key_source: null }, [
            { status: 200, body: balance({ status: 'not_configured', amount: null, error: 'reve driver is not configured: secret_key is missing.' }) },
        ]);
        renderApp('/integrations/messaging');

        expect(await screen.findByText('Setup needed')).toBeTruthy();
        expect(screen.getByText('Add the missing details below: secret key.')).toBeTruthy();
        expect(await screen.findByText('Not connected')).toBeTruthy();
    });

    it('explains each provider and has no refresh for one without a balance', async () => {
        api({ ...saved, sms_driver: 'log' }, [{ status: 200, body: balance({ driver: 'log', status: 'unsupported', amount: null }) }]);
        renderApp('/integrations/messaging');

        expect(await screen.findByText('Not available')).toBeTruthy();
        expect(screen.getByText('Not sending')).toBeTruthy();
        expect((screen.getByRole('radio', { name: /Log only/ }) as HTMLInputElement).checked).toBe(true);
        expect(screen.getByText(/nobody receives them/)).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Refresh balance' })).toBeNull();
    });

    it('reads in Bangla', async () => {
        api(saved, [{ status: 200, body: balance() }]);
        renderApp('/integrations/messaging', { locale: 'bn' });

        expect(await screen.findByText('পাঠানোর জন্য প্রস্তুত')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'ব্যালেন্স রিফ্রেশ করুন' })).toBeTruthy();
    });
});

describe('integrations → messaging → test connection', () => {
    it('checks the saved keys without sending an SMS and says it is connected', async () => {
        const calls = api(saved, [{ status: 200, body: balance() }]);
        renderApp('/integrations/messaging');

        fireEvent.click(await screen.findByRole('button', { name: 'Test connection' }));

        expect(await screen.findByText('Connected to REVE')).toBeTruthy();
        expect(calls.mock.calls.some(([url]) => String(url).endsWith('/settings/messaging/test'))).toBe(false);
    });

    it('shows REVE’s refusal when the keys are wrong', async () => {
        api(saved, [
            { status: 200, body: balance() },
            { status: 200, body: balance({ status: 'unavailable', amount: null, error: 'reve 109: Invalid api key/secret key' }) },
        ]);
        renderApp('/integrations/messaging');

        await waitFor(() => expect(screen.getByTestId('sms-balance').textContent).toBe('1,24,300.50'));
        fireEvent.click(screen.getByRole('button', { name: 'Test connection' }));

        expect(await screen.findByText('Could not connect to REVE')).toBeTruthy();
        expect(screen.getAllByText('reve 109: Invalid api key/secret key').length).toBeGreaterThan(0);
    });

    it('reads in Bangla', async () => {
        api(saved, [{ status: 200, body: balance() }]);
        renderApp('/integrations/messaging', { locale: 'bn' });

        fireEvent.click(await screen.findByRole('button', { name: 'সংযোগ পরীক্ষা করুন' }));
        expect(await screen.findByText('REVE-এর সাথে সংযুক্ত')).toBeTruthy();
    });
});
