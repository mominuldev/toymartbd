import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { renderApp } from '@/test/renderApp';
import type { Me } from '@/features/auth/api';
import { branchRows, branchSummary, inventoryApi, inventoryStaff, puzzle, blaster, quote, summary, tricycle } from './fixtures';

/* Figma B · 48 Inventory · Premium (section 687:55210): row actions, the row menu, selection and
   the bulk bar (quote → transfer), export, the footer, the empty tab, one branch, Adjust stock. */

afterEach(() => {
    cleanup();
    localStorage.clear();
});

type Calls = ReturnType<typeof inventoryApi>;
const urls = (calls: Calls) => calls.mock.calls.map(([url]) => String(url));
const postTo = (calls: Calls, path: string) => {
    // The latest: a selection re-quotes on every change.
    const call = [...calls.mock.calls].reverse().find(([url, init]) => String(url).endsWith(path) && (init as RequestInit | undefined)?.method === 'POST');
    if (!call) return null;
    const init = call[1] as RequestInit;
    return { body: JSON.parse(String(init.body)) as unknown, headers: init.headers as Record<string, string> };
};
const page = <T,>(data: T[], next: string | null = null) => ({ status: 200, body: { data, links: { next: null }, meta: { next_cursor: next } } });

/** Everything: transfers and purchase orders as well as adjustments. */
const owner: Me = { ...inventoryStaff, permissions: [...inventoryStaff.permissions, 'inventory.transfer', 'purchasing.create'] };

const rows = [branchRows[0]!, branchRows[1]!, tricycle];
const branches = (url: string) => {
    if (url.includes('/inventory/summary')) return { status: 200, body: { ...branchSummary, counts: { all: 3, low: 1, out: 1, overstock: 5, idle: 11 } } };
    if (url.includes('/inventory/stock?') || url.endsWith('/inventory/stock')) return page(rows);
    return undefined;
};

function itemLabel(el: Element): string {
    const hint = document.getElementById(el.getAttribute('aria-describedby') ?? '')?.textContent ?? '';
    return (el.textContent ?? '').replace(hint, '');
}
const rowOf = (table: HTMLElement, name: string) => within(table).getByText(name).closest('tr') as HTMLElement;

describe('row actions (B · 48 687:55211)', () => {
    it('puts Transfer on a row the server can fill from a branch, Create PO on a short row it cannot, nothing on a healthy one', async () => {
        inventoryApi(owner, branches);
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        const puzzleRow = rowOf(table, 'Wooden Alphabet Puzzle');
        // Available with "reorder at N"; the suggested source's chip is highlighted.
        expect(within(puzzleRow).getByText('reorder at 12')).toBeTruthy();
        expect(puzzleRow.querySelector('[data-suggested]')?.getAttribute('title')).toBe('Chattogram · Agrabad: 4 available');
        fireEvent.click(within(puzzleRow).getByRole('button', { name: 'Transfer 4 from Chattogram · Agrabad' }));
        const dialog = await screen.findByRole('dialog', { name: 'Transfer stock' });
        // The server's suggested quantity (`transfer_from.quantity`), not everything the source has.
        expect((within(dialog).getByLabelText(/Units to move/) as HTMLInputElement).value).toBe('4');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Cancel' }));

        const trike = rowOf(table, 'Kids Tricycle with Push Handle');
        expect(within(trike).queryByRole('button', { name: /^Transfer/ })).toBeNull();
        expect(within(trike).getByRole('link', { name: 'Create PO' }).getAttribute('href')).toBe('/purchasing/new?sku=TMB-TRC-PH');

        const healthy = rowOf(table, 'Foam Blaster X2');
        expect(within(healthy).queryByRole('button', { name: /^Transfer/ })).toBeNull();
        expect(within(healthy).queryByRole('link', { name: 'Create PO' })).toBeNull();
    });

    it('hides Transfer and Create PO from a role without inventory.transfer and purchasing.create', async () => {
        inventoryApi(inventoryStaff, branches);
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        expect(within(table).queryByRole('button', { name: /^Transfer/ })).toBeNull();
        expect(within(table).queryByRole('link', { name: 'Create PO' })).toBeNull();
    });

    it('opens the row menu with its header, the suggested transfer first, hints, and the ledger last', async () => {
        inventoryApi(owner, branches);
        renderApp('/inventory');
        await screen.findByRole('table');

        fireEvent.click(screen.getByRole('button', { name: 'Actions for Wooden Alphabet Puzzle' }));
        const menu = await screen.findByRole('menu');
        expect(within(menu).getByText('Wooden Alphabet Puzzle')).toBeTruthy();
        expect(within(menu).getByText('TMB-WAP-BN · 6 available at Dhaka HQ · Mirpur')).toBeTruthy();
        const items = within(menu).getAllByRole('menuitem');
        expect(items.map(itemLabel)).toEqual(['Transfer 4 from Chattogram · Agrabad', 'Adjust stock', 'Create purchase order', 'View stock ledger']);
        expect(document.getElementById(items[0]!.getAttribute('aria-describedby')!)?.textContent).toBe('Suggested · Chattogram · Agrabad has 4 available');
        expect(document.getElementById(items[1]!.getAttribute('aria-describedby')!)?.textContent).toBe('Damage, loss, found, recount…');
        expect(document.getElementById(items[3]!.getAttribute('aria-describedby')!)?.textContent).toBe('Every movement for this variant');

        fireEvent.click(items[1]!);
        expect(await screen.findByRole('dialog', { name: 'Adjust stock' })).toBeTruthy();
    });
});

describe('selection and the bulk bar (B · 48 689:55631)', () => {
    it('asks the server for a plan, then sends the suggested branch’s lines as one transfer, exactly as quoted', async () => {
        const covered = {
            ...quote,
            sources: [{ ...quote.sources[0]!, lines: [quote.sources[0]!.lines[0]!, { variant_id: 14, available: 12, spare: 10, quantity: 10 }], units: 14, covers: 2, covers_all: true }, quote.sources[1]!],
            suggested_source_id: 2,
        };
        const calls = inventoryApi(owner, (url, init) => (url.endsWith('/replenishment/quote') && init?.method === 'POST' ? { status: 200, body: covered } : branches(url)));
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Wooden Alphabet Puzzle' }));
        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Kids Tricycle with Push Handle' }));
        const bar = await screen.findByRole('region', { name: 'Selected variants' });
        expect(within(bar).getByText('2 variants selected')).toBeTruthy();
        expect(await within(bar).findByText('Chattogram · Agrabad has stock for both')).toBeTruthy();
        expect(postTo(calls, '/inventory/replenishment/quote')?.body).toEqual({ location_id: 1, variant_ids: [11, 14] });

        fireEvent.click(within(bar).getByRole('button', { name: 'Transfer stock' }));
        await waitFor(() => expect(postTo(calls, '/inventory/transfers')).not.toBeNull());
        const sent = postTo(calls, '/inventory/transfers')!;
        expect(sent.body).toEqual({
            from_location_id: 2,
            to_location_id: 1,
            note: null,
            lines: [
                { variant_id: 11, quantity: 4 },
                { variant_id: 14, quantity: 10 },
            ],
        });
        expect(sent.headers['Idempotency-Key']).toMatch(/^[0-9a-f-]{36}$/);
        expect(await screen.findByText('Transfer TRF-2026-0003 done · 14 units from Chattogram · Agrabad')).toBeTruthy();
        // Done: the selection clears and the bar goes.
        await waitFor(() => expect(screen.queryByRole('region', { name: 'Selected variants' })).toBeNull());
    });

    it('says what a partial source can send, and selects every loaded row from the bar', async () => {
        inventoryApi(owner, branches);
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Wooden Alphabet Puzzle' }));
        const bar = await screen.findByRole('region', { name: 'Selected variants' });
        expect(await within(bar).findByText('Chattogram · Agrabad can send 4 units towards these')).toBeTruthy();

        fireEvent.click(within(bar).getByRole('button', { name: 'Select all 3 variants' }));
        expect(within(bar).getByText('3 variants selected')).toBeTruthy();
        expect((within(table).getByRole('checkbox', { name: 'Select every variant shown' }) as HTMLInputElement).checked).toBe(true);
        expect(within(bar).queryByRole('button', { name: /^Select all/ })).toBeNull();

        fireEvent.click(within(bar).getByRole('button', { name: 'Clear selection' }));
        expect(screen.queryByRole('region', { name: 'Selected variants' })).toBeNull();
    });

    it('exports the tab’s list with its filters as a server-built file', async () => {
        inventoryApi(owner, branches);
        renderApp('/inventory?state=low&q=puzzle');
        const table = await screen.findByRole('table');

        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Wooden Alphabet Puzzle' }));
        const bar = await screen.findByRole('region', { name: 'Selected variants' });
        const link = within(bar).getByRole('link', { name: 'Export CSV' });
        expect(link.getAttribute('href')).toBe('/api/v1/admin/inventory/stock/export?filter%5Blocation_id%5D=1&filter%5Bstate%5D=low&filter%5Bsearch%5D=puzzle&format=csv');
        expect(link.hasAttribute('download')).toBe(true);
        const xlsx = within(bar).getByRole('link', { name: 'Export Excel' });
        expect(xlsx.getAttribute('href')).toBe('/api/v1/admin/inventory/stock/export?filter%5Blocation_id%5D=1&filter%5Bstate%5D=low&filter%5Bsearch%5D=puzzle&format=xlsx');
        expect(xlsx.hasAttribute('download')).toBe(true);
    });

    it('opens a purchase order with each line’s server order quantity', async () => {
        inventoryApi(owner, branches);
        const { router } = renderApp('/inventory');
        const table = await screen.findByRole('table');

        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Wooden Alphabet Puzzle' }));
        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Kids Tricycle with Push Handle' }));
        const bar = await screen.findByRole('region', { name: 'Selected variants' });
        const create = within(bar).getByRole('button', { name: 'Create purchase order' }) as HTMLButtonElement;
        await waitFor(() => expect(create.disabled).toBe(false));
        fireEvent.click(create);

        await waitFor(() => expect(router.state.location.pathname).toBe('/purchasing/new'));
        const state = router.state.location.state as { restock: { location_id: number; lines: { row: { variant_id: number }; quantity: number }[] } };
        expect(state.restock.location_id).toBe(1);
        expect(state.restock.lines.map((l) => [l.row.variant_id, l.quantity])).toEqual([
            [11, 18],
            [14, 10],
        ]);
    });

    it('hides the bulk Transfer and Create purchase order from a role without them', async () => {
        inventoryApi(inventoryStaff, branches);
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Wooden Alphabet Puzzle' }));
        const bar = await screen.findByRole('region', { name: 'Selected variants' });
        expect(within(bar).queryByRole('button', { name: 'Transfer stock' })).toBeNull();
        expect(within(bar).queryByRole('button', { name: 'Create purchase order' })).toBeNull();
        expect(within(bar).getByRole('link', { name: 'Export CSV' })).toBeTruthy();
    });
});

describe('stock already on order (owner decision 2026-11-29)', () => {
    // The tricycle is out, but 10 units on open POs to this location cover its need: the server nets the order to 0.
    const coveredTrike = { ...tricycle, incoming: 10, incoming_expected: '2026-12-05', order_quantity: 0, covered_by_incoming: true };
    const onOrderRows = (url: string) => {
        if (url.includes('/inventory/summary')) return { status: 200, body: branchSummary };
        if (url.includes('/inventory/stock?') || url.endsWith('/inventory/stock')) return page([branchRows[0]!, branchRows[1]!, coveredTrike]);
        return undefined;
    };

    it('shows “N already on order” in place of Create PO, and says why in the row menu', async () => {
        inventoryApi(owner, onOrderRows);
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        const trike = rowOf(table, 'Kids Tricycle with Push Handle');
        expect(within(trike).queryByRole('link', { name: 'Create PO' })).toBeNull();
        expect(within(trike).getByText('10 already on order').getAttribute('title')).toMatch(/already cover the shortfall/);

        fireEvent.click(screen.getByRole('button', { name: 'Actions for Kids Tricycle with Push Handle' }));
        const menu = await screen.findByRole('menu');
        const po = within(menu).getAllByRole('menuitem').find((el) => itemLabel(el) === 'Create purchase order')!;
        expect(document.getElementById(po.getAttribute('aria-describedby')!)?.textContent).toBe('10 already on order — covers the shortfall');
    });

    it('leaves a covered line out of the bulk purchase order and says so', async () => {
        const netted = {
            ...quote,
            lines: [
                { ...quote.lines[0]!, incoming: 6, order_quantity: 12 },
                { ...quote.lines[1]!, incoming: 10, order_quantity: 0, covered_by_incoming: true },
            ],
        };
        inventoryApi(owner, (url, init) => (url.endsWith('/replenishment/quote') && init?.method === 'POST' ? { status: 200, body: netted } : onOrderRows(url)));
        const { router } = renderApp('/inventory');
        const table = await screen.findByRole('table');

        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Wooden Alphabet Puzzle' }));
        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Kids Tricycle with Push Handle' }));
        const bar = await screen.findByRole('region', { name: 'Selected variants' });
        expect(await within(bar).findByText(/1 already covered by open purchase orders/)).toBeTruthy();
        const create = within(bar).getByRole('button', { name: 'Create purchase order' }) as HTMLButtonElement;
        await waitFor(() => expect(create.disabled).toBe(false));
        fireEvent.click(create);

        await waitFor(() => expect(router.state.location.pathname).toBe('/purchasing/new'));
        const state = router.state.location.state as { restock: { lines: { row: { variant_id: number }; quantity: number }[] } };
        // The server's net quantities, as sent: the puzzle less its 6 on order, no tricycle line.
        expect(state.restock.lines.map((l) => [l.row.variant_id, l.quantity])).toEqual([[11, 12]]);
    });

    it('disables the bulk purchase order when open POs cover every short variant', async () => {
        const allCovered = {
            ...quote,
            lines: quote.lines.map((l) => ({ ...l, incoming: l.need, order_quantity: 0, covered_by_incoming: true })),
        };
        inventoryApi(owner, (url, init) => (url.endsWith('/replenishment/quote') && init?.method === 'POST' ? { status: 200, body: allCovered } : onOrderRows(url)));
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Wooden Alphabet Puzzle' }));
        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Kids Tricycle with Push Handle' }));
        const bar = await screen.findByRole('region', { name: 'Selected variants' });
        expect(await within(bar).findByText(/Open purchase orders already cover every short variant/)).toBeTruthy();
        expect((within(bar).getByRole('button', { name: 'Create purchase order' }) as HTMLButtonElement).disabled).toBe(true);
    });
});

describe('footer and empty tab', () => {
    it('shows “Showing N of M” from the summary’s tab count, and loads more', async () => {
        const calls = inventoryApi(inventoryStaff, (url) => {
            if (url.includes('/inventory/summary')) return { status: 200, body: { ...summary, counts: { ...summary.counts, all: 412 } } };
            if (url.includes('cursor=next1')) return page([tricycle]);
            if (url.includes('/inventory/stock')) return page([puzzle, blaster], 'next1');
            return undefined;
        });
        renderApp('/inventory');
        await screen.findByRole('table');

        expect(await screen.findByText('Showing 2 of 412 variants at Dhaka HQ · Mirpur')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Load more' }));
        await waitFor(() => expect(urls(calls).some((u) => u.includes('cursor=next1'))).toBe(true));
        expect(await screen.findByText('Showing 3 of 412 variants at Dhaka HQ · Mirpur')).toBeTruthy();
    });

    it('names the all-clear on an empty Out of stock tab and points to Low stock', async () => {
        inventoryApi(inventoryStaff, (url) => (url.includes('filter%5Bstate%5D=out') ? page([]) : undefined));
        const { router } = renderApp('/inventory?state=out');

        expect(await screen.findByText('Nothing in this view')).toBeTruthy();
        expect(screen.getByText('No variant is out of stock at Dhaka HQ · Mirpur. Low stock (1) is where to look next.')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Show low stock' }));
        await waitFor(() => expect(router.state.location.search).toBe('?state=low'));
    });
});

describe('a single branch (B · 48 689:57826)', () => {
    it('has no branch cards, Other branches column or Transfer: a short row gets Create PO', async () => {
        inventoryApi(owner, (url) => (url.includes('/inventory/stock') ? page([puzzle, blaster, { ...tricycle, elsewhere: [] }]) : undefined));
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        expect(screen.getByText('At Dhaka HQ · Mirpur · stock changes only through movements (sale, purchase, adjustment, transfer)')).toBeTruthy();
        expect(screen.queryByRole('group', { name: 'Stock locations' })).toBeNull();
        expect(within(table).queryByRole('columnheader', { name: 'Other branches' })).toBeNull();
        expect(screen.queryByRole('button', { name: /Transfer/ })).toBeNull();
        expect(within(rowOf(table, 'Wooden Alphabet Puzzle')).getByRole('link', { name: 'Create PO' }).getAttribute('href')).toBe('/purchasing/new?sku=TMB-WAP-BN');

        fireEvent.click(screen.getByRole('button', { name: 'Actions for Wooden Alphabet Puzzle' }));
        expect(within(await screen.findByRole('menu')).queryByRole('menuitem', { name: /Transfer/ })).toBeNull();
        fireEvent.keyDown(screen.getByRole('menu'), { key: 'Escape' });

        fireEvent.click(within(table).getByRole('checkbox', { name: 'Select Wooden Alphabet Puzzle' }));
        const bar = await screen.findByRole('region', { name: 'Selected variants' });
        expect(within(bar).queryByRole('button', { name: 'Transfer stock' })).toBeNull();
        expect(within(bar).getByRole('button', { name: 'Create purchase order' })).toBeTruthy();
    });
});

describe('Adjust stock dialog (B · 48 691:57522)', () => {
    it('picks the reason from chips, steps the amount, switches Change by / Counted, and never shows a new on-hand', async () => {
        const calls = inventoryApi(inventoryStaff);
        renderApp('/inventory');
        const table = await screen.findByRole('table');

        fireEvent.click(within(table).getByRole('button', { name: 'Actions for Wooden Alphabet Puzzle' }));
        fireEvent.click(within(await screen.findByRole('menu')).getByRole('menuitem', { name: 'Adjust stock' }));
        const dialog = await screen.findByRole('dialog', { name: 'Adjust stock' });

        const reasons = within(dialog).getByRole('radiogroup', { name: 'Reason' });
        expect(within(reasons).getAllByRole('radio').map((r) => r.textContent)).toEqual(['Damaged', 'Lost', 'Theft', 'Expired', 'Gift or sample', 'Found', 'Stock count', 'Correction']);
        expect(within(reasons).getByRole('radio', { name: 'Damaged' }).getAttribute('aria-checked')).toBe('true');

        // The label follows the reason; the stepper only steps the typed number.
        const amount = within(dialog).getByLabelText('Units removed') as HTMLInputElement;
        fireEvent.click(within(dialog).getByRole('button', { name: 'One more' }));
        fireEvent.click(within(dialog).getByRole('button', { name: 'One more' }));
        fireEvent.click(within(dialog).getByRole('button', { name: 'One fewer' }));
        fireEvent.click(within(dialog).getByRole('button', { name: 'One more' }));
        expect(amount.value).toBe('2');
        fireEvent.click(within(reasons).getByRole('radio', { name: 'Found' }));
        expect(within(dialog).getByLabelText('Units added')).toBeTruthy();
        fireEvent.click(within(reasons).getByRole('radio', { name: 'Correction' }));
        expect(within(dialog).getByLabelText('Change in units')).toBeTruthy();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Counted' }));
        expect(within(dialog).getByLabelText('Counted on hand')).toBeTruthy();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Change by' }));
        fireEvent.click(within(reasons).getByRole('radio', { name: 'Theft' }));

        // The server's figures only — no client-side "new on hand" anywhere.
        expect(dialog.querySelector('dl')?.textContent).toBe('On hand8Reserved2Available6');
        expect(within(dialog).queryByText(/new on hand/i)).toBeNull();
        expect(within(dialog).getByText('Adjustments above the approval limit wait for a manager before stock moves. The server works out the new on-hand figure.')).toBeTruthy();

        fireEvent.click(within(dialog).getByRole('button', { name: 'Record adjustment' }));
        await waitFor(() => expect(postTo(calls, '/inventory/adjustments')).not.toBeNull());
        expect(postTo(calls, '/inventory/adjustments')!.body).toEqual({ reason: 'theft', note: null, location_id: null, lines: [{ variant_id: 11, quantity: -2 }] });
    });

    it('renders the chips in Bangla with Western digits', async () => {
        inventoryApi(inventoryStaff);
        renderApp('/inventory', { locale: 'bn' });
        await screen.findByRole('table');

        fireEvent.click(screen.getByRole('button', { name: 'নতুন সমন্বয়' }));
        const dialog = await screen.findByRole('dialog');
        expect(within(dialog).getByRole('radio', { name: 'নষ্ট হয়েছে' })).toBeTruthy();
        expect(within(dialog).getByLabelText('কমানো ইউনিট')).toBeTruthy();
    });
});
