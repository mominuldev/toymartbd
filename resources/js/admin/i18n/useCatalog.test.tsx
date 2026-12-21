import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { PosReceipt } from '@/features/pos/api';

// An English session never loads the Bangla catalog (AUDIT F-3), and translate() falls back to
// English for a catalog that is not loaded — so a Bangla receipt or preview printed English labels
// (CI: POS "receipt language in its own voice", 2026-12-21). The test setup preloads Bangla, so
// each test starts from fresh modules, the way a real English session starts: English only.
beforeEach(() => {
    vi.resetModules();
});

const receipt: PosReceipt = {
    store: { name_en: 'Smart Junior', name_bn: 'Smart Junior', address_en: null, address_bn: null, hotline: null, bin: null, trade_licence: null, footer_en: null, footer_bn: null, placeholders: [] },
    branch: { name: 'Chattogram · Agrabad', name_bn: null, address: null },
    register: 'Register 1',
    cashier: 'Sadia Haque',
    order_number: 'TMB-26-00042',
    sold_at: '2026-11-15T05:00:00+00:00',
    customer: { name: null, phone_masked: null },
    lines: [{ name: 'Brick Box 500', name_bn: null, variant_name: null, sku: 'BRK-500', quantity: 1, unit_price: '1850.00', discount: '0.00', total: '1850.00' }],
    subtotal: '1850.00',
    promotion_discount: '0.00',
    coupon_discount: '0.00',
    coupon_code: null,
    manual_discount: '0.00',
    discount_reason: null,
    grand_total: '1850.00',
    payments: [{ method: 'cash', amount: '2000.00', reference: null }],
    cash_tendered: '2000.00',
    change_due: '150.00',
    due_amount: '0.00',
    whatsapp: { enabled: false, reason: 'no_provider' },
    print: {
        paper: '80',
        language: 'ask',
        text_size: 'normal',
        auto_print: false,
        show_logo: false,
        show_branch: true,
        show_bin: true,
        show_cashier: true,
        show_customer_name: false,
        show_sku: false,
        show_barcode: false,
        show_whatsapp_qr: false,
        show_cut_line: true,
        footer_en: null,
        footer_bn: null,
    },
    logo_url: null,
    barcode_svg: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 4"/>',
    whatsapp_link: null,
    whatsapp_qr_svg: null,
};

describe('Bangla text in an English session', () => {
    it('the Bangla POS receipt speaks Bangla, not the English fallback', async () => {
        const { isLocaleLoaded } = await import('@/i18n/I18nProvider');
        const { ReceiptBody } = await import('@/features/pos/Receipt');
        const { bn } = await import('@/i18n/messages.bn');
        expect(isLocaleLoaded('bn')).toBe(false);

        render(<ReceiptBody receipt={receipt} language="bn" />);

        expect(await screen.findByRole('region', { name: bn['pos.receipt.title'] })).toBeTruthy();
        expect(screen.getByTestId('pos-receipt').textContent).toContain(bn['pos.totals.total']);
    });

    it('useCatalog loads the catalog and re-renders once it arrives', async () => {
        const { isLocaleLoaded, translate, useCatalog } = await import('@/i18n/I18nProvider');
        const { bn } = await import('@/i18n/messages.bn');
        const { en } = await import('@/i18n/messages');
        expect(translate('bn', 'pos.receipt.title')).toBe(en['pos.receipt.title']);

        function BanglaTitle() {
            useCatalog('bn');
            return <h2 lang="bn">{translate('bn', 'pos.receipt.title')}</h2>;
        }
        render(<BanglaTitle />);

        expect(await screen.findByText(bn['pos.receipt.title'])).toBeTruthy();
        expect(isLocaleLoaded('bn')).toBe(true);
    });
});
