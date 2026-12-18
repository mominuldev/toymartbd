<?php

declare(strict_types=1);

use App\Domain\Inventory\Actions\SetReorderLevels;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Services\Replenishment;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Models\Enums\Role;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Inventory\InventoryOpsKit as Kit;

/*
 * The Inventory premium redesign's backing data (2026-11-28): the per-row transfer
 * quantity, the bulk bar's replenishment quote, the bulk transfer and draft purchase
 * order it prefills (both through the existing endpoints), and the stock list export.
 */

const RPL_API = '/api/v1/admin/inventory';

function rplLevels(int $locationId, array $levels): void
{
    app(SetReorderLevels::class)->handle($locationId, $levels);
}

/** @return list<list<string>> */
function rplCsv(string $body): array
{
    $body = str_starts_with($body, "\xEF\xBB\xBF") ? substr($body, 3) : $body;
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $body);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, escape: '\\')) !== false) {
        $rows[] = $row;
    }

    return $rows;
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);

    Kit::user(Role::InventoryStaff);
    $this->main = StockLocation::defaultId();
    $this->ctg = Kit::branch()->id;
    $this->syl = Kit::branch('syl', 'Sylhet pickup point')->id;

    $this->puzzle = Kit::variant('Wooden Alphabet Puzzle', '310.00');
    $this->doll = Kit::variant('Fashion Doll Deluxe Set', '1480.00', 'ফ্যাশন পুতুল');
    $this->brick = Kit::variant('Brick Box 500', '1120.00', 'ব্রিক বক্স');

    // Dhaka: puzzle 6 (point 12, qty 10) low; doll 2 (point 6) low; brick 40 (point 8) healthy.
    Kit::stock($this->puzzle->id, 6);
    Kit::stock($this->doll->id, 2);
    Kit::stock($this->brick->id, 40);
    rplLevels($this->main, [
        $this->puzzle->id => ['point' => 12, 'quantity' => 10],
        $this->doll->id => ['point' => 6, 'quantity' => 0],
        $this->brick->id => ['point' => 8, 'quantity' => 0],
    ]);

    // Chattogram has plenty of both short ones; Sylhet has doll units but keeps 3 for itself.
    Kit::stock($this->puzzle->id, 30, $this->ctg);
    Kit::stock($this->doll->id, 10, $this->ctg);
    Kit::stock($this->doll->id, 4, $this->syl);
    rplLevels($this->syl, [$this->doll->id => ['point' => 3, 'quantity' => 0]]);
});

it('works out need, spare and order quantity on the server', function (): void {
    expect(Replenishment::need(6, 12, 10))->toBe(16)   // up to point + reorder quantity
        ->and(Replenishment::need(2, 6, 0))->toBe(5)     // up to point + 1
        ->and(Replenishment::need(0, 0, 0))->toBe(1)     // out with no levels set
        ->and(Replenishment::need(-2, 0, 0))->toBe(3)    // drifted below zero
        ->and(Replenishment::need(9, 8, 5))->toBe(0)     // not short
        ->and(Replenishment::spare(4, 3))->toBe(1)
        ->and(Replenishment::spare(2, 3))->toBe(0)
        ->and(Replenishment::orderQuantity(5, 10))->toBe(10)
        ->and(Replenishment::orderQuantity(16, 10))->toBe(16);
});

it('puts need, order quantity and a transfer quantity on each stock row', function (): void {
    $rows = collect($this->getJson(RPL_API.'/stock')->assertOk()->json('data'))->keyBy('variant_id');

    expect($rows[$this->puzzle->id])->toMatchArray(['state' => 'low', 'need' => 16, 'order_quantity' => 16])
        ->and($rows[$this->puzzle->id]['transfer_from'])->toBe(['location_id' => $this->ctg, 'code' => 'ctg', 'available' => 30, 'quantity' => 16])
        ->and($rows[$this->doll->id])->toMatchArray(['need' => 5, 'order_quantity' => 5])
        // Chattogram has 10 spare, Sylhet only 1 above its own point: Chattogram wins.
        ->and($rows[$this->doll->id]['transfer_from'])->toBe(['location_id' => $this->ctg, 'code' => 'ctg', 'available' => 10, 'quantity' => 5])
        ->and($rows[$this->brick->id])->toMatchArray(['state' => null, 'need' => 0, 'order_quantity' => 0, 'transfer_from' => null])
        // `elsewhere` keeps its published shape: no reorder point.
        ->and(array_keys($rows[$this->doll->id]['elsewhere'][0]))->toBe(['location_id', 'code', 'on_hand', 'available']);
});

it('never suggests drawing a source below its own reorder point', function (): void {
    rplLevels($this->ctg, [$this->doll->id => ['point' => 10, 'quantity' => 0]]);

    $row = collect($this->getJson(RPL_API.'/stock')->json('data'))->firstWhere('variant_id', $this->doll->id);

    // Chattogram now has no spare; Sylhet has 1.
    expect($row['transfer_from'])->toBe(['location_id' => $this->syl, 'code' => 'syl', 'available' => 4, 'quantity' => 1]);
});

it('quotes a replenishment plan for a selection, best source first', function (): void {
    $quote = $this->postJson(RPL_API.'/replenishment/quote', ['variant_ids' => [$this->puzzle->id, $this->doll->id, $this->brick->id]])
        ->assertOk();

    expect($quote->json('location_id'))->toBe($this->main)
        ->and($quote->json('short'))->toBe(2)
        ->and(collect($quote->json('lines'))->map(fn (array $l) => [$l['variant_id'], $l['need'], $l['order_quantity'], $l['state']])->all())->toBe([
            [$this->puzzle->id, 16, 16, 'low'],
            [$this->doll->id, 5, 5, 'low'],
            [$this->brick->id, 0, 0, null],
        ])
        ->and(array_column($quote->json('sources'), 'code'))->toBe(['ctg', 'syl'])
        ->and($quote->json('sources.0'))->toMatchArray(['name' => 'Chattogram branch', 'name_bn' => 'চট্টগ্রাম শাখা', 'units' => 21, 'covers' => 2, 'covers_all' => true])
        ->and($quote->json('sources.0.lines'))->toBe([
            ['variant_id' => $this->puzzle->id, 'available' => 30, 'spare' => 30, 'quantity' => 16],
            ['variant_id' => $this->doll->id, 'available' => 10, 'spare' => 10, 'quantity' => 5],
            ['variant_id' => $this->brick->id, 'available' => 0, 'spare' => 0, 'quantity' => 0],
        ])
        ->and($quote->json('sources.1'))->toMatchArray(['units' => 1, 'covers' => 0, 'covers_all' => false])
        ->and($quote->json('suggested_source_id'))->toBe($this->ctg);
});

it('names no suggested source when nobody covers every short variant', function (): void {
    $quote = $this->postJson(RPL_API.'/replenishment/quote', [
        'location_id' => $this->syl,
        'variant_ids' => [$this->puzzle->id, $this->brick->id],
    ])->assertOk();

    // In Sylhet the puzzle and the brick box are both out; Dhaka has spare brick only
    // (puzzle 6 is below Dhaka's own point 12), Chattogram has puzzle only.
    expect($quote->json('short'))->toBe(2)
        ->and($quote->json('suggested_source_id'))->toBeNull()
        ->and(collect($quote->json('sources'))->pluck('covers_all')->unique()->all())->toBe([false]);
});

it('validates the selection', function (array $body, string $field): void {
    $this->postJson(RPL_API.'/replenishment/quote', $body)
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', $field);
})->with([
    'nothing selected' => [['variant_ids' => []], 'variant_ids'],
    'duplicate' => [fn () => ['variant_ids' => [$this->doll->id, $this->doll->id]], 'variant_ids.0'],
    'unknown variant' => [['variant_ids' => [999999]], 'variant_ids.0'],
    'inactive location' => [fn () => ['location_id' => 999999, 'variant_ids' => [$this->doll->id]], 'location_id'],
]);

it('sends a quoted source as one bulk transfer through the existing endpoint', function (): void {
    $quote = $this->postJson(RPL_API.'/replenishment/quote', ['variant_ids' => [$this->puzzle->id, $this->doll->id]])->json();
    $source = collect($quote['sources'])->firstWhere('location_id', $quote['suggested_source_id']);
    $lines = collect($source['lines'])->filter(fn (array $l) => $l['quantity'] > 0)
        ->map(fn (array $l) => ['variant_id' => $l['variant_id'], 'quantity' => $l['quantity']])->values()->all();

    $this->postJson(RPL_API.'/transfers', [
        'from_location_id' => $source['location_id'],
        'to_location_id' => $quote['location_id'],
        'lines' => $lines,
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    expect(Kit::onHand($this->puzzle->id))->toBe(22)
        ->and(Kit::onHand($this->doll->id))->toBe(7)
        ->and(Kit::onHand($this->puzzle->id, $this->ctg))->toBe(14);

    // Both are healthy now: the list stops suggesting anything.
    $rows = collect($this->getJson(RPL_API.'/stock')->json('data'))->keyBy('variant_id');
    expect($rows[$this->puzzle->id]['transfer_from'])->toBeNull()
        ->and($rows[$this->doll->id]['need'])->toBe(0);

    Kit::assertInvariants();
});

it('raises one draft purchase order for the selection through the existing endpoint', function (): void {
    $supplier = Supplier::factory()->create();
    $quote = $this->postJson(RPL_API.'/replenishment/quote', ['variant_ids' => [$this->puzzle->id, $this->doll->id]])->json();

    $this->postJson('/api/v1/admin/purchases', [
        'supplier_id' => $supplier->id,
        'order_date' => '2026-11-28',
        'lines' => array_map(fn (array $l) => ['variant_id' => $l['variant_id'], 'quantity' => $l['order_quantity'], 'unit_cost' => '100'], $quote['lines']),
    ])->assertCreated()->assertJsonPath('status', 'draft');

    expect(Purchase::query()->count())->toBe(1)
        ->and(Purchase::query()->first()->items()->pluck('quantity_ordered', 'variant_id')->all())
        ->toEqual([$this->puzzle->id => 16, $this->doll->id => 5]);

    Kit::assertInvariants();
});

it('exports the stock list with the list\'s filters, cost only with catalog.view_cost', function (): void {
    $response = $this->get(RPL_API.'/stock/export?filter[state]=low');
    $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $rows = rplCsv($response->baseResponse->getFile()->getContent());

    expect($rows[0])->toBe(['sku', 'product_name', 'product_name_bn', 'variant_name', 'location_code', 'on_hand', 'reserved', 'available', 'reorder_point', 'reorder_quantity', 'state', 'incoming', 'need', 'order_quantity', 'transfer_from', 'transfer_quantity', 'unit_cost', 'value', 'available_ctg', 'available_syl'])
        ->and($rows)->toHaveCount(3)
        ->and(array_column(array_slice($rows, 1), 1))->toBe(['Wooden Alphabet Puzzle', 'Fashion Doll Deluxe Set'])
        ->and($rows[2][2])->toBe('ফ্যাশন পুতুল')
        ->and(array_slice($rows[2], 4, 12))->toBe(['main', '2', '0', '2', '6', '0', 'low', '0', '5', '5', 'ctg', '5'])
        ->and(array_slice($rows[2], 16))->toBe(['1480.0000', '2960.00', '10', '4']);

    // A role without catalog.view_cost gets no cost columns.
    Kit::actAs(Kit::user(Role::Viewer, actAs: false));
    $plain = rplCsv($this->get(RPL_API.'/stock/export')->assertOk()->baseResponse->getFile()->getContent());
    expect($plain[0])->not->toContain('unit_cost')->not->toContain('value');
});

it('exports XLSX, and 400s on an unknown format or an unlisted filter', function (): void {
    $this->get(RPL_API.'/stock/export?format=xlsx')->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $this->getJson(RPL_API.'/stock/export?format=pdf')->assertStatus(400)->assertJsonPath('type', 'https://smartjunior.com.bd/problems/bad-request');
    $this->getJson(RPL_API.'/stock/export?filter[brand_id]=1')->assertStatus(400);
    $this->getJson(RPL_API.'/stock/export?sort=sku')->assertStatus(400);
});
