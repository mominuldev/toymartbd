import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import { createQueryClient } from '@/lib/queryClient';
import { I18nProvider } from '@/i18n/I18nProvider';
import { ToastProvider } from '@/components/ui/Toast';
import type { Me } from '@/features/auth/api';
import type { CustomerLoyalty, LoyaltyEntry, LoyaltyOverview, LoyaltySettings } from './api';
import { CustomerLoyaltyCard } from './CustomerLoyaltyPanel';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const owner: Me = { ...viewer, name: 'Mominul Islam', roles: ['super_admin'], permissions: ['dashboard.view', 'customers.view', 'loyalty.view', 'loyalty.adjust', 'settings.update', 'audit.view', 'orders.create'] };
const reader: Me = { ...viewer, roles: ['viewer'], permissions: ['dashboard.view', 'customers.view', 'loyalty.view'] };

const tiers: LoyaltySettings['tiers'] = [
    { code: 'member', name_en: 'Member', name_bn: 'সদস্য', threshold: '0.00', multiplier: '1', perk_en: null, perk_bn: null },
    { code: 'silver', name_en: 'Silver', name_bn: 'সিলভার', threshold: '8000.00', multiplier: '1.5', perk_en: 'Free gift wrap', perk_bn: 'ফ্রি গিফট র‍্যাপ' },
    { code: 'gold', name_en: 'Gold', name_bn: 'গোল্ড', threshold: '20000.00', multiplier: '2', perk_en: 'Free delivery in Dhaka', perk_bn: 'ঢাকায় ফ্রি ডেলিভারি' },
];

const settings: LoyaltySettings = {
    enabled: true,
    points_per_100: 1,
    rounding: 'down',
    earn_online: true,
    earn_pos: false,
    first_order_bonus_enabled: true,
    first_order_bonus_points: 200,
    adjust_limit_points: 1000,
    tiers,
    saved: false,
    updated_at: null,
    updated_by: null,
    example: { basis: '1950.00', points: 19 },
    redeem_available: false,
    expiry_available: false,
    store_credit_available: false,
    review_bonus_available: false,
};

const entry = (over: Partial<LoyaltyEntry>): LoyaltyEntry => ({
    id: 1,
    type: 'earned',
    points: 120,
    balance_after: 4660,
    basis_amount: '6000.00',
    source_type: 'order',
    order: { id: 133, number: 'TMB-26-00133' },
    tier_code: 'gold',
    multiplier: '2.00',
    reason: null,
    note: null,
    created_by: null,
    customer: { id: 5, name: 'Farhana Yasmin' },
    occurred_on: '2026-11-26',
    created_at: '2026-11-26T08:31:00+00:00',
    ...over,
});

const overview: LoyaltyOverview = {
    enabled: true,
    saved: false,
    members: 142,
    customers_with_delivered: 184,
    members_share_percent: 77,
    points_outstanding: 86420,
    repeat_rate: { overall_percent: 34, members_percent: 41, others_percent: 22 },
    tiers: tiers.map((tier, i) => ({ ...tier, members: [98, 32, 12][i] ?? 0, share_percent: [69, 23, 8][i] ?? 0 })),
    flow: { from: '2026-10-30', to: '2026-11-28', issued: 14260, reversed: -340, adjusted: 600, net: 14520 },
    top_members: [{ customer_id: 5, name: 'Farhana Yasmin', phone_masked: '01711•••482', tier: 'gold', points_balance: 4860, spend_12m: '48600.00', last_order_at: '2026-11-26T10:00:00+00:00', last_activity_at: null }],
    recent: [entry({ id: 9 }), entry({ id: 8, type: 'adjusted', points: 200, reason: 'goodwill_late_delivery', created_by: { id: 1, name: 'Mominul Islam' }, order: null, customer: { id: 6, name: 'Jahangir Alam' } })],
};

const loyalty: CustomerLoyalty = {
    customer_id: 5,
    member: true,
    enabled: true,
    points_balance: 4860,
    points_earned: 5040,
    points_reversed: 180,
    points_adjusted: 0,
    spend_12m: '48600.00',
    tier: tiers[2] ?? tiers[0]!,
    next_tier: null,
    to_next_tier: null,
    progress_percent: 100,
    last_activity_at: null,
    adjust_limit_points: 1000,
    can_exceed_limit: false,
};

const profile = {
    id: 5,
    name: 'Farhana Yasmin',
    pii_masked: true,
    phone: '01711•••482',
    email: null,
    has_account: true,
    children_count: 0,
    children: null,
    preferred_language: 'bn',
    source: 'web',
    status: 'active',
    tags: [],
    segment: 'vip',
    created_at: '2025-03-14T10:00:00+00:00',
    first_order_at: null,
    last_order_at: null,
    stats: { orders_count: 15, delivered_orders_count: 14, returned_orders_count: 1, cancelled_orders_count: 0, lifetime_value: '48600.00', delivered_revenue: '48600.00', refunds: '0.00', average_order_value: null, delivery_success_rate: null },
    addresses: [{ id: 1, area: 'Mirpur' }],
    orders: [],
    orders_truncated: false,
    risk: null,
    notes_count: 0,
    pinned_note: null,
};

function loyaltyApi(me: Me, over: { overview?: LoyaltyOverview; loyalty?: CustomerLoyalty; ledger?: LoyaltyEntry[] } = {}) {
    return mockApi((url, init) => {
        if (url.endsWith('/auth/me')) return { status: 200, body: me };
        if (url.endsWith('/loyalty/overview')) return { status: 200, body: over.overview ?? overview };
        if (url.endsWith('/loyalty/settings') && init?.method === 'PUT') {
            const sent = JSON.parse(String(init.body)) as { points_per_100: number };
            return { status: 200, body: { ...settings, points_per_100: sent.points_per_100, saved: true, updated_at: '2026-11-28T08:00:00+00:00', updated_by: { id: 7, name: 'Mominul Islam' } } };
        }
        if (url.endsWith('/loyalty/settings')) return { status: 200, body: settings };
        if (url.endsWith('/customers/5/loyalty/adjustments')) return { status: 201, body: { ...loyalty, points_balance: 5060 } };
        if (url.includes('/customers/5/loyalty/ledger')) return { status: 200, body: { data: over.ledger ?? [entry({})], meta: { next_cursor: null, total: 1 } } };
        if (url.endsWith('/customers/5/loyalty')) return { status: 200, body: over.loyalty ?? loyalty };
        if (url.endsWith('/customers/5')) return { status: 200, body: profile };
        if (url.includes('/loyalty/members')) return { status: 200, body: { data: overview.top_members, meta: { current_page: 1, last_page: 1, total: 1 } } };
        if (url.includes('/loyalty/ledger')) return { status: 200, body: { data: overview.recent, meta: { next_cursor: null } } };
        return { status: 404 };
    });
}

describe('loyalty overview (B · 49)', () => {
    it('shows the server’s figures, tiers, flow, top members and recent activity', async () => {
        loyaltyApi(owner);
        renderApp('/customers/loyalty');

        expect(await screen.findByRole('heading', { name: 'Loyalty & store credit' })).toBeTruthy();
        expect(await screen.findByText('86,420')).toBeTruthy();
        expect(screen.getByText('77% of customers with a delivered order')).toBeTruthy();
        expect(screen.getByText('Members 41% · everyone else 22%')).toBeTruthy();
        expect(screen.getByText('34%')).toBeTruthy();
        expect(screen.getByText('1 point per ৳100')).toBeTruthy();
        expect(screen.getByText('98 members · 69%')).toBeTruthy();
        expect(screen.getByText('+14,260 pts')).toBeTruthy();
        expect(screen.getByText('+14,520 pts')).toBeTruthy();
        // Earn only: redeeming, expiry and store credit are never shown as numbers.
        expect(screen.getAllByText('Coming later').length).toBeGreaterThanOrEqual(4);
        expect(screen.getByText('Store credit isn’t built yet')).toBeTruthy();
        const top = screen.getByRole('region', { name: 'Top members' });
        expect(within(top).getByText('Farhana Yasmin')).toBeTruthy();
        expect(within(top).getByText('01711•••482')).toBeTruthy();
        expect(within(top).getByText('Gold')).toBeTruthy();
        const recent = screen.getByRole('region', { name: 'Recent activity' });
        expect(within(recent).getByText('TMB-26-00133 delivered')).toBeTruthy();
        expect(within(recent).getByText('Goodwill — late delivery · by Mominul Islam')).toBeTruthy();
        expect(screen.getByRole('link', { name: /^Members\s*142$/ }).getAttribute('href')).toBe('/customers/loyalty/members');
    });

    it('offers to set up the program while it is off and nobody has earned (B · 54)', async () => {
        loyaltyApi(owner, { overview: { ...overview, enabled: false, members: 0, top_members: [], recent: [] } });
        renderApp('/customers/loyalty');

        expect(await screen.findByText('Set up a loyalty program')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Set up program' }).getAttribute('href')).toBe('/customers/loyalty/settings');
    });

    it('renders in Bangla with Western digits', async () => {
        loyaltyApi(owner);
        renderApp('/customers/loyalty', { locale: 'bn' });

        expect(await screen.findByRole('heading', { name: 'লয়্যালটি ও স্টোর ক্রেডিট' })).toBeTruthy();
        expect(await screen.findByText('86,420')).toBeTruthy();
        expect(screen.getByText('প্রতি ৳100-এ 1 পয়েন্ট')).toBeTruthy();
    });
});

describe('loyalty program settings (B · 50)', () => {
    it('lists the unsaved changes and saves the generated-schema body', async () => {
        const calls = loyaltyApi(owner);
        renderApp('/customers/loyalty/settings');

        const per100 = (await screen.findByLabelText('Points per ৳100')) as HTMLInputElement;
        expect(per100.value).toBe('1');
        expect(screen.getByText('৳1950 earns 19 points with the saved settings.')).toBeTruthy();
        expect(screen.getByText('Not saved yet — the sample values apply')).toBeTruthy();
        expect(screen.getByRole('region', { name: 'Redeeming' }).textContent).toContain('Coming later');

        fireEvent.change(per100, { target: { value: '2' } });
        fireEvent.change(screen.getByLabelText('Silver qualifies from'), { target: { value: '9000' } });
        const unsaved = screen.getByRole('region', { name: 'Unsaved changes' });
        expect(within(unsaved).getByText('2 changes')).toBeTruthy();
        expect(within(unsaved).getByText('Silver · from')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
        await waitFor(() => expect(screen.getByText('Loyalty program saved')).toBeTruthy());
        const put = calls.mock.calls.find(([url, init]) => String(url).endsWith('/loyalty/settings') && (init as RequestInit | undefined)?.method === 'PUT');
        const body = JSON.parse(String((put?.[1] as RequestInit).body)) as Record<string, unknown> & { tiers: { threshold: string }[] };
        expect(body.points_per_100).toBe(2);
        expect(body.rounding).toBe('down');
        expect(body.tiers[1]?.threshold).toBe('9000');
        expect('earn_online' in body).toBe(false);
    });

    it('is read-only without settings.update', async () => {
        loyaltyApi(reader);
        renderApp('/customers/loyalty/settings');

        expect(((await screen.findByLabelText('Points per ৳100')) as HTMLInputElement).disabled).toBe(true);
        expect(screen.queryByRole('button', { name: 'Save changes' })).toBeNull();
        expect(screen.getByRole('switch', { name: 'Loyalty program' }).hasAttribute('disabled')).toBe(true);
    });
});

describe('customer loyalty (B · 51)', () => {
    it('shows balances and the ledger, and adjusts with a reason and an Idempotency-Key', async () => {
        const calls = loyaltyApi(owner);
        renderApp('/customers/5/loyalty');

        expect(await screen.findByRole('heading', { name: 'Farhana Yasmin' })).toBeTruthy();
        expect(await screen.findByText('5,040 earned · 180 taken back')).toBeTruthy();
        expect(screen.getAllByText('4,860').length).toBeGreaterThan(0);
        const ledger = await screen.findByRole('region', { name: 'Points & credit ledger' });
        expect(within(ledger).getByText('TMB-26-00133 delivered')).toBeTruthy();
        expect(within(ledger).getByText('+120')).toBeTruthy();
        expect(within(ledger).getByText('4,660 pts')).toBeTruthy();

        const panel = screen.getByRole('form', { name: 'Adjust balance' });
        expect(within(panel).getByRole('button', { name: 'Store credit' }).hasAttribute('disabled')).toBe(true);
        fireEvent.change(within(panel).getByLabelText('Points'), { target: { value: '200' } });
        fireEvent.change(within(panel).getByLabelText('Reason'), { target: { value: 'goodwill_late_delivery' } });
        fireEvent.change(within(panel).getByLabelText('Note for the log'), { target: { value: 'Rider 2 days late' } });
        expect(within(panel).getByText('5,060 points')).toBeTruthy();
        fireEvent.click(within(panel).getByRole('button', { name: 'Add 200 points' }));

        await waitFor(() => expect(screen.getByText('200 points added')).toBeTruthy());
        const post = calls.mock.calls.find(([url]) => String(url).endsWith('/loyalty/adjustments'));
        const init = post?.[1] as RequestInit;
        expect(JSON.parse(String(init.body))).toEqual({ direction: 'add', points: 200, reason: 'goodwill_late_delivery', note: 'Rider 2 days late' });
        expect((init.headers as Record<string, string>)['Idempotency-Key']).toBeTruthy();
    });

    it('asks for a reason before sending', async () => {
        const calls = loyaltyApi(owner);
        renderApp('/customers/5/loyalty');

        const panel = await screen.findByRole('form', { name: 'Adjust balance' });
        fireEvent.change(within(panel).getByLabelText('Points'), { target: { value: '50' } });
        fireEvent.click(within(panel).getByRole('button', { name: 'Add 50 points' }));
        expect(await within(panel).findByText('Choose a reason.')).toBeTruthy();
        expect(calls.mock.calls.some(([url]) => String(url).endsWith('/loyalty/adjustments'))).toBe(false);
    });

    it('has no adjust panel without loyalty.adjust, and says when there are no points yet (B · 54)', async () => {
        loyaltyApi(reader, { loyalty: { ...loyalty, member: false, points_balance: 0, points_earned: 0, points_reversed: 0, spend_12m: '0.00', tier: tiers[0]! } });
        renderApp('/customers/5/loyalty');

        expect(await screen.findByText('No points yet')).toBeTruthy();
        expect(screen.getByText('Farhana Yasmin earns the first points when an order is delivered.')).toBeTruthy();
        expect(screen.queryByRole('form', { name: 'Adjust balance' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Adjust balance' })).toBeNull();
    });
});

describe('CustomerLoyaltyCard (B · 55 rail)', () => {
    it('summarises the tier and balance and links to the loyalty screen', async () => {
        loyaltyApi(owner);
        const client = createQueryClient();
        render(
            <QueryClientProvider client={client}>
                <I18nProvider initialLocale="en">
                    <ToastProvider>
                        <MemoryRouter>
                            <CustomerLoyaltyCard customerId={5} />
                        </MemoryRouter>
                    </ToastProvider>
                </I18nProvider>
            </QueryClientProvider>,
        );

        expect(await screen.findByText('4,860')).toBeTruthy();
        expect(screen.getByText('Gold')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Open' }).getAttribute('href')).toBe('/customers/5/loyalty');
    });
});

describe('store credit tab', () => {
    it('says store credit is not built', async () => {
        loyaltyApi(owner);
        renderApp('/customers/loyalty/store-credit');
        expect(await screen.findByText('Store credit isn’t built yet')).toBeTruthy();
    });
});
