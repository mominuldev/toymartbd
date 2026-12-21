import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { renderApp } from '@/test/renderApp';
import { fraudCheck, fraudFallback, fraudNotConnected, manager, operator, riskApi, row } from './fixtures';

afterEach(() => {
    cleanup();
    localStorage.clear();
});

const posts = (calls: ReturnType<typeof riskApi>) =>
    calls.mock.calls
        .filter(([, init]) => ['POST', 'PUT'].includes(String((init as RequestInit | undefined)?.method)))
        .map(([url, init]) => ({
            url: String(url),
            body: JSON.parse(String((init as RequestInit).body ?? 'null')) as unknown,
        }));

const urls = (calls: ReturnType<typeof riskApi>) => calls.mock.calls.map(([url]) => String(url));

describe('verification queue', () => {
    it('says in one line why each order waits, then Our score and — separately — BD Courier’s card', async () => {
        const calls = riskApi(operator);
        renderApp('/risk/queue');

        expect(await screen.findByText('TMB-26-00126')).toBeTruthy();
        const list = screen.getByRole('list', { name: 'Held orders' });
        // The strongest reason, in words — not a factor code.
        expect(within(list).getByText('Cancelled 4 of their 7 past orders')).toBeTruthy();
        expect(within(list).getByText('High 80')).toBeTruthy();
        // BD Courier's STORED line, labelled as BD Courier's (rule 24e).
        expect(within(list).getByText('BD Courier')).toBeTruthy();
        expect(within(list).getByText('61% delivered')).toBeTruthy();
        expect(within(list).getByText('Watch')).toBeTruthy();

        const panel = await screen.findByRole('region', { name: 'Chosen order' });
        const why = within(panel).getByRole('region', { name: 'Why this order is paused' });
        expect(within(why).getByText('Paused · waiting for a call')).toBeTruthy();
        expect(within(why).getByText('Our score is high for this phone')).toBeTruthy();
        expect(within(why).getByText('First order, and above the first-order limit — we always check these')).toBeTruthy();
        expect(within(panel).getByText(/never added together/)).toBeTruthy();

        // Two cards, never one number (rule 24): the held-on score and its reasons in ours…
        const ours = within(panel).getByRole('region', { name: 'Our score' });
        expect(within(ours).getByText('80')).toBeTruthy();
        expect(within(ours).getByText('+25')).toBeTruthy();
        expect(within(ours).getByText('Cancelled 4 of their 7 past orders')).toBeTruthy();
        expect(within(ours).getByText('Our record with this phone')).toBeTruthy();
        expect(within(ours).queryByText(/95%/)).toBeNull();
        // …and BD Courier's answer, asked only now that the order is open, in its own card.
        const courier = await within(panel).findByRole('region', { name: 'BD Courier' });
        expect(within(courier).getByText('95%')).toBeTruthy();
        expect(within(courier).getByText('Very good delivery record')).toBeTruthy();
        expect(within(courier).getByText(/never added to it, and never a reason to hold or cancel by itself/)).toBeTruthy();
        expect(within(courier).queryByText('80')).toBeNull();
        expect(urls(calls).filter((u) => u.endsWith('/orders/126/fraud-check'))).toHaveLength(1);
    });

    it('says “not checked yet” for a row BD Courier was never asked about, and never asks it per row', async () => {
        const calls = riskApi(operator, (url) =>
            url.includes('/risk/queue')
                ? {
                      status: 200,
                      body: {
                          data: [
                              { ...row, courier_delivery: null },
                              { ...row, id: 127, number: 'TMB-26-00127', courier_delivery: { rate: null, parcels: 0, band: 'no_record', fetched_at: '2026-11-08T08:30:00Z' } },
                          ],
                          links: {},
                          meta: { next_cursor: null, count: 2 },
                      },
                  }
                : undefined,
        );
        renderApp('/risk/queue');
        const list = await screen.findByRole('list', { name: 'Held orders' });
        expect(await within(list).findByText('Not checked yet — opens when you choose the order')).toBeTruthy();
        expect(within(list).getByText('No parcels at any courier yet')).toBeTruthy();
        expect(within(list).queryByText(/0%/)).toBeNull();
        // Only the opened order asks; the queue rows never do (rule 24e).
        await screen.findByRole('region', { name: 'BD Courier' });
        expect(urls(calls).filter((u) => u.includes('fraud-check'))).toEqual(['/api/v1/admin/orders/126/fraud-check']);
    });

    it('says in words why BD Courier cannot answer — never zeros — and labels a courier’s own check as such', async () => {
        riskApi(operator, (url) => (url.endsWith('/orders/126/fraud-check') ? { status: 200, body: fraudNotConnected } : undefined));
        renderApp('/risk/queue');
        const panel = await screen.findByRole('region', { name: 'Chosen order' });
        const courier = await within(panel).findByRole('region', { name: 'BD Courier' });
        expect(within(courier).getByText('BD Courier is not connected')).toBeTruthy();
        expect(within(courier).queryByText(/%/)).toBeNull();
        expect(within(courier).queryByRole('button', { name: 'Re-check' })).toBeNull();
        cleanup();

        riskApi(operator, (url) => (url.endsWith('/orders/126/fraud-check') ? { status: 200, body: fraudFallback } : undefined));
        renderApp('/risk/queue');
        const fallback = await screen.findByRole('region', { name: 'Courier fraud check' });
        expect(within(fallback).getByText('BD Courier’s plan has no calls left')).toBeTruthy();
        expect(within(fallback).getByText('Steadfast’s own check — not BD Courier')).toBeTruthy();
        expect(within(fallback).getByText(/our connected couriers’ official fraud checks/)).toBeTruthy();
    });

    it('offers Re-check when BD Courier gave no answer, and asks it again on a tap', async () => {
        const calls = riskApi(operator, (url) =>
            url.includes('/orders/126/fraud-check') ? { status: 200, body: { ...fraudNotConnected, reason: 'provider_error' } } : undefined,
        );
        renderApp('/risk/queue');
        const courier = await screen.findByRole('region', { name: 'BD Courier' });
        expect(within(courier).getByText('BD Courier gave no answer')).toBeTruthy();
        fireEvent.click(within(courier).getByRole('button', { name: 'Re-check' }));
        await waitFor(() => expect(urls(calls)).toContain('/api/v1/admin/orders/126/fraud-check?refresh=1'));
    });

    it('confirms with one tap, logs other outcomes with one tap — never cancels by itself', async () => {
        const calls = riskApi(operator);
        renderApp('/risk/queue');
        await screen.findByRole('heading', { name: /Call শাহরিয়ার কবির/ });

        fireEvent.click(screen.getByRole('button', { name: 'No answer' }));
        await waitFor(() => expect(posts(calls).some((p) => p.url.endsWith('/risk/orders/126/calls'))).toBe(true));
        expect(posts(calls).find((p) => p.url.endsWith('/calls'))?.body).toEqual({ outcome: 'no_answer', note: null });

        fireEvent.change(screen.getByRole('textbox', { name: /Note for the call log/ }), { target: { value: 'Landmark checked' } });
        fireEvent.click(screen.getByRole('button', { name: 'Confirmed — send to courier' }));
        await waitFor(() => expect(posts(calls).some((p) => p.url.endsWith('/risk/orders/126/verify'))).toBe(true));
        expect(posts(calls).find((p) => p.url.endsWith('/verify'))?.body).toEqual({ note: 'Landmark checked' });
        expect(posts(calls).some((p) => p.url.includes('/reject'))).toBe(false);
    });

    it('cancels only with a reason a person chose', async () => {
        const calls = riskApi(operator);
        renderApp('/risk/queue');
        fireEvent.click(await screen.findByRole('button', { name: 'Cancel order' }));

        const dialog = screen.getByRole('dialog');
        const submit = within(dialog).getByRole('button', {
            name: 'Cancel order',
        }) as HTMLButtonElement;
        expect(submit.disabled).toBe(true);
        fireEvent.change(within(dialog).getByRole('combobox', { name: /Reason/ }), { target: { value: 'fake_order' } });
        fireEvent.click(submit);
        await waitFor(() => expect(posts(calls).some((p) => p.url.endsWith('/reject'))).toBe(true));
        expect(posts(calls).find((p) => p.url.endsWith('/reject'))?.body).toEqual({ reason: 'fake_order', note: null });
    });
});

describe('phone lookup', () => {
    it('refuses an 011 number before asking the server (rule 30) and shows both cards for a valid one', async () => {
        const calls = riskApi(manager);
        renderApp('/risk/lookup');
        const input = await screen.findByRole('textbox', {
            name: 'Phone number',
        });

        fireEvent.change(input, { target: { value: '01112345678' } });
        fireEvent.click(screen.getByRole('button', { name: 'Look up' }));
        expect(await screen.findByRole('alert')).toBeTruthy();
        expect(urls(calls).some((u) => u.includes('/risk/lookup') || u.includes('fraud-check'))).toBe(false);

        fireEvent.change(input, { target: { value: '01712 046318' } });
        fireEvent.click(screen.getByRole('button', { name: 'Look up' }));
        const ours = await screen.findByRole('region', { name: 'Our score' });
        expect(urls(calls).some((u) => u.includes('/risk/lookup?phone=01712046318'))).toBe(true);
        // A verdict from OUR level only; BD Courier's record is its own card (rules 24, 24e).
        expect(screen.getByRole('heading', { name: 'Nothing worrying in our orders' })).toBeTruthy();
        expect(within(ours).getByText('17')).toBeTruthy();
        expect(within(ours).getByText('Our record with this phone')).toBeTruthy();
        const courier = await screen.findByRole('region', { name: 'BD Courier' });
        expect(urls(calls)).toContain('/api/v1/admin/risk/fraud-check?phone=01712046318');
        expect(within(courier).getByText('95%')).toBeTruthy();
        expect(within(courier).getByText('RedX')).toBeTruthy();
        expect(within(courier).getByText(/দুইবার পার্সেল নেননি/)).toBeTruthy();
        expect(within(ours).queryByText('95%')).toBeNull();

        const status = screen.getByRole('region', { name: 'List status' });
        expect(within(status).getByText('No list')).toBeTruthy();
        expect(within(status).getByRole('button', { name: 'Change list' })).toBeTruthy();
        expect(screen.getByText('TMB-26-00126')).toBeTruthy();
    });

    it('shows BD Courier’s plan-limit fallback as the couriers’ own checks, labelled — never mixed into our score', async () => {
        riskApi(manager, (url) => (url.includes('/risk/fraud-check?') ? { status: 200, body: fraudFallback } : undefined));
        renderApp('/risk/lookup?phone=01712046318');
        const courier = await screen.findByRole('region', { name: 'Courier fraud check' });
        expect(within(courier).getByText('Steadfast’s own check — not BD Courier')).toBeTruthy();
        expect(within(courier).getByText('Rate only · no parcel counts')).toBeTruthy();
        expect(within(courier).getByText('10+ parcels')).toBeTruthy();
        expect(within(screen.getByRole('region', { name: 'Our score' })).queryByText('10%')).toBeNull();
    });

    it('renders in Bangla with Western digits', async () => {
        riskApi(manager, (url) => (url.includes('/risk/fraud-check?') ? { status: 200, body: { ...fraudCheck } } : undefined));
        renderApp('/risk/lookup?phone=01712046318', { locale: 'bn' });
        expect(await screen.findByText('খুব ভালো ডেলিভারি রেকর্ড')).toBeTruthy();
        expect(screen.getByText('17')).toBeTruthy();
        expect(screen.getByText('95%')).toBeTruthy();
        expect(screen.getByText('আগের 3টি অর্ডারের 2টি বাতিল করেছেন')).toBeTruthy();
    });
});

describe('risk rules', () => {
    it('saves weights and thresholds as numbers; the server validates the total', async () => {
        const calls = riskApi(manager);
        renderApp('/risk/rules');
        const first = await screen.findByRole('textbox', {
            name: 'Points for First order',
        });
        await waitFor(() => expect((first as HTMLInputElement).value).toBe('10'));
        fireEvent.change(first, { target: { value: '5' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save rules' }));

        await waitFor(() => expect(posts(calls)).toHaveLength(1));
        expect(posts(calls)[0]).toMatchObject({
            url: '/api/v1/admin/risk/rules',
            body: {
                weights: { first_order: 5, cancellation_rate: 25 },
                high_threshold: 70,
                first_order_hold_threshold: '3000.00',
            },
        });
    });

    it('keeps each factor setting inside its sentence and shows the points used as you type', async () => {
        const calls = riskApi(manager);
        renderApp('/risk/rules');
        const minutes = await screen.findByRole('textbox', { name: 'Minutes between orders' });
        await waitFor(() => expect((minutes as HTMLInputElement).value).toBe('10'));
        expect(screen.getByText('95')).toBeTruthy();
        expect(screen.getByText('5 points left')).toBeTruthy();
        expect(screen.getByText('All changes saved')).toBeTruthy();

        fireEvent.change(screen.getByRole('textbox', { name: 'Points for Thin address' }), { target: { value: '15' } });
        expect(screen.getByText('105')).toBeTruthy();
        expect(screen.getAllByText('Over 100 — lower some points before saving.').length).toBeGreaterThan(0);
        expect(screen.getByText('1 unsaved change')).toBeTruthy();

        fireEvent.change(minutes, { target: { value: '20' } });
        expect(screen.getByText('2 unsaved changes')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Save rules' }));
        await waitFor(() => expect(posts(calls)).toHaveLength(1));
        expect(posts(calls)[0]?.body).toMatchObject({ rapid_repeat_minutes: 20, value_norm_multiplier: 2, weights: { address_quality: 15 } });
    });

    it('groups the signs and moves a threshold from its slider without crossing the other', async () => {
        const calls = riskApi(manager);
        renderApp('/risk/rules');
        const history = await screen.findByRole('group', { name: 'From their past orders' });
        expect(within(history).getByText('Cancels a lot')).toBeTruthy();
        expect(within(screen.getByRole('group', { name: 'About this order' })).getByText('Thin address')).toBeTruthy();

        const look = screen.getByRole('slider', { name: 'Where “worth a look” begins' });
        await waitFor(() => expect(look.getAttribute('aria-valuenow')).toBe('40'));
        fireEvent.keyDown(look, { key: 'End' });
        expect((screen.getByRole('textbox', { name: '“Worth a look” from' }) as HTMLInputElement).value).toBe('69');
        const pause = screen.getByRole('slider', { name: 'Where “pause for a call” begins' });
        fireEvent.keyDown(pause, { key: 'PageUp' });
        expect(pause.getAttribute('aria-valuenow')).toBe('80');

        fireEvent.click(screen.getByRole('button', { name: 'Save rules' }));
        await waitFor(() => expect(posts(calls)).toHaveLength(1));
        expect(posts(calls)[0]?.body).toMatchObject({ medium_threshold: 69, high_threshold: 80 });
    });
});

describe('courier fraud check — BD Courier', () => {
    it('sums up the connection in the rail and switches the courier fallback there', async () => {
        const calls = riskApi(manager);
        renderApp('/risk/rules');
        const card = await screen.findByRole('region', { name: 'Courier fraud check' });
        expect(within(card).getByText('BD Courier · key ••••a1f3')).toBeTruthy();
        expect(within(card).getByText('Connected')).toBeTruthy();

        const fallback = within(card).getByRole('switch', { name: 'Use the connected couriers’ own checks when BD Courier can’t answer' });
        expect(fallback.getAttribute('aria-checked')).toBe('true');
        fireEvent.click(fallback);
        await waitFor(() => expect(posts(calls).some((p) => p.url === '/api/v1/admin/risk/fraud-check/settings')).toBe(true));
        expect(posts(calls).find((p) => p.url === '/api/v1/admin/risk/fraud-check/settings')?.body).toEqual({ use_courier_checks: false });
    });

    it('opens Manage connection as a drawer that shows the key only as its last four characters', async () => {
        const calls = riskApi(manager);
        renderApp('/risk/rules');
        const card = await screen.findByRole('region', { name: 'Courier fraud check' });
        fireEvent.click(within(card).getByRole('button', { name: 'Manage connection' }));
        const drawer = await screen.findByRole('dialog', { name: 'Courier fraud check — BD Courier' });
        const key = within(drawer).getByLabelText('API key') as HTMLInputElement;
        expect(key.value).toBe('');
        expect(key.placeholder).toBe('••••a1f3');
        expect(within(drawer).getByText(/never added to it, and never a reason by itself/)).toBeTruthy();

        fireEvent.change(key, { target: { value: 'new-key-9z8y' } });
        fireEvent.click(within(drawer).getByRole('button', { name: 'Save' }));
        await waitFor(() => expect(posts(calls).some((p) => p.url === '/api/v1/admin/risk/providers/bdcourier')).toBe(true));
        expect(posts(calls).find((p) => p.url === '/api/v1/admin/risk/providers/bdcourier')?.body).toMatchObject({ api_key: 'new-key-9z8y' });

        fireEvent.click(within(drawer).getByRole('button', { name: 'Close' }));
        await waitFor(() => expect(screen.queryByRole('dialog', { name: 'Courier fraud check — BD Courier' })).toBeNull());
    });

    it('is read-only without risk.manage_rules', async () => {
        riskApi(operator);
        renderApp('/risk/rules');
        const card = await screen.findByRole('region', { name: 'Courier fraud check' });
        expect(within(card).queryByRole('switch')).toBeNull();
        fireEvent.click(within(card).getByRole('button', { name: 'View connection' }));
        const drawer = await screen.findByRole('dialog', { name: 'Courier fraud check — BD Courier' });
        expect(within(drawer).queryByRole('switch')).toBeNull();
        expect(within(drawer).queryByRole('button', { name: 'Save' })).toBeNull();
        expect((within(drawer).getByLabelText('API key') as HTMLInputElement).disabled).toBe(true);
    });
});
