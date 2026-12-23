import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { renderApp } from '@/test/renderApp';
import type { Me } from '@/lib/auth';
import type { Order } from './api';
import { detail, operator, ordersApi } from './fixtures';

// Order detail V3 (Figma 824:81263, 829:82865, 829:83099): the friendly status summary and the
// Payments card's Record payment / Issue refund dialogs. Every figure in them is the server's.

afterEach(() => cleanup());

const clerk: Me = { ...operator, permissions: [...operator.permissions, 'finance.reconcile_cod', 'returns.view', 'returns.manage', 'refunds.view'] };

const delivered: Order = {
    ...detail,
    status: 'delivered',
    payment_status: 'partially_paid',
    fulfillment_status: 'fulfilled',
    totals: { ...detail.totals, paid_total: '1330.00', due_total: '4930.00' },
    cod_receivable: { collectable: '6260.00', received: '1330.00', outstanding: '4930.00' },
    timeline: [
        { ...detail.timeline[0]!, id: 90, type: 'status_changed', field: 'status', from: 'shipped', to: 'delivered', created_at: '2026-11-07T05:48:00Z' },
    ],
    available_actions: ['add_note'],
};

const panel = {
    order_id: 126,
    accepts_returns: true,
    shipping_claimed: false,
    captured: '1330.00',
    refundable: '1330.00',
    shipping_charge: '130.00',
    lines: [
        { order_item_id: 1, product_name: 'Plush Teddy Bear 45cm', product_name_bn: 'প্লাশ টেডি বিয়ার', variant_name: null, sku: 'TMB-PTB-45', quantity: 1, quantity_returned: 0, unit_price: '1200.00', returnable: 1 },
        { order_item_id: 2, product_name: 'Foam Blaster X2', product_name_bn: 'ফোম ব্লাস্টার', variant_name: null, sku: 'TMB-FBL-X2', quantity: 1, quantity_returned: 1, unit_price: '1750.00', returnable: 0 },
    ],
    returns: [],
    refunds: [],
    can: { create_return: true },
};

describe('Where this order is (OrderStatusSummary)', () => {
    it('tells the story in plain words and opens every step on demand', async () => {
        ordersApi(operator);
        renderApp('/orders/126');

        const summary = await screen.findByRole('region', { name: 'Where this order is' });
        expect(within(summary).getByText('New order, not confirmed yet')).toBeTruthy();
        expect(within(summary).getByText('Confirm it after the call, or put it on hold if something needs checking.')).toBeTruthy();
        for (const track of ['Order', 'Payment', 'Parcel']) expect(within(summary).getByRole('article', { name: track })).toBeTruthy();
        // The internal column names are gone from the card.
        expect(within(summary).queryByText('orders.status')).toBeNull();
        expect(within(summary).getByRole('img', { name: 'Order: step 1 of 7' })).toBeTruthy();

        const toggle = within(summary).getByRole('button', { name: 'Show every step' });
        expect(toggle.getAttribute('aria-expanded')).toBe('false');
        fireEvent.click(toggle);
        expect(within(summary).getByRole('button', { name: 'Hide steps' }).getAttribute('aria-expanded')).toBe('true');
        const order = within(summary).getByRole('article', { name: 'Order' });
        expect(within(order).getByText('Pending · now')).toBeTruthy();
        expect(within(order).getAllByText('Not yet').length).toBe(6);
    });

    it('says what is still due next, from the server’s figure', async () => {
        ordersApi(operator, (url) => (url.endsWith('/orders/126') ? { status: 200, body: delivered } : undefined));
        renderApp('/orders/126');
        const summary = await screen.findByRole('region', { name: 'Where this order is' });
        expect(within(summary).getByText('৳4,930 is still to reach us. Then the order completes on its own.')).toBeTruthy();
    });
});

describe('Payments card dialogs', () => {
    it('offers neither button on a pending order', async () => {
        ordersApi(clerk);
        renderApp('/orders/126');
        await screen.findByRole('heading', { level: 1 });
        const payments = screen.getByRole('region', { name: 'Payments' });
        expect(within(payments).queryByRole('button', { name: 'Record payment' })).toBeNull();
        expect(within(payments).queryByRole('button', { name: 'Issue refund' })).toBeNull();
    });

    it('records a payment as cash received, with an Idempotency-Key', async () => {
        const calls = ordersApi(clerk, (url, init) => {
            if (url.endsWith('/orders/126')) return { status: 200, body: delivered };
            if (url.endsWith('/orders/126/returns')) return { status: 200, body: panel };
            if (url.endsWith('/finance/orders/126/cod-receipts') && init?.method === 'POST')
                return { status: 201, body: { id: 3, order_id: 126, amount: '1750.00', received_on: '2026-12-20', reference: 'BK1', note: null, order_outstanding: '3180.00' } };
            return undefined;
        });
        renderApp('/orders/126');
        const payments = await screen.findByRole('region', { name: 'Payments' });
        fireEvent.click(await within(payments).findByRole('button', { name: 'Record payment' }));

        const dialog = await screen.findByRole('dialog', { name: 'Record payment' });
        expect(within(dialog).getByText('Booked as cash received, not as a new sale. The sale was counted when the order was delivered.')).toBeTruthy();
        const amount = within(dialog).getByLabelText(/Amount received/);
        expect((amount as HTMLInputElement).value).toBe('4930.00');
        fireEvent.change(amount, { target: { value: '1750' } });
        fireEvent.change(within(dialog).getByLabelText('Reference'), { target: { value: 'BK1' } });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Record ৳1,750' }));

        await waitFor(() => expect(calls.mock.calls.some(([url]) => String(url).endsWith('/cod-receipts'))).toBe(true));
        const call = calls.mock.calls.find(([url]) => String(url).endsWith('/cod-receipts'))!;
        expect(JSON.parse(String(call[1]?.body))).toMatchObject({ amount: '1750', reference: 'BK1', note: null });
        expect((call[1]?.headers as Record<string, string>)['Idempotency-Key']).toMatch(/^[0-9a-f-]{36}$/);
        expect(await screen.findByText('Payment recorded. ৳3,180 still with the courier.')).toBeTruthy();
    });

    it('offers Record payment while the courier holds the money, although the customer owes nothing', async () => {
        const paid: Order = { ...delivered, payment_status: 'paid', totals: { ...delivered.totals, paid_total: '6260.00', due_total: '0.00' }, cod_receivable: { collectable: '6260.00', received: '0.00', outstanding: '6260.00' } };
        ordersApi(clerk, (url) => (url.endsWith('/orders/126') ? { status: 200, body: paid } : undefined));
        renderApp('/orders/126');
        const payments = await screen.findByRole('region', { name: 'Payments' });
        fireEvent.click(await within(payments).findByRole('button', { name: 'Record payment' }));
        const dialog = await screen.findByRole('dialog', { name: 'Record payment' });
        expect((within(dialog).getByLabelText(/Amount received/) as HTMLInputElement).value).toBe('6260.00');
        expect(within(dialog).getByText('Still with courier')).toBeTruthy();
    });

    it('hides Record payment once the courier has paid everything', async () => {
        const settled: Order = { ...delivered, cod_receivable: { collectable: '6260.00', received: '6260.00', outstanding: '0.00' } };
        ordersApi(clerk, (url) => (url.endsWith('/orders/126') ? { status: 200, body: settled } : undefined));
        renderApp('/orders/126');
        const payments = await screen.findByRole('region', { name: 'Payments' });
        await within(payments).findByRole('button', { name: 'Issue refund' });
        expect(within(payments).queryByRole('button', { name: 'Record payment' })).toBeNull();
    });

    it('prices a refund on the server and opens the return', async () => {
        const calls = ordersApi(clerk, (url, init) => {
            if (url.endsWith('/orders/126')) return { status: 200, body: delivered };
            if (url.endsWith('/orders/126/returns/quote')) {
                const body = JSON.parse(String(init?.body)) as { items: { order_item_id: number; quantity: number }[]; refund_shipping: boolean };
                const picked = body.items.length > 0;
                return {
                    status: 200,
                    body: {
                        lines: picked ? [{ order_item_id: 1, quantity: 1, amount: '1200.00' }] : [],
                        goods: picked ? '1200.00' : '0.00',
                        shipping: body.refund_shipping ? '130.00' : '0.00',
                        computed: picked ? '1200.00' : '0.00',
                        refundable: '1330.00',
                        total: picked ? (body.refund_shipping ? '1330.00' : '1200.00') : '0.00',
                        capped: false,
                    },
                };
            }
            if (url.endsWith('/orders/126/returns') && init?.method === 'POST') return { status: 201, body: { id: 9, number: 'RMA-26-00009' } };
            if (url.endsWith('/orders/126/returns')) return { status: 200, body: panel };
            return undefined;
        });
        renderApp('/orders/126');
        const payments = await screen.findByRole('region', { name: 'Payments' });
        fireEvent.click(await within(payments).findByRole('button', { name: 'Issue refund' }));

        const dialog = await screen.findByRole('dialog', { name: 'Issue refund' });
        expect(await within(dialog).findByText('TMB-26-00126 · paid ৳1,330 · up to ৳1,330 can be refunded')).toBeTruthy();
        // The line that already came back is greyed with its reason, and cannot be picked.
        expect(within(dialog).getByText('Already back with us · nothing to return')).toBeTruthy();
        expect((within(dialog).getByRole('checkbox', { name: 'Return Foam Blaster X2' }) as HTMLButtonElement).disabled).toBe(true);

        // Nothing picked: the server is asked for nothing, and submitting says why.
        fireEvent.click(within(dialog).getByRole('button', { name: 'Request refund' }));
        expect(await within(dialog).findByText('Choose at least one item that comes back.')).toBeTruthy();

        fireEvent.click(within(dialog).getByRole('button', { name: 'One more Plush Teddy Bear 45cm' }));
        expect(await within(dialog).findByRole('button', { name: 'Request refund ৳1,200' })).toBeTruthy();
        fireEvent.click(within(dialog).getByRole('switch'));
        expect(await within(dialog).findByRole('button', { name: 'Request refund ৳1,330' })).toBeTruthy();

        fireEvent.click(within(dialog).getByRole('button', { name: 'Request refund ৳1,330' }));
        await waitFor(() => expect(calls.mock.calls.some(([url, init]) => String(url).endsWith('/orders/126/returns') && init?.method === 'POST')).toBe(true));
        const call = calls.mock.calls.find(([url, init]) => String(url).endsWith('/orders/126/returns') && init?.method === 'POST')!;
        // The request carries quantities, the reason and the delivery choice — never an amount.
        expect(JSON.parse(String(call[1]?.body))).toEqual({ items: [{ order_item_id: 1, quantity: 1 }], reason: 'defective', reason_note: null, refund_shipping: true });
        expect(await screen.findByText('Return RMA-26-00009 opened. The refund follows once it is checked.')).toBeTruthy();
    });
});
