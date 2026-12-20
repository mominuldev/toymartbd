<?php

declare(strict_types=1);

use App\Domain\Notification\Actions\ResolveShortLink;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Support\TrackingCode;
use App\Http\Controllers\Api\V1\Admin\OrderInvoicePdf;
use Illuminate\Support\Facades\DB;

/* Audit S-2 (owner decision 2026-12-21): every order carries a short tracking code. */

it('generates six characters from the unambiguous alphabet', function (): void {
    foreach (range(1, 200) as $_) {
        expect(TrackingCode::generate())->toMatch('/^[2-9A-HJ-NP-Z]{6}$/');
    }
});

it('normalises what a customer types and refuses ambiguous characters', function (): void {
    expect(TrackingCode::normalise(' k7m-3qx '))->toBe('K7M3QX')
        ->and(TrackingCode::normalise('K7M 3QX'))->toBe('K7M3QX')
        ->and(TrackingCode::normalise('K7M3Q0'))->toBeNull()
        ->and(TrackingCode::normalise('K7M3QI'))->toBeNull()
        ->and(TrackingCode::normalise('K7M3Q'))->toBeNull();
});

it('gives an order its code when it is created and never changes it', function (): void {
    $order = Order::factory()->create();
    $code = $order->tracking_code;

    expect($code)->toMatch('/^[2-9A-HJ-NP-Z]{6}$/');
    $order->update(['notes' => 'touched']);
    expect($order->fresh()?->tracking_code)->toBe($code);
});

it('backfills existing orders without a code, and leaves coded ones alone', function (): void {
    $old = Order::factory()->create();
    $kept = Order::factory()->create();
    DB::table('orders')->where('id', $old->id)->update(['tracking_code' => null]);

    (require database_path('migrations/2026_12_30_800100_fill_order_tracking_codes.php'))->up();

    expect(DB::table('orders')->where('id', $old->id)->value('tracking_code'))->toMatch('/^[2-9A-HJ-NP-Z]{6}$/')
        ->and(DB::table('orders')->where('id', $kept->id)->value('tracking_code'))->toBe($kept->tracking_code);
});

it('carries the code in the tracking links the customer receives', function (): void {
    expect(ResolveShortLink::trackUrl('TMB-26-00482', 'en', 'K7M3QX'))->toContain('number=TMB-26-00482&code=K7M3QX')
        ->and(ResolveShortLink::trackUrl('TMB-26-00482', 'en'))->not->toContain('code=')
        ->and(OrderInvoicePdf::trackUrl('TMB-26-00482', true, 'K7M3QX'))->toContain('&code=K7M3QX');
});
