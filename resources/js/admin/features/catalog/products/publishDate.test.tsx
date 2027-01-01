import { cleanup, fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { renderApp } from '@/test/renderApp';
import type { Product } from './api';
import { owner, product, productApi, sentBody, variant } from './fixtures';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const simple: Product = {
    ...product, type: 'simple', options: [], relations: [], status: 'active', published_at: '2026-11-01T00:00:42Z',
    variants: [variant(100, [10, 20], { attribute_values: [], price: '1850.00', cost_price: '1120.00' })],
};

async function open() {
    const calls = productApi(owner, (url) => (url.endsWith('/products/42') ? { status: 200, body: simple } : undefined));
    renderApp('/products/42');
    return { calls, date: (await screen.findByLabelText(/^Publish date/)) as HTMLInputElement };
}
const save = () => fireEvent.click(screen.getAllByRole('button', { name: /^Save/ })[0]!);

describe('product publish date', () => {
    it('shows the date in Dhaka time and sends a new one with its offset', async () => {
        const { calls, date } = await open();
        expect(date.value).toBe('2026-11-01T06:00');
        fireEvent.change(date, { target: { value: '2999-01-05T09:30' } });
        expect(await screen.findByText(/Hidden from the store until then/)).toBeTruthy();
        save();
        await waitFor(() => expect(sentBody(calls, 'PUT')).toMatchObject({ published_at: '2999-01-05T09:30:00+06:00' }));
    });

    it('leaves the date alone when something else changes, and puts it back when emptied', async () => {
        const { calls, date } = await open();
        fireEvent.change(date, { target: { value: '' } });
        fireEvent.blur(date);
        await waitFor(() => expect(date.value).toBe('2026-11-01T06:00'));
        fireEvent.change(screen.getByLabelText(/^Name \(English\)/), { target: { value: 'Renamed' } });
        save();
        await waitFor(() => expect(sentBody(calls, 'PUT')).toMatchObject({ published_at: '2026-11-01T00:00:42Z' }));
    });
});
