import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import type { Me } from '@/features/auth/api';
import { renderApp, viewer } from '@/test/renderApp';
import { detail, ordersApi, postedTo } from './fixtures';
import type { UnfinishedOrder, UnfinishedOrderDetail, UnfinishedSummary } from './unfinishedApi';

/*
 * Unfinished orders (Figma B · 02b 789:76264): the server's counts and statuses on the KPIs and
 * tabs, the Call link only with the full number, a call logged through the drawer, and "Create
 * order" prefilling the composer from the cart and posting `source_cart_id`. The client never
 * computes a figure (rule 1).
 */

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const caller: Me = {
    ...viewer,
    roles: ['order_operator'],
    permissions: ['dashboard.view', 'orders.view', 'orders.create', 'orders.update', 'customers.view_pii'],
};

const summary: UnfinishedSummary = {
    counts: { not_contacted: 11, follow_up: 5, converted: 6, dropped: 1 },
    open: 16,
    open_value: '41650.00',
    oldest_not_contacted_at: '2026-11-01T00:00:00Z',
    recovered: 6,
    recovered_placed: '14320.00',
    recovered_delivered: '9180.00',
    idle_minutes: 30,
    window_days: 7,
};

const nusrat: UnfinishedOrder = {
    id: 42,
    status: 'not_contacted',
    customer_name: 'Nusrat Jahan',
    customer_id: null,
    phone: '017****5318',
    phone_e164: '+8801712345318',
    area: 'Mirpur 10',
    locale: 'bn',
    marketing_consent: false,
    item_count: 3,
    line_count: 2,
    line_preview: ['Magnetic tiles 60 pc', 'Wooden puzzle'],
    cart_value: '4280.00',
    last_active_at: '2026-11-01T00:00:00Z',
    history: { orders: 0, delivered: 0, returned: 0 },
    follow_up_count: 0,
    last_follow_up: null,
    order: null,
};

const mitu: UnfinishedOrder = {
    ...nusrat,
    id: 43,
    status: 'converted',
    customer_name: 'Mitu Akter',
    phone: '016****0482',
    history: { orders: 3, delivered: 2, returned: 1 },
    order: { id: 131, number: 'TMB-26-00131', status: 'pending' },
};

const cartDetail: UnfinishedOrderDetail = {
    unfinished: nusrat,
    lines: [
        { variant_id: 41, product_name: 'Fashion Doll Deluxe Set', product_name_bn: null, variant_name: null, sku: 'TMB-FDS-01', price: '2350.00', quantity: 2, available: 5, sellable: true, image_url: null },
        { variant_id: 77, product_name: 'Old puzzle', product_name_bn: null, variant_name: null, sku: 'TMB-OLD', price: '500.00', quantity: 1, available: 0, sellable: false, image_url: null },
    ],
    follow_ups: [],
};

function unfinishedApi(me: Me = caller) {
    // The server sends the full number only with customers.view_pii (rule 20).
    const pii = me.permissions.includes('customers.view_pii');
    const shown = (row: UnfinishedOrder): UnfinishedOrder => (pii ? row : { ...row, phone_e164: null });
    return ordersApi(me, (url, init) => {
        if (url.includes('/unfinished-orders/summary')) return { status: 200, body: summary };
        if (url.includes('/unfinished-orders/42/follow-ups') && init?.method === 'POST')
            return { status: 201, body: { id: 1, outcome: 'call_back', note: 'After Asr', callback_at: '2026-12-01T10:00:00Z', by: 'Rina Akter', created_at: '2026-12-01T06:00:00Z' } };
        if (url.endsWith('/unfinished-orders/42')) return { status: 200, body: cartDetail };
        if (url.includes('/unfinished-orders')) {
            const rows = url.includes('filter%5Bstatus%5D=converted') ? [mitu] : [nusrat, mitu];
            return { status: 200, body: { data: rows.map(shown), links: {}, meta: { next_cursor: null } } };
        }
        if (url.includes('/orders/compose/districts/47/upazilas')) return { status: 200, body: { data: [] } };
        if (url.includes('/orders/compose/districts'))
            return { status: 200, body: { data: [{ id: 47, name: 'Dhaka', name_bn: 'ঢাকা', division: { id: 6, name: 'Dhaka', name_bn: 'ঢাকা' }, upazila_required: true, city_option: true }] } };
        if (url.includes('/orders/compose/customer'))
            return {
                status: 200,
                body: {
                    phone: '+8801712345318',
                    pii_masked: false,
                    customer: null,
                    addresses: [{ id: 1, recipient_name: 'Nusrat Jahan', division_id: 6, district_id: 47, upazila_id: null, division: 'Dhaka', district: 'Dhaka', upazila: null, area: 'Mirpur 10', address_line: 'House 14, Road 3', landmark: 'Opposite the metro gate 2', is_default: true }],
                    open_orders: [],
                },
            };
        if (url.endsWith('/orders/quote') && init?.method === 'POST')
            return {
                status: 200,
                body: {
                    lines: [],
                    unavailable_variant_ids: [],
                    subtotal: '4700.00',
                    promotion_discount: '0.00',
                    coupon: null,
                    delivery: { serviceable: true, zone: 'inside_dhaka_metro', weight_grams: 1500, free_shipping: false, cod_advance: null },
                    shipping_charge: '80.00',
                    discount_total: '0.00',
                    grand_total: '4780.00',
                    item_count: 2,
                    ready: true,
                    blockers: [],
                },
            };
        if (url.endsWith('/orders') && init?.method === 'POST') return { status: 201, body: { ...detail, id: 200, number: 'TMB-26-00200' } };
        return undefined;
    });
}

describe('unfinished orders', () => {
    it('shows the server figures, the tabs with counts and each row’s status, history and actions', async () => {
        unfinishedApi();
        renderApp('/orders/unfinished');

        expect(await screen.findByRole('heading', { level: 1, name: 'Unfinished orders' })).toBeTruthy();
        const kpis = screen.getByRole('region', { name: 'Unfinished order figures' });
        await waitFor(() => expect(within(kpis).getByText('16')).toBeTruthy());
        expect(within(kpis).getByText('41,650')).toBeTruthy();
        // Placed and delivered recovery stay separate (rule 10).
        expect(kpis.textContent).toContain('৳14,320 placed · ৳9,180 delivered');

        const tabs = screen.getByRole('navigation', { name: 'Follow-up status' });
        expect(within(tabs).getByRole('button', { name: /Not contacted\s*11/ })).toBeTruthy();
        expect(within(tabs).getByRole('button', { name: /All\s*23/ })).toBeTruthy();

        const nusratRow = (await screen.findByRole('button', { name: 'Open Nusrat Jahan' })).closest('tr') as HTMLElement;
        expect(within(nusratRow).getByText('017****5318 · Mirpur 10')).toBeTruthy();
        expect(within(nusratRow).getByText('New phone')).toBeTruthy();
        expect(within(nusratRow).getByText('Not contacted')).toBeTruthy();
        expect(within(nusratRow).getByRole('link', { name: 'Call Nusrat Jahan' }).getAttribute('href')).toBe('tel:+8801712345318');
        expect(within(nusratRow).getByRole('link', { name: 'Create order' }).getAttribute('href')).toBe('/orders/new?cart_id=42');

        const mituRow = screen.getByRole('button', { name: 'Open Mitu Akter' }).closest('tr') as HTMLElement;
        expect(within(mituRow).getByText('1 of 3 returned')).toBeTruthy();
        expect(within(mituRow).getByRole('link', { name: 'TMB-26-00131' }).getAttribute('href')).toBe('/orders/131');
        // A converted checkout has no Call and no Create order.
        expect(within(mituRow).queryByRole('link', { name: 'Create order' })).toBeNull();
    });

    it('filters by tab through the server', async () => {
        const calls = unfinishedApi();
        renderApp('/orders/unfinished');
        fireEvent.click(await screen.findByRole('button', { name: /Converted\s*6/ }));
        await waitFor(() => expect(calls.mock.calls.some(([url]) => String(url).includes('filter%5Bstatus%5D=converted'))).toBe(true));
        await waitFor(() => expect(screen.queryByRole('button', { name: 'Open Nusrat Jahan' })).toBeNull());
    });

    it('offers no Call link without customers.view_pii, and no Create order without orders.create', async () => {
        unfinishedApi({ ...viewer, permissions: ['dashboard.view', 'orders.view'] });
        renderApp('/orders/unfinished');
        const row = (await screen.findByRole('button', { name: 'Open Nusrat Jahan' })).closest('tr') as HTMLElement;
        await waitFor(() => expect(within(row).queryByRole('link', { name: 'Create order' })).toBeNull());
        expect(within(row).queryByRole('link', { name: 'Call Nusrat Jahan' })).toBeNull();
    });

    it('logs a call-back from the drawer with the time in UTC', async () => {
        const calls = unfinishedApi();
        renderApp('/orders/unfinished?cart=42');

        expect(await screen.findByText('Fashion Doll Deluxe Set')).toBeTruthy();
        expect(screen.getByText(/Can no longer be sold/)).toBeTruthy();
        expect(screen.getByText('No calls logged yet.')).toBeTruthy();

        fireEvent.change(screen.getByLabelText('Outcome'), { target: { value: 'call_back' } });
        fireEvent.change(screen.getByLabelText(/^Call back at/), { target: { value: '2026-12-01T16:00' } });
        fireEvent.change(screen.getByLabelText('Note'), { target: { value: 'After Asr' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save call' }));

        await waitFor(() => expect(postedTo(calls, '/unfinished-orders/42/follow-ups')).not.toBeNull());
        const body = postedTo(calls, '/unfinished-orders/42/follow-ups');
        expect(body).toMatchObject({ outcome: 'call_back', note: 'After Asr' });
        expect(String(body?.callback_at)).toMatch(/^2026-12-01T\d{2}:00:00\.000Z$/);
        expect(await screen.findByText('Call logged')).toBeTruthy();
    });

    it('prefills the composer from the cart and posts source_cart_id', async () => {
        const calls = unfinishedApi();
        renderApp('/orders/new?cart_id=42');

        await waitFor(() => expect((screen.getByLabelText(/^Phone/) as HTMLInputElement).value).toBe('01712345318'));
        expect((screen.getByLabelText(/^Customer name/) as HTMLInputElement).value).toBe('Nusrat Jahan');
        expect(screen.getByText(/1 lines added from the customer’s cart/)).toBeTruthy();
        expect(screen.getByText('1 lines can no longer be sold and were left out.')).toBeTruthy();
        expect(await screen.findByText('Fashion Doll Deluxe Set')).toBeTruthy();
        expect(screen.queryByText('Old puzzle')).toBeNull();

        await waitFor(() => expect((screen.getByLabelText(/^Landmark/) as HTMLInputElement).value).toBe('Opposite the metro gate 2'));
        const submit = await screen.findByRole('button', { name: 'Create order · ৳4,780' });
        await waitFor(() => expect((submit as HTMLButtonElement).disabled).toBe(false));
        fireEvent.click(submit);

        await waitFor(() => expect(postedTo(calls, '/api/v1/admin/orders')).not.toBeNull());
        expect(postedTo(calls, '/api/v1/admin/orders')).toMatchObject({ lines: [{ variant_id: 41, quantity: 2 }], source: 'phone', phone: '01712345318', source_cart_id: 42 });
    });
});
