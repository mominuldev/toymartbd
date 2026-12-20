import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { updatePrintSettingsRequestSchema } from '@toymart/api-types/zod';
import { mockApi, renderApp, viewer } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import type { CourierLabelPrint, PrintSettings } from './api';

const defaults: CourierLabelPrint = { paper: '100x150', language: 'en', show_hotline: true, show_order_barcode: true, show_items: false, show_weight: true, show_note: true };

const settings = (courier_label: CourierLabelPrint = defaults): PrintSettings => ({
    invoice: { paper: 'a4', language: 'en', colour: 'brand', show_bin: true, show_barcode: true, show_phone: true, show_email: false, show_sku: true, show_options: true, show_payment_stamp: true, show_track_qr: true, show_signatures: true },
    receipt: { paper: '80', language: 'ask', text_size: 'normal', auto_print: true, show_logo: true, show_branch: true, show_bin: true, show_cashier: true, show_customer_name: false, show_sku: false, show_barcode: true, show_whatsapp_qr: true, show_cut_line: true, footer_en: null, footer_bn: null },
    labels: { template: 'roll_50x25', show_name: true, show_options: true, show_price: true, show_store: true, show_digits: true, generate_missing: true },
    courier_label,
    saved: [],
});

const owner: Me = { ...viewer, roles: ['super_admin'], permissions: ['dashboard.view', 'settings.view', 'settings.update'] };
const reader: Me = { ...viewer, roles: ['custom'], permissions: ['dashboard.view', 'settings.view'] };

function courierApi(me: Me) {
    return mockApi((url, init) => {
        if (url.endsWith('/auth/me')) return { status: 200, body: me };
        if (url.endsWith('/settings/print') && init?.method === 'PUT') {
            const sent = JSON.parse(String(init.body)) as { courier_label: CourierLabelPrint };
            return { status: 200, body: { ...settings(sent.courier_label), saved: ['courier_label'] } };
        }
        if (url.endsWith('/settings/print')) return { status: 200, body: settings() };
        return { status: 404 };
    });
}

afterEach(() => {
    cleanup();
    localStorage.clear();
});

describe('settings › invoices, receipts & labels › courier labels', () => {
    it('has its own tab, the saved size, and a sample label before booking', async () => {
        courierApi(owner);
        renderApp('/settings/invoice/courier-labels');

        const sizes = await screen.findByRole('radiogroup', { name: 'Label size' });
        expect(screen.getByRole('link', { name: 'Courier labels' }).getAttribute('aria-current')).toBe('page');
        expect((within(sizes).getByRole('radio', { name: /100 × 150 mm/ }) as HTMLInputElement).checked).toBe(true);
        expect(screen.getByText('Not booked yet')).toBeTruthy();
        expect(screen.getAllByText('TMB-26-00142').length).toBeGreaterThan(0);
        // The landmark is always on the label (rule 31): no switch for it.
        expect(screen.queryByRole('switch', { name: /landmark/i })).toBeNull();
    });

    it('shows the courier’s consignment after booking, and hides lines with their switches', async () => {
        courierApi(owner);
        renderApp('/settings/invoice/courier-labels');
        await screen.findByRole('radiogroup', { name: 'Label size' });

        fireEvent.click(screen.getByRole('button', { name: 'After booking' }));
        expect(screen.getByText('7654321')).toBeTruthy();
        expect(screen.getByText('Weight: 920 g')).toBeTruthy();

        expect(screen.getByText('Call before coming')).toBeTruthy();
        fireEvent.click(screen.getByRole('switch', { name: 'Customer’s note' }));
        expect(screen.queryByText('Call before coming')).toBeNull();
        fireEvent.click(screen.getByRole('switch', { name: 'Item list' }));
        expect(screen.getByText(/Plush Teddy Bear 45cm/)).toBeTruthy();
    });

    it('saves the whole courier label document with the generated-schema body', async () => {
        const calls = courierApi(owner);
        renderApp('/settings/invoice/courier-labels');

        fireEvent.click(within(await screen.findByRole('radiogroup', { name: 'Label size' })).getByRole('radio', { name: /75 × 100 mm/ }));
        fireEvent.click(screen.getByRole('button', { name: 'বাংলা' }));
        fireEvent.click(screen.getByRole('switch', { name: 'Item list' }));
        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));

        await waitFor(() => expect(screen.getByText('Courier label settings saved. The next labels you print use them.')).toBeTruthy());
        const put = calls.mock.calls.find(([u, i]) => String(u).endsWith('/settings/print') && (i as RequestInit | undefined)?.method === 'PUT')!;
        const body = JSON.parse(String((put[1] as RequestInit).body)) as Record<string, unknown>;
        expect(updatePrintSettingsRequestSchema.safeParse(body).success).toBe(true);
        expect(body).toEqual({ courier_label: { ...defaults, paper: '75x100', language: 'bn', show_items: true } });
    });

    it('is read-only without settings.update', async () => {
        courierApi(reader);
        renderApp('/settings/invoice/courier-labels');
        const sizes = await screen.findByRole('radiogroup', { name: 'Label size' });
        expect((within(sizes).getByRole('radio', { name: /100 × 100 mm/ }) as HTMLInputElement).disabled).toBe(true);
        expect(screen.queryByRole('button', { name: 'Save changes' })).toBeNull();
    });
});
