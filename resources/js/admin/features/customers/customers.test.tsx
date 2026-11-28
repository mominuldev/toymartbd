import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { ActivityEvent, ActivityPage, CustomerCourierRecord, CustomerList, CustomerNote, CustomerProfile, CustomerRow, MessageConsents } from './api';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const operator: Me = {
    ...viewer,
    roles: ['order_operator'],
    permissions: ['dashboard.view', 'orders.view', 'orders.create', 'customers.view', 'customers.update', 'customers.view_pii', 'risk.view', 'reports.view', 'inbox.view'],
};
const reader: Me = { ...viewer, permissions: ['dashboard.view', 'customers.view'] };

const row = (over: Partial<CustomerRow> = {}): CustomerRow => ({
    id: 1,
    name: 'Jahangir Alam',
    phone_masked: '017****8046',
    has_account: true,
    source: 'web',
    tags: [],
    district: 'Dhaka',
    orders_count: 6,
    delivered_orders_count: 6,
    lifetime_value: '24380.00',
    segment: 'vip',
    risk: { score: 5, level: 'low', status: 'normal' },
    last_order_at: '2026-11-02T04:00:00+00:00',
    created_at: '2026-02-12T04:00:00+00:00',
    ...over,
});

const list: CustomerList = {
    data: [row(), row({ id: 2, name: 'Shahriar Kabir', phone_masked: '017****2318', segment: 'at_risk', lifetime_value: '4900.00', risk: { score: 80, level: 'high', status: 'watch' } }), row({ id: 3, name: 'Tanzila Akter', segment: 'new', risk: null })],
    meta: {
        current_page: 1,
        last_page: 2,
        from: 1,
        to: 3,
        total: 28,
        counts: { all: 28, new: 8, active: 11, vip: 3, at_risk: 4, lapsed: 1, no_orders: 1, blacklisted: 2 },
        thresholds: { vip_min_lifetime_value: '15000.00', at_risk_after_days: 90, lapsed_after_days: 180 },
    },
};

const profile = (over: Partial<CustomerProfile> = {}): CustomerProfile => ({
    id: 1,
    name: 'Jahangir Alam',
    pii_masked: false,
    phone: '+8801711258046',
    email: 'jahangir.alam@example.com',
    has_account: true,
    children_count: 2,
    children: [
        { id: 11, name: 'Arian', birth_month: 3, birth_day: 12, birth_year: 2020, age: 6, next_birthday: '2027-03-12' },
        { id: 12, name: 'Mehrin', birth_month: 8, birth_day: 4, birth_year: 2023, age: 3, next_birthday: '2027-08-04' },
    ],
    preferred_language: 'en',
    source: 'web',
    status: 'active',
    tags: [],
    segment: 'vip',
    created_at: '2026-02-12T04:00:00+00:00',
    first_order_at: '2026-02-12T04:00:00+00:00',
    last_order_at: '2026-11-02T04:00:00+00:00',
    stats: {
        orders_count: 6,
        delivered_orders_count: 6,
        returned_orders_count: 0,
        cancelled_orders_count: 1,
        lifetime_value: '24380.00',
        delivered_revenue: '24380.00',
        refunds: '0.00',
        average_order_value: '4063.33',
        delivery_success_rate: '100.00',
    },
    addresses: [
        { id: 9, label: null, type: 'home', is_default_shipping: true, recipient_name: 'Jahangir Alam', phone: '+8801711258046', area: 'Dhanmondi', upazila: null, district: 'Dhaka', district_bn: 'ঢাকা', division: 'Dhaka', address_line: 'House 22, Road 9/A', landmark: 'beside Abahani field', postcode: '1209' },
    ],
    orders: [
        {
            id: 118,
            number: 'TMB-26-00118',
            status: 'delivered',
            payment_status: 'paid',
            payment_method: 'bkash',
            grand_total: '5060.00',
            placed_at: '2026-11-02T04:00:00+00:00',
            delivered_at: '2026-11-04T04:00:00+00:00',
            items_count: 1,
            items: [{ name: 'Kids Tricycle', name_bn: null, variant: null, quantity: 1 }],
        },
    ],
    orders_truncated: false,
    risk: {
        ours: { stored: true, internal_score: 10, level: 'low', breakdown: [], score_computed_at: '2026-11-04T03:27:00+00:00', counts: { total_orders: 7, delivered: 6, cancelled: 1, returned: 0, failed_delivery: 0, refused: 0 }, last_order_at: null },
        status: { value: 'normal', reason: null, set_by: null, set_at: null },
    },
    notes_count: 1,
    pinned_note: { id: 4, body: 'Buys birthday gifts in Feb and Aug', is_pinned: true, user_id: 1, user_name: 'Mominul', created_at: '2026-09-05T04:00:00+00:00' },
    ...over,
});

const note: CustomerNote = { id: 4, body: 'Buys birthday gifts in Feb and Aug', is_pinned: true, user_id: 1, user_name: 'Mominul', created_at: '2026-09-05T04:00:00+00:00' };

const noConsent: MessageConsents = { birthday: { consented: false, consented_at: null, withdrawn_at: null, source: null, recorded_by: null, confirmation_method: null, confirmation_note: null } };
const givenByStaff: MessageConsents = {
    birthday: { consented: true, consented_at: '2026-11-10T04:15:00+00:00', withdrawn_at: null, source: 'admin', recorded_by: { id: 7, name: 'Nadia' }, confirmation_method: 'phone_call', confirmation_note: 'Agreed on the order call' },
};

const event = (over: Partial<ActivityEvent>): ActivityEvent => ({
    key: 'x:1',
    type: 'note',
    group: 'notes',
    occurred_at: '2026-11-20T04:00:00+00:00',
    order: null,
    amount: null,
    items_count: null,
    source: null,
    payment_method: null,
    status: null,
    reason: null,
    reference: null,
    body: null,
    pinned: null,
    conversation_id: null,
    channel: null,
    direction: null,
    actor: null,
    ...over,
});
const activity: ActivityPage = {
    data: [
        event({ key: 'conversation:31', type: 'conversation', group: 'messages', conversation_id: 31, channel: 'whatsapp', status: 'resolved', body: 'Thanks, the puzzle arrived safely.', direction: 'in' }),
        event({ key: 'order_delivered:118', type: 'order_delivered', group: 'orders', order: { id: 118, number: 'TMB-26-00118' }, amount: '5060.00', payment_method: 'cod', occurred_at: '2026-11-04T04:00:00+00:00' }),
        event({ key: 'refund:5', type: 'refund', group: 'returns', order: { id: 94, number: 'TMB-26-00094' }, amount: '2350.00', payment_method: 'bkash', reference: 'RMA-26-00043', actor: 'Mominul Islam' }),
        event({ key: 'return:43', type: 'return', group: 'returns', order: { id: 94, number: 'TMB-26-00094' }, status: 'inspected', reason: 'wrong_item', reference: 'RMA-26-00043' }),
        event({ key: 'note:4', type: 'note', group: 'notes', pinned: true, actor: 'Mominul', body: 'Buys birthday gifts in Feb and Aug', occurred_at: '2026-09-05T04:00:00+00:00' }),
    ],
    meta: { per_page: 20, next_cursor: 'c2' },
};
const activityPage2: ActivityPage = {
    data: [event({ key: 'order_placed:90', type: 'order_placed', group: 'orders', order: { id: 90, number: 'TMB-26-00090' }, amount: '1200.00', source: 'web', payment_method: 'cod', items_count: 2, occurred_at: '2026-08-01T04:00:00+00:00' })],
    meta: { per_page: 20, next_cursor: null },
};
const provider = (over: Partial<CustomerCourierRecord['providers'][number]>): CustomerCourierRecord['providers'][number] => ({
    provider: 'steadfast',
    name: 'Steadfast',
    name_bn: null,
    connected: false,
    reason: 'no_merchant_account',
    total_parcels: null,
    total_delivered: null,
    total_cancelled: null,
    total_fraud_reports: null,
    delivery_ratio: null,
    cancellation_ratio: null,
    volume: null,
    fetched_at: null,
    ...over,
});
const notConnected: CustomerCourierRecord = { checked_at: '2026-11-26T08:32:00+00:00', providers: [provider({ provider: 'pathao', name: 'Pathao', reason: 'no_official_api' }), provider({})] };
const conversations = {
    data: [{ id: 31, channel: 'whatsapp', status: 'resolved', last_message_at: '2026-11-20T04:00:00+00:00', last_message_preview: 'Thanks, the puzzle arrived safely.' }],
    meta: { counts: { all: 1, mine: 0, needs_human: 0 } },
};

function api(me: Me = operator, detail: CustomerProfile = profile(), consents: MessageConsents = noConsent, courier: CustomerCourierRecord = notConnected) {
    return mockApi((url, init) => {
        if (url.endsWith('/auth/me')) return { status: 200, body: me };
        if (url.includes('/notifications/customers/1/consents') && init?.method === 'PUT') {
            const body = JSON.parse(String(init.body)) as { birthday: boolean };
            return { status: 200, body: body.birthday ? givenByStaff : { birthday: { ...givenByStaff.birthday, consented: false, withdrawn_at: '2026-11-13T05:00:00+00:00' } } };
        }
        if (url.includes('/notifications/customers/1/consents')) return { status: 200, body: consents };
        if (url.includes('/customers/1/children') && (init?.method === 'POST' || init?.method === 'PATCH')) {
            const body = JSON.parse(String(init.body)) as { name: string | null; birth_month: number; birth_day: number; birth_year: number | null };
            return { status: init.method === 'POST' ? 201 : 200, body: { id: 13, ...body, age: null, next_birthday: '2027-02-28' } };
        }
        if (url.includes('/customers/1/children/') && init?.method === 'DELETE') return { status: 204 };
        if (url.includes('/customers/1/notes') && init?.method === 'POST') return { status: 201, body: { ...note, id: 5, body: JSON.parse(String(init.body)).body } };
        if (url.includes('/customers/1/notes')) return { status: 200, body: { data: [note] } };
        if (url.includes('/notifications/customers/1/preferences'))
            return { status: 200, body: { data: [{ channel: 'whatsapp', category: 'order_updates', enabled: true, is_default: true, can_opt_out: true }, { channel: 'sms', category: 'marketing', enabled: false, is_default: true, can_opt_out: true }] } };
        if (url.includes('/customers/1/activity')) return { status: 200, body: url.includes('cursor=') ? activityPage2 : activity };
        if (url.includes('/customers/1/courier-record')) return { status: 200, body: courier };
        if (url.includes('/inbox/conversations?filter[customer_id]=1')) return { status: 200, body: conversations };
        if (url.includes('/customers/1')) return { status: 200, body: detail };
        if (url.includes('/customers')) return { status: 200, body: list };
        if (url.includes('/orders/compose/districts')) return { status: 200, body: { data: [{ id: 1, name: 'Dhaka', name_bn: 'ঢাকা' }] } };
        if (url.includes('/inventory/low-stock-count')) return { status: 200, body: { location_id: 1, count: 0 } };
        return { status: 404 };
    });
}

const urls = (calls: ReturnType<typeof mockApi>) => calls.mock.calls.map(([url]) => decodeURIComponent(String(url)));

describe('customers list', () => {
    it('shows the server’s tiles and rows: masked phone, ledger lifetime value, segment and risk', async () => {
        api();
        renderApp('/customers');

        expect(await screen.findByText('28 customers · phone is the identity')).toBeTruthy();
        expect(screen.getByRole('heading', { name: 'Customers' })).toBeTruthy();
        const tiles = screen.getByRole('group', { name: 'Customer segments' });
        expect(within(tiles).getByRole('button', { name: 'VIP 3 LTV over ৳15,000' })).toBeTruthy();
        expect(within(tiles).getByRole('button', { name: 'At risk 4 no order in 90 days' })).toBeTruthy();

        const jahangir = screen.getByRole('row', { name: /Jahangir Alam/ });
        expect(within(jahangir).getByText('017****8046')).toBeTruthy();
        expect(within(jahangir).getByText('24,380')).toBeTruthy();
        expect(within(jahangir).getByText('VIP')).toBeTruthy();
        expect(within(jahangir).getByText('Low 5')).toBeTruthy();
        const shahriar = screen.getByRole('row', { name: /Shahriar Kabir/ });
        expect(within(shahriar).getByText('High 80')).toBeTruthy();
        expect(within(shahriar).getByText('Watch list')).toBeTruthy();
        expect(within(screen.getByRole('row', { name: /Tanzila Akter/ })).getByText('Not scored')).toBeTruthy();
        expect(screen.getByText('Showing 1–3 of 28')).toBeTruthy();
        expect(document.body.textContent ?? '').not.toContain('1711258046');
    });

    it('sends search, tile and filter choices to the server as allowlisted parameters', async () => {
        const calls = api();
        renderApp('/customers');
        await screen.findByRole('row', { name: /Jahangir Alam/ });

        fireEvent.click(screen.getByRole('button', { name: /^VIP 3/ }));
        await waitFor(() => expect(urls(calls).some((u) => u.includes('/customers?filter[segment]=vip'))).toBe(true));

        fireEvent.change(screen.getByLabelText('Search customers'), { target: { value: '01712' } });
        await waitFor(() => expect(urls(calls).some((u) => u.includes('filter[search]=01712'))).toBe(true));

        fireEvent.change(screen.getByLabelText('Risk'), { target: { value: 'blacklist' } });
        await waitFor(() => expect(urls(calls).some((u) => u.includes('filter[risk]=blacklist'))).toBe(true));
        fireEvent.change(screen.getByLabelText('District'), { target: { value: '1' } });
        await waitFor(() => expect(urls(calls).some((u) => u.includes('filter[district_id]=1'))).toBe(true));
        fireEvent.change(screen.getByLabelText('Sort'), { target: { value: '-lifetime_value' } });
        await waitFor(() => expect(urls(calls).some((u) => u.includes('sort=-lifetime_value'))).toBe(true));
        fireEvent.click(screen.getByRole('button', { name: /Next/ }));
        await waitFor(() => expect(urls(calls).some((u) => u.includes('page=2'))).toBe(true));
    });

    it('renders in Bangla with Western digits', async () => {
        api();
        renderApp('/customers', { locale: 'bn' });
        expect(await screen.findByRole('row', { name: /Jahangir Alam/ })).toBeTruthy();
        expect(screen.getByText('ভিআইপি', { selector: 'span.inline-flex' })).toBeTruthy();
        expect(document.body.textContent ?? '').not.toMatch(/[০-৯]/);
    });
});

describe('customer details (B · 55)', () => {
    it('lays out the hero, KPIs, recent orders, addresses and the pinned note (Figma 703:59796)', async () => {
        api();
        renderApp('/customers/1');

        expect(await screen.findByRole('heading', { level: 1, name: 'Jahangir Alam' })).toBeTruthy();
        // Hidden until Show, even for a role that may see it (rule 20).
        expect(screen.getByTestId('customer-phone').textContent).toBe('01711•••046');
        expect(screen.getByText('j***@example.com')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Show' }));
        expect(screen.getByTestId('customer-phone').textContent).toBe('01711258046');
        expect(screen.getByText('jahangir.alam@example.com')).toBeTruthy();
        expect(screen.getByText('Has an account')).toBeTruthy();
        expect(screen.getByText('Came from the website')).toBeTruthy();
        expect(screen.getByText('Customer since 12 Feb 2026')).toBeTruthy();

        // Call and WhatsApp are plain links with the full number.
        expect(screen.getByRole('link', { name: 'Call' }).getAttribute('href')).toBe('tel:+8801711258046');
        expect(screen.getByRole('link', { name: 'WhatsApp' }).getAttribute('href')).toBe('https://wa.me/8801711258046');
        expect(screen.getByRole('link', { name: /New order/ }).getAttribute('href')).toBe('/orders/new?customer_id=1');

        const kpis = screen.getByRole('group', { name: 'Customer figures' });
        expect(within(kpis).getByText('6 delivered · 0 returned · 1 cancelled')).toBeTruthy();
        expect(within(kpis).getByText('100%')).toBeTruthy();
        expect(within(kpis).getByText('Per delivered order')).toBeTruthy();

        const orders = screen.getByRole('region', { name: 'Recent orders' });
        const row = within(orders).getByRole('row', { name: /TMB-26-00118/ });
        expect(within(row).getByText('Paid · bKash')).toBeTruthy();
        expect(within(row).getByText('Delivered 04 Nov')).toBeTruthy();

        const addresses = screen.getByRole('region', { name: 'Addresses' });
        expect(within(addresses).getByText('Landmark: beside Abahani field')).toBeTruthy();
        expect(within(addresses).getByText('House 22, Road 9/A')).toBeTruthy();
        expect(within(addresses).getByRole('list', { name: 'Division, district, upazila and area' }).textContent).toBe('DhakaDhakaDhanmondi');

        expect(screen.getByText('Buys birthday gifts in Feb and Aug')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Notes · 1' })).toBeTruthy();
    });

    it('keeps our score and the courier record in two boxes, and never shows a zero for a courier that is not connected (rules 24, 33b)', async () => {
        api();
        renderApp('/customers/1');

        const risk = (await screen.findByRole('heading', { name: 'Risk' })).closest('section')!;
        expect(within(risk).getByText('Two sources, kept apart and never added together')).toBeTruthy();
        expect(within(risk).getByText('Our score')).toBeTruthy();
        expect(within(risk).getByText('Low risk')).toBeTruthy();
        expect(within(risk).getByText(/^Computed 04 Nov/)).toBeTruthy();
        expect(within(risk).getByText('List: Normal')).toBeTruthy();
        expect(await within(risk).findByText('Courier record · Steadfast')).toBeTruthy();
        expect(within(risk).getByText('Provider not connected')).toBeTruthy();
        expect(within(risk).getByText('No external record — an absence of evidence, not a clean record.')).toBeTruthy();
        // Pathao publishes no history endpoint, so it gets no box.
        expect(within(risk).queryByText(/Pathao/)).toBeNull();
        expect(within(risk).queryByText('0%')).toBeNull();
    });

    it('shows a courier record found beside our score, never added to it', async () => {
        api(operator, profile(), noConsent, {
            checked_at: '2026-11-26T08:40:00+00:00',
            providers: [provider({ connected: true, reason: null, total_parcels: 25, total_delivered: 23, total_cancelled: 2, delivery_ratio: '0.9200', fetched_at: '2026-11-26T08:40:00+00:00' })],
        });
        renderApp('/customers/1');

        const risk = (await screen.findByRole('heading', { name: 'Risk' })).closest('section')!;
        expect(await within(risk).findByText('92%')).toBeTruthy();
        expect(within(risk).getByText(/25 parcels · 23 delivered · 2 cancelled\. Checked 26 Nov, 2:40 pm — shown beside our score, never added to it\./)).toBeTruthy();
        expect(within(risk).getByText('Low risk')).toBeTruthy();
    });

    it('draws the activity line from the server feed, filters by type and pages with the cursor', async () => {
        const calls = api();
        renderApp('/customers/1?tab=activity');

        const card = (await screen.findByRole('heading', { name: 'Activity' })).closest('section')!;
        expect(await within(card).findByText('Message on WhatsApp')).toBeTruthy();
        expect(within(card).getByText('Resolved')).toBeTruthy();
        expect(within(card).getByText('“Thanks, the puzzle arrived safely.”')).toBeTruthy();
        expect(within(card).getByRole('link', { name: 'Delivered · TMB-26-00118' }).getAttribute('href')).toBe('/orders/118');
        expect(within(card).getByText('Refund paid · TMB-26-00094')).toBeTruthy();
        expect(within(card).getByText(/RMA-26-00043 · ৳2,350 · bKash · by Mominul Islam/)).toBeTruthy();
        expect(within(card).getByText('Return Inspected · TMB-26-00094')).toBeTruthy();
        expect(within(card).getByText('Note pinned by Mominul')).toBeTruthy();

        fireEvent.click(within(card).getByRole('button', { name: 'Load more' }));
        expect(await within(card).findByText('Order placed · TMB-26-00090')).toBeTruthy();
        expect(urls(calls).some((u) => u.includes('/customers/1/activity?cursor=c2'))).toBe(true);

        fireEvent.click(within(card).getByRole('button', { name: 'Returns' }));
        await waitFor(() => expect(urls(calls).some((u) => u.includes('/customers/1/activity?filter[type]=returns'))).toBe(true));
    });

    it('masks contact details for a role without customers.view_pii and says what it cannot see', async () => {
        const calls = api(reader, profile({ pii_masked: true, phone: '017****8046', email: 'j***@example.com', risk: null, addresses: [{ ...profile().addresses[0]!, address_line: null, landmark: null, recipient_name: null, postcode: null, phone: '017****8046' }] }));
        renderApp('/customers/1');

        expect(await screen.findByText('Phone, e-mail and street addresses are masked for your role.')).toBeTruthy();
        expect(screen.getByTestId('customer-phone').textContent).toBe('017****8046');
        expect(screen.getByText('Hidden for your role')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Show' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Call' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'WhatsApp' })).toBeNull();
        expect(screen.getByText('Street line and landmark hidden for your role')).toBeTruthy();
        expect(screen.getByText('Risk is not shown for your role')).toBeTruthy();
        expect(screen.queryByText('Our score')).toBeNull();
        expect(screen.queryByRole('button', { name: /Conversations/ })).toBeNull();
        expect(document.body.textContent ?? '').not.toContain('Road 9/A');
        expect(document.body.textContent ?? '').not.toContain('1711258046');
        await waitFor(() => expect(urls(calls).some((u) => u.includes('/customers/1/activity'))).toBe(true));
        expect(urls(calls).some((u) => u.includes('/courier-record') || u.includes('/inbox/'))).toBe(false);

        fireEvent.click(within(screen.getByRole('navigation', { name: 'Customer sections' })).getByRole('button', { name: /Notes/ }));
        expect(await screen.findByText('Buys birthday gifts in Feb and Aug', { selector: 'li p' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Add note' })).toBeNull();
    });

    it('sends a masked-number viewer with inbox.view to the Inbox instead of Call and WhatsApp', async () => {
        api({ ...reader, permissions: [...reader.permissions, 'inbox.view'] }, profile({ pii_masked: true, phone: '017****8046', email: null, risk: null }));
        renderApp('/customers/1');

        expect(await screen.findByText('Reply from the Inbox — the conversation works without the number.')).toBeTruthy();
        const hero = screen.getByRole('region', { name: 'Jahangir Alam' });
        await waitFor(() => expect(within(hero).getByRole('link', { name: 'Inbox' }).getAttribute('href')).toBe('/inbox/31'));
        expect(screen.queryByRole('link', { name: 'Call' })).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: /Conversations/ }));
        const list = (await screen.findByRole('heading', { name: 'Conversations' })).closest('section')!;
        expect(within(list).getByRole('link', { name: /WhatsApp/ }).getAttribute('href')).toBe('/inbox/31');
    });

    it('explains a blacklisted phone: held for verification, never cancelled (rules 23, 24b)', async () => {
        api(operator, profile({ risk: { ...profile().risk!, status: { value: 'blacklist', reason: '3 refused deliveries', set_by: 'Mominul Islam', set_at: '2026-11-12T12:05:00+00:00' } } }));
        renderApp('/customers/1');

        expect(await screen.findByText('Blacklisted · 3 refused deliveries')).toBeTruthy();
        expect(screen.getByText(/Set by Mominul Islam on 12 Nov, 6:05 pm\. New orders from this phone are held for verification — never cancelled automatically\./)).toBeTruthy();
    });

    it('shows a new customer with no orders and no zero score (Figma 706:60315)', async () => {
        const fresh = profile({
            orders: [],
            last_order_at: null,
            first_order_at: null,
            pinned_note: null,
            stats: { orders_count: 0, delivered_orders_count: 0, returned_orders_count: 0, cancelled_orders_count: 0, lifetime_value: '0.00', delivered_revenue: '0.00', refunds: '0.00', average_order_value: null, delivery_success_rate: null },
            risk: { ...profile().risk!, ours: { ...profile().risk!.ours, stored: false, internal_score: 0, score_computed_at: null, counts: { total_orders: 0, delivered: 0, cancelled: 0, returned: 0, failed_delivery: 0, refused: 0 } } },
        });
        api(operator, fresh);
        renderApp('/customers/1');

        expect(await screen.findByRole('heading', { name: 'No orders yet' })).toBeTruthy();
        expect(screen.getByText('Our risk score appears after the first order. Nothing here is a zero score.')).toBeTruthy();
        expect(screen.getByRole('link', { name: /Create order/ }).getAttribute('href')).toBe('/orders/new?customer_id=1');
        expect(screen.getByText('Not enough history yet — our score appears after the first order.')).toBeTruthy();
        expect(screen.queryByText('0 / 100')).toBeNull();
        expect(screen.getByText('No order yet')).toBeTruthy();
    });

    it('says plainly when the profile failed to load, with a retry (Figma 706:60435)', async () => {
        mockApi((url) => {
            if (url.endsWith('/auth/me')) return { status: 200, body: operator };
            if (url.includes('/customers/1')) return { status: 500, body: { type: 'about:blank', title: 'Server error', status: 500 } };
            if (url.includes('/inventory/low-stock-count')) return { status: 200, body: { location_id: 1, count: 0 } };
            return { status: 404 };
        });
        renderApp('/customers/1');

        expect(await screen.findByText('Could not load this customer. Your connection or the server had a problem.')).toBeTruthy();
        expect(screen.getByRole('button', { name: /Try again/ })).toBeTruthy();
    });

    it('opens the notes tab from Add note and appends a note through the API', async () => {
        const calls = api();
        renderApp('/customers/1');

        fireEvent.click(await screen.findByRole('button', { name: 'Add note' }));
        const field = await screen.findByLabelText('New note');
        await waitFor(() => expect(document.activeElement).toBe(field));
        fireEvent.change(field, { target: { value: 'Prefers evening calls' } });
        fireEvent.click(screen.getByLabelText('Pin to the profile'));
        fireEvent.click(screen.getAllByRole('button', { name: 'Add note' }).at(-1)!);

        await waitFor(() => {
            const post = calls.mock.calls.find(([url, init]) => String(url).includes('/customers/1/notes') && init?.method === 'POST');
            expect(post && JSON.parse(String(post[1]?.body))).toEqual({ body: 'Prefers evening calls', is_pinned: true });
        });
        expect(await screen.findByText('Note added')).toBeTruthy();
    });

    it('renders in Bangla with Western digits and the language name in its own script', async () => {
        api(operator, profile({ preferred_language: 'bn' }));
        renderApp('/customers/1', { locale: 'bn' });

        expect(await screen.findByRole('heading', { level: 1, name: 'Jahangir Alam' })).toBeTruthy();
        expect(await screen.findByText('WhatsApp-এ মেসেজ')).toBeTruthy();
        const names = screen.getAllByText('বাংলা');
        expect(names.every((n) => n.getAttribute('lang') === 'bn' && n.classList.contains('lang-bn'))).toBe(true);
        expect(document.body.textContent ?? '').not.toMatch(/[০-৯]/);
    });
});

describe('kids & birthday reminders', () => {
    const sent = (calls: ReturnType<typeof mockApi>, part: string, method: string) =>
        calls.mock.calls.filter(([url, init]) => String(url).includes(part) && init?.method === method).map(([, init]) => (init?.body ? (JSON.parse(String(init.body)) as unknown) : null));
    const panelOf = async (name = 'Kids & birthday reminders', edit = 'Edit') => {
        const card = (await screen.findByRole('heading', { name: name === 'Kids & birthday reminders' ? 'Profile' : 'প্রোফাইল' })).closest('section')!;
        fireEvent.click(within(card).getByRole('button', { name: edit }));
        return (await screen.findByRole('heading', { name })).closest('section')!;
    };

    it('shows children and birthday reminders on the Profile card (Figma 241:41502 / 241:41505)', async () => {
        api(operator, profile(), givenByStaff);
        renderApp('/customers/1');
        const card = (await screen.findByRole('heading', { name: 'Profile' })).closest('section')!;
        expect(await within(card).findByText('Arian (6) · Mehrin (3)')).toBeTruthy();
        expect(await within(card).findByText('12 Mar · 04 Aug')).toBeTruthy();
        expect(screen.getByText('Has 2 kids')).toBeTruthy();
        expect(within(card).getByText('Birthday · on')).toBeTruthy();
        expect(within(card).getByText('Order updates · WhatsApp')).toBeTruthy();
        expect(within(card).getByText('Offers · SMS · off')).toBeTruthy();
    });

    it('records consent only after staff tick that the customer agreed and say how', async () => {
        const calls = api();
        renderApp('/customers/1');

        const panel = await panelOf();
        expect(within(panel).getByText('Arian · 6 years')).toBeTruthy();
        expect(within(panel).getByText('Birthday 12 Mar')).toBeTruthy();
        expect(await within(panel).findByText('Not opted in')).toBeTruthy();
        const record = within(panel).getByRole('button', { name: 'Record consent' }) as HTMLButtonElement;
        expect(record.disabled).toBe(true);
        expect((within(panel).getByRole('checkbox') as HTMLInputElement).checked).toBe(false); // never pre-ticked

        fireEvent.click(within(panel).getByLabelText(/The customer agreed to birthday reminders with offers/));
        expect(record.disabled).toBe(true); // still needs how
        fireEvent.change(within(panel).getByLabelText(/How did they agree\?/), { target: { value: 'phone_call' } });
        fireEvent.change(within(panel).getByLabelText(/^Note/), { target: { value: ' Agreed on the order call ' } });
        fireEvent.click(record);

        await waitFor(() =>
            expect(sent(calls, '/consents', 'PUT')).toEqual([{ birthday: true, customer_confirmed: true, confirmation_method: 'phone_call', confirmation_note: 'Agreed on the order call' }]),
        );
        expect(await within(panel).findByText('Opted in')).toBeTruthy();
        expect(within(panel).getByText(/Given 10 Nov 2026, 10:15 am · recorded by Nadia/)).toBeTruthy();
        expect(within(panel).getByText('How: Phone call — Agreed on the order call')).toBeTruthy();
    });

    it('withdraws consent and shows when, and keeps when and how it was given', async () => {
        const calls = api(operator, profile(), givenByStaff);
        renderApp('/customers/1');

        const panel = await panelOf();
        fireEvent.click(await within(panel).findByRole('button', { name: 'Withdraw consent' }));

        await waitFor(() => expect(sent(calls, '/consents', 'PUT')).toEqual([{ birthday: false }]));
        expect(await within(panel).findByText('Withdrawn')).toBeTruthy();
        expect(within(panel).getByText(/Withdrawn 13 Nov 2026, 11:00 am · recorded by Nadia\. Last given 10 Nov 2026\./)).toBeTruthy();
    });

    it('adds, edits and removes a child through the API', async () => {
        const calls = api(operator, profile({ children_count: 0, children: [] }), givenByStaff);
        renderApp('/customers/1');

        const panel = await panelOf();
        expect(await within(panel).findByText('No children on file, so nothing will be sent until one is added.')).toBeTruthy();
        fireEvent.click(within(panel).getByRole('button', { name: 'Add a child' }));
        const form = within(panel).getByRole('form', { name: 'Add a child' });
        fireEvent.change(within(form).getByLabelText(/First name or nickname/), { target: { value: ' Leap ' } });
        fireEvent.change(within(form).getByLabelText(/^Day/), { target: { value: '29' } });
        fireEvent.change(within(form).getByLabelText(/^Month/), { target: { value: '2' } });
        fireEvent.click(within(form).getByRole('button', { name: 'Add child' }));
        await waitFor(() => expect(sent(calls, '/customers/1/children', 'POST')).toEqual([{ name: 'Leap', birth_month: 2, birth_day: 29, birth_year: null }]));
        expect(await screen.findByText('Child added')).toBeTruthy();
    });

    it('edits and removes an existing child', async () => {
        const calls = api(operator, profile(), givenByStaff);
        renderApp('/customers/1');
        const panel = await panelOf();

        fireEvent.click(within(panel).getByRole('button', { name: 'Edit Arian' }));
        const form = within(panel).getByRole('form', { name: 'Edit child' });
        fireEvent.change(within(form).getByLabelText(/Birth year/), { target: { value: '' } });
        fireEvent.click(within(form).getByRole('button', { name: 'Save' }));
        await waitFor(() => expect(sent(calls, '/customers/1/children/11', 'PATCH')).toEqual([{ name: 'Arian', birth_month: 3, birth_day: 12, birth_year: null }]));

        fireEvent.click(within(panel).getByRole('button', { name: 'Remove Mehrin' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Remove' }));
        await waitFor(() => expect(sent(calls, '/customers/1/children/12', 'DELETE')).toHaveLength(1));
    });

    it('hides children and every control from a role without customers.view_pii or customers.update', async () => {
        const calls = api(reader, profile({ pii_masked: true, phone: '017****8046', email: null, risk: null, children_count: 2, children: null }), givenByStaff);
        renderApp('/customers/1');

        const card = (await screen.findByRole('heading', { name: 'Profile' })).closest('section')!;
        expect(within(card).getByText('2 · hidden')).toBeTruthy();
        expect(await within(card).findByText('Birthday · on')).toBeTruthy();
        expect(within(card).queryByRole('button', { name: 'Edit' })).toBeNull();
        expect(screen.queryByRole('heading', { name: 'Kids & birthday reminders' })).toBeNull();
        expect(document.body.textContent ?? '').not.toContain('Arian');
        expect(calls.mock.calls.filter(([, init]) => init?.method && init.method !== 'GET')).toEqual([]);
    });

    it('renders the panel in Bangla with Western digits', async () => {
        api(operator, profile(), givenByStaff);
        renderApp('/customers/1', { locale: 'bn' });
        const panel = await panelOf('সন্তান ও জন্মদিনের রিমাইন্ডার', 'সম্পাদনা');
        expect(await within(panel).findByText('সম্মতি দিয়েছেন')).toBeTruthy();
        expect(within(panel).getByText('Arian · 6 বছর')).toBeTruthy();
        expect(panel.textContent ?? '').not.toMatch(/[০-৯]/);
    });
});
