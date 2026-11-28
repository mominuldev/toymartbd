import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import type { Me } from '@/features/auth/api';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Campaign, Options, Overview, Reach } from './api';
import { toInput } from './NewCampaignPage';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const marketer: Me = { ...viewer, roles: ['manager'], permissions: ['dashboard.view', 'marketing.view', 'marketing.manage', 'marketing.send_campaigns'] };
const builder: Me = { ...viewer, roles: ['content_editor'], permissions: ['dashboard.view', 'marketing.view', 'marketing.manage'] };
const reader: Me = { ...viewer, roles: ['viewer'], permissions: ['dashboard.view', 'marketing.view'] };

const overview: Overview = {
    from: '2026-11-08',
    to: '2026-12-07',
    kpis: { sent: 1284, sent_whatsapp: 812, sent_sms: 472, clicked: null, links_opened: 7, recovered_orders: 38, revenue_recovered: '96450.00', cost: '1020.00', cost_per_order: '26.84' },
    audiences: [
        { audience: 'abandoned_cart', available: true, status: 'live', size: 46, reachable: 19, channels: ['sms'], delay: { unit: 'hours', min: 1, max: 48, default: 2 }, segment_days: null, cart_max_age_hours: 48, paused_by: null, paused_at: null, performance: { sent: 19, clicked: null, links_opened: 7, orders: 9, revenue: '24610.00' } },
        { audience: 'lapsed', available: true, status: 'live', size: 1030, reachable: 412, channels: ['whatsapp'], delay: { unit: 'days', min: 30, max: 730, default: 90 }, segment_days: 180, cart_max_age_hours: 48, paused_by: null, paused_at: null, performance: { sent: 412, clicked: null, links_opened: null, orders: 14, revenue: '38900.00' } },
        { audience: 'birthday', available: true, status: 'live', size: 63, reachable: 41, channels: ['whatsapp', 'sms'], delay: { unit: 'days', min: 1, max: 30, default: 14 }, segment_days: null, cart_max_age_hours: 48, paused_by: null, paused_at: null, performance: { sent: 41, clicked: null, links_opened: null, orders: 9, revenue: '21740.00' } },
        { audience: 'vip_at_risk', available: true, status: 'paused', size: 88, reachable: 52, channels: ['whatsapp'], delay: { unit: 'days', min: 30, max: 730, default: 90 }, segment_days: 90, cart_max_age_hours: 48, paused_by: 'Mominul Islam', paused_at: '2026-11-20T06:00:00Z', performance: { sent: 0, clicked: null, links_opened: null, orders: 0, revenue: '0.00' } },
        { audience: 'back_in_stock', available: false, status: 'unavailable', size: null, reachable: null, channels: [], delay: { unit: 'days', min: 30, max: 730, default: 90 }, segment_days: null, cart_max_age_hours: 48, paused_by: null, paused_at: null, performance: null },
        { audience: 'viewed_not_bought', available: false, status: 'unavailable', size: null, reachable: null, channels: [], delay: { unit: 'days', min: 30, max: 730, default: 90 }, segment_days: null, cart_max_age_hours: 48, paused_by: null, paused_at: null, performance: null },
    ],
    automations: {
        cart_recovery: { enabled: true, sent: 19, links_opened: 7, orders: 9, revenue: '24610.00', cost: '18.00' },
        birthday: { enabled: true, channel: 'sms', sent: 41, cost: '61.00' },
    },
    channels: {
        whatsapp: { enabled: false, approved: 2, pending: 1, rate_confirmed: false },
        sms: { driver: 'reve', cost_per_segment: '0.26', marketing_templates: 1 },
        email: { available: false, customers_with_email_percent: 9 },
        meta_audience: { connected: false },
    },
    guardrails: { quiet_from: '21:00', quiet_to: '09:00', frequency_cap_days: 7, attribution_days: 7 },
    campaign_count: 1,
    generated_at: '2026-12-07T08:10:00Z',
};

const campaign: Campaign = {
    id: 4,
    name: 'Win back · 90 days',
    audience: 'lapsed',
    filters: { last_order: 'any', district_id: null, min_lifetime_value: null },
    channel: 'whatsapp',
    template_key: 'custom.win_back',
    template_name: 'Win back',
    coupon_id: null,
    coupon_code: null,
    utm_campaign: 'winback-90',
    link: 'https://smartjunior.com.bd/?utm_source=whatsapp&utm_medium=retargeting&utm_campaign=winback-90',
    timing: 'trigger',
    delay: 180,
    delay_unit: 'days',
    send_on: null,
    window_from: '10:00',
    window_to: '20:00',
    frequency_cap_days: 7,
    stop_on_order: true,
    stop_on_reply: true,
    status: 'live',
    blocker: null,
    scheduled_at: '2026-12-01T05:00:00Z',
    paused_at: null,
    paused_by: null,
    last_run_at: null,
    created_at: '2026-12-01T05:00:00Z',
    stats: { sent: 412, queued: 0, delivered: 380, clicked: null, orders: 14, delivered_orders: 12, revenue: '38900.00', cost: '612.00' },
};

const options: Options = {
    templates: [{ key: 'custom.win_back', channel: 'sms', name_en: 'Win back', name_bn: 'ফিরে আসুন', is_active: true, whatsapp_status: null, segments_en: 1, segments_bn: 2 }],
    coupons: [{ id: 3, code: 'WELCOMEBACK10' }],
    districts: [{ id: 1, name: 'Dhaka', name_bn: 'ঢাকা' }],
    audiences: [
        { audience: 'lapsed', available: true, allows_once: true, delay: { unit: 'days', min: 30, max: 730, default: 90 } },
        { audience: 'abandoned_cart', available: true, allows_once: false, delay: { unit: 'hours', min: 1, max: 48, default: 2 } },
        { audience: 'back_in_stock', available: false, allows_once: false, delay: { unit: 'days', min: 30, max: 730, default: 90 } },
    ],
    frequency_cap_floor: 7,
    window: { from: '10:00', to: '20:00' },
};

const reach: Reach = {
    in_audience: 1030,
    reachable: 412,
    no_consent: 540,
    opted_out: 61,
    recently_messaged: 17,
    unreachable: 0,
    with_email: 37,
    frequency_cap_days: 7,
    estimated_cost: '214.24',
    rate_confirmed: true,
    first_send_at: '2026-12-08T04:00:00Z',
    blocker: null,
    link: 'https://smartjunior.com.bd/?utm_source=sms&utm_medium=retargeting&utm_campaign=win-back',
    preview: { bn: 'রুমানা, নতুন খেলনা এসেছে! কোড WELCOMEBACK10।', en: 'Rumana, new toys just arrived! Code WELCOMEBACK10.', sample_name: { bn: 'রুমানা', en: 'Rumana' } },
    counted_at: '2026-12-07T08:28:00Z',
};

type Call = { url: string; method: string; body: unknown };

function retargetingApi(me: Me, overrides: { overview?: Partial<Overview>; campaigns?: Campaign[]; reach?: Partial<Reach>; overviewStatus?: number } = {}) {
    const calls: Call[] = [];
    const fetchMock = mockApi((url, init) => {
        const method = String(init?.method ?? 'GET');
        calls.push({ url, method, body: init?.body ? JSON.parse(String(init.body)) : null });
        if (url.endsWith('/auth/me')) return { status: 200, body: me };
        if (url.includes('/retargeting/overview')) return overrides.overviewStatus ? { status: overrides.overviewStatus, body: { type: 'x', title: 'Server error', status: 500 } } : { status: 200, body: { ...overview, ...overrides.overview } };
        if (url.includes('/retargeting/options')) return { status: 200, body: options };
        if (url.includes('/retargeting/reach')) return { status: 200, body: { ...reach, ...overrides.reach } };
        if (url.includes('/retargeting/test')) return { status: 200, body: { accepted: true, channel: 'sms', recipient: '018****3344', error: null } };
        if (/\/retargeting\/campaigns\/\d+\/schedule$/.test(url)) return { status: 200, body: { ...campaign, status: 'live' } };
        if (/\/retargeting\/campaigns\/\d+\/pause$/.test(url)) return { status: 200, body: { ...campaign, status: 'paused' } };
        if (url.endsWith('/retargeting/campaigns') && method === 'POST') return { status: 201, body: { ...campaign, id: 9, status: 'draft' } };
        if (url.includes('/retargeting/campaigns')) return { status: 200, body: { data: overrides.campaigns ?? [campaign], links: {}, meta: { next_cursor: null } } };
        return { status: 404 };
    });
    return { calls, fetchMock };
}

describe('Retargeting overview (B · 52)', () => {
    it('shows the consent notice, server KPIs, six audiences with two not available, and the campaigns table', async () => {
        retargetingApi(marketer);
        renderApp('/marketing/retargeting');

        expect(await screen.findByRole('heading', { level: 1, name: 'Retargeting' })).toBeTruthy();
        expect(screen.getByText(/Retargeting messages are marketing/)).toBeTruthy();
        expect(await screen.findByText('1,284')).toBeTruthy();
        expect(screen.getByText('WhatsApp 812 · SMS 472')).toBeTruthy();
        expect(screen.getByText('Placed within 7 days of a message')).toBeTruthy();
        expect(screen.getByText('Delivered orders only')).toBeTruthy();

        const audiences = screen.getByRole('region', { name: 'Audiences' });
        expect(within(audiences).getAllByRole('article')).toHaveLength(6);
        expect(within(audiences).getByText('1,030 in segment · 412 opted in')).toBeTruthy();
        expect(within(audiences).getByText('No order for 180+ days (segment “lapsed”)')).toBeTruthy();
        expect(within(audiences).getAllByText('Not available yet')).toHaveLength(2);
        expect(within(audiences).getByText('Needs a notify-me list on the product page')).toBeTruthy();
        expect(within(audiences).getByText(/Paused by Mominul Islam on 20 Nov/)).toBeTruthy();

        const table = screen.getByRole('table');
        expect(within(table).getByText('Win back · 90 days')).toBeTruthy();
        expect(within(table).getByText('Cart reminder')).toBeTruthy();
        expect(within(table).getByText('412')).toBeTruthy();
        // Guardrails come from the server: quiet hours and the store-wide cap.
        expect(screen.getByText('Quiet hours 21:00–09:00, Dhaka time')).toBeTruthy();
        expect(screen.getByText('At most 1 marketing message per customer per 7 days, across all campaigns')).toBeTruthy();
        expect(screen.getByText('Only 9% of customers have an email address. Campaign email is not built yet.')).toBeTruthy();
    });

    it('shows "No campaigns yet" with three consented audiences, and hides New campaign from a reader', async () => {
        retargetingApi(reader, { campaigns: [], overview: { campaign_count: 0 } });
        renderApp('/marketing/retargeting');

        expect(await screen.findByText('No campaigns yet')).toBeTruthy();
        expect(screen.getByText('Lapsed buyers · 412')).toBeTruthy();
        expect(screen.getByText('Child’s birthday · 41')).toBeTruthy();
        expect(screen.getByText('Abandoned cart · 19')).toBeTruthy();
        expect(screen.queryByRole('link', { name: 'New campaign' })).toBeNull();
    });

    it('warns that WhatsApp campaigns are paused while WhatsApp Business is not connected', async () => {
        retargetingApi(marketer);
        renderApp('/marketing/retargeting');
        expect(await screen.findByText('WhatsApp Business is not connected. WhatsApp campaigns are paused; SMS campaigns keep running.')).toBeTruthy();
    });

    it('says when the figures failed to load, with a retry', async () => {
        retargetingApi(marketer, { overviewStatus: 500 });
        renderApp('/marketing/retargeting');
        expect(await screen.findByText('Could not load campaign figures.')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Retry' })).toBeTruthy();
    });

    it('pauses a live campaign from its row menu', async () => {
        const { calls } = retargetingApi(marketer);
        renderApp('/marketing/retargeting');
        fireEvent.click(await screen.findByRole('button', { name: 'Actions for Win back · 90 days' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Pause' }));
        await waitFor(() => expect(calls.some((c) => c.method === 'POST' && c.url.endsWith('/retargeting/campaigns/4/pause'))).toBe(true));
    });
});

describe('New campaign (B · 53)', () => {
    it('counts reach on the server and shows the split, the preview in both languages and the estimate', async () => {
        const { calls } = retargetingApi(marketer);
        renderApp('/marketing/retargeting/new');

        expect(await screen.findByRole('heading', { level: 1, name: 'New campaign' })).toBeTruthy();
        expect(await screen.findByText('customers will receive it')).toBeTruthy();
        expect(screen.getByText('540 no marketing consent')).toBeTruthy();
        expect(screen.getByText('61 opted out')).toBeTruthy();
        expect(screen.getByText('17 messaged in the last 7 days')).toBeTruthy();
        expect(screen.getByText('রুমানা, নতুন খেলনা এসেছে! কোড WELCOMEBACK10।')).toBeTruthy();
        expect(screen.getByText('Rumana, new toys just arrived! Code WELCOMEBACK10.')).toBeTruthy();
        expect(screen.getByText('Recipients now').parentElement?.textContent).toContain('412');

        const reachCall = calls.find((c) => c.url.endsWith('/retargeting/reach'));
        expect(reachCall?.body).toMatchObject({ audience: 'lapsed', channel: 'sms', timing: 'trigger', frequency_cap_days: 7 });

        // Unavailable audiences and channels cannot be picked.
        expect((screen.getByRole('radio', { name: /Back in stock/ }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('radio', { name: /Viewed, not bought/ }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('radio', { name: /Email/ }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('radio', { name: /Meta custom audience/ }) as HTMLButtonElement).disabled).toBe(true);
    });

    it('keeps Schedule off when nobody can be reached, and offers SMS from WhatsApp', async () => {
        retargetingApi(marketer, { reach: { reachable: 0, no_consent: 61, opted_out: 27, recently_messaged: 0, in_audience: 88 } });
        renderApp('/marketing/retargeting/new');

        expect(await screen.findByText('Nobody can be messaged')).toBeTruthy();
        expect((screen.getByRole('button', { name: 'Schedule campaign' }) as HTMLButtonElement).disabled).toBe(true);
        fireEvent.click(screen.getByRole('radio', { name: /WhatsApp marketing template/ }));
        fireEvent.click(await screen.findByRole('button', { name: 'Switch to SMS' }));
        expect((screen.getByRole('radio', { name: /^SMS/ }) as HTMLInputElement).checked).toBe(true);
    });

    it('saves a draft through the API and schedules only with send permission', async () => {
        const { calls } = retargetingApi(builder);
        renderApp('/marketing/retargeting/new');
        await screen.findByText('customers will receive it');
        fireEvent.change(screen.getByLabelText('Template'), { target: { value: 'custom.win_back' } });
        expect((screen.getByRole('button', { name: 'Schedule campaign' }) as HTMLButtonElement).disabled).toBe(true); // no marketing.send_campaigns

        fireEvent.click(screen.getByRole('button', { name: 'Save draft' }));
        await waitFor(() => expect(calls.some((c) => c.method === 'POST' && c.url.endsWith('/retargeting/campaigns'))).toBe(true));
        const saved = calls.find((c) => c.method === 'POST' && c.url.endsWith('/retargeting/campaigns'));
        expect(saved?.body).toMatchObject({ name: 'Lapsed buyers', template_key: 'custom.win_back', channel: 'sms' });
        expect(calls.some((c) => c.url.includes('/schedule'))).toBe(false);
    });

    it('sends a test to the staff number in the preview language', async () => {
        const { calls } = retargetingApi(marketer);
        renderApp('/marketing/retargeting/new');
        await screen.findByText('customers will receive it');
        fireEvent.change(screen.getByLabelText('Template'), { target: { value: 'custom.win_back' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send a test to my phone' }));
        fireEvent.change(screen.getByLabelText('Your mobile number'), { target: { value: '01811223344' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send test' }));
        await waitFor(() => expect(calls.some((c) => c.url.endsWith('/retargeting/test'))).toBe(true));
        expect(calls.find((c) => c.url.endsWith('/retargeting/test'))?.body).toMatchObject({ phone: '01811223344', locale: 'bn', template_key: 'custom.win_back' });
    });

    it('builds the request body without computing money, and never sends email', () => {
        const body = toInput(
            {
                name: '',
                audience: 'lapsed',
                last_order: '180_365',
                district_id: '1',
                min_ltv: '2,000',
                channel: 'email',
                template_key: '',
                coupon_id: '3',
                timing: 'once',
                delay: '180',
                send_on: '2026-12-10',
                window: '12:00-18:00',
                cap: '14',
                stop_on_order: true,
                stop_on_reply: false,
            },
            'Lapsed buyers',
        );
        expect(body).toMatchObject({
            name: 'Lapsed buyers',
            channel: 'sms',
            filters: { last_order: '180_365', district_id: 1, min_lifetime_value: '2000' },
            coupon_id: 3,
            delay: null,
            send_on: '2026-12-10',
            window_from: '12:00',
            window_to: '18:00',
            frequency_cap_days: 14,
            stop_on_reply: false,
        });
    });

    it('renders in Bangla with Western digits', async () => {
        retargetingApi(marketer);
        renderApp('/marketing/retargeting', { locale: 'bn' });
        expect(await screen.findByRole('heading', { level: 1, name: 'রিটার্গেটিং' })).toBeTruthy();
        expect(await screen.findByText('1,284')).toBeTruthy();
        expect(screen.getByText('সেগমেন্টে 1,030 · 412 জন সম্মতি দিয়েছেন')).toBeTruthy();
    });
});
