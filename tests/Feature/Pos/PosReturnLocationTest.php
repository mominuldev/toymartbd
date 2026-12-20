<?php

declare(strict_types=1);

use App\Domain\Inventory\Actions\ReconcileStockLevels;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderReturn;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Finance\FinanceKit;
use Tests\Feature\Orders\Support;
use Tests\Feature\Pos\PosKit;

/*
 * Audit C-2: a customer return of a branch POS sale comes back into the branch the sale
 * took the goods from — not the default warehouse. Before the fix the warehouse gained
 * the units and the branch stayed short, while Σ movements = on_hand still held per
 * location, so reconciliation never noticed.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $this->branch = PosKit::branch();
    $this->cashier = PosKit::cashier();
    $this->session = PosKit::open($this->branch, $this->cashier);
    $this->brick = PosKit::variant($this->branch, 10, '1850.00', '1100.00', atDefault: 50);
});

it('restocks a returned POS sale at the branch it was sold from, damaged units written off there', function (): void {
    $orderId = PosKit::charge($this->session, [$this->brick->id => 3], [['method' => 'cash', 'amount' => '5550']], '5550.00')
        ->assertCreated()->json('order_id');
    $line = Order::query()->with('items')->findOrFail($orderId)->items->sole();
    expect(PosKit::level($this->brick->id, $this->branch->id)->on_hand)->toBe(7);

    $this->postJson("/api/v1/admin/orders/{$orderId}/returns", [
        'items' => [['order_item_id' => $line->id, 'quantity' => 2]], 'reason' => 'defective',
    ])->assertCreated();
    $return = OrderReturn::query()->latest('id')->firstOrFail();
    $this->postJson("/api/v1/admin/returns/{$return->id}/inspect", [
        'items' => [['order_item_id' => $line->id, 'resellable' => 1, 'damaged' => 1]],
    ])->assertOk();

    // Branch: 7 + 2 in − 1 damaged = 8. The warehouse is untouched.
    expect(PosKit::level($this->brick->id, $this->branch->id)->on_hand)->toBe(8)
        ->and(PosKit::level($this->brick->id, StockLocation::defaultId())->on_hand)->toBe(50);

    $back = StockMovement::query()->where('reference_type', OrderReturn::REFERENCE_TYPE)->where('reference_id', $return->id)->get();
    expect($back->pluck('type')->map->value->sort()->values()->all())->toBe([StockMovementType::CustomerReturnIn->value, StockMovementType::DamageOut->value])
        ->and($back->pluck('location_id')->unique()->all())->toBe([$this->branch->id]);

    Support::assertStockInvariants();
    FinanceKit::assertFinanceInvariant();
    expect(app(ReconcileStockLevels::class)->handle())->toMatchArray(['drift_count' => 0]);
});
