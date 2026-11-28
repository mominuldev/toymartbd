<?php

declare(strict_types=1);

use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerNote;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Ordering\Enums\OrderEventType;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderEvent;
use App\Domain\Ordering\Models\OrderReturn;
use App\Domain\Payment\Models\Refund;
use App\Models\Enums\Permission as P;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Tests\Support\RoleMatrix;

/*
 * Customer details (Figma B · 55 703:59796): the activity timeline (orders, returns, refunds,
 * notes and Inbox conversations on one cursor-paginated line), the couriers' record of the
 * customer's phone, and the Inbox list filtered by customer. Read-only; 403 matrix (rule 21);
 * no phone in either payload (rule 20); the courier record says "not connected", never 0
 * (rules 24, 33b).
 */

function cdActingAs(Role $role): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole($role)->create()->refresh();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** @return array{customer: Customer, delivered: Order, returned: Order} */
function cdHistory(): array
{
    $staff = User::factory()->create(['name' => 'Mominul Islam']);
    $customer = Customer::factory()->create(['name' => 'Farhana Yasmin', 'phone' => '+8801711258482']);
    $delivered = Order::factory()->for($customer)->create([
        'number' => 'TMB-26-00133', 'created_at' => now()->subDays(5), 'delivered_at' => now()->subDays(2), 'grand_total' => '6070.00', 'payment_method' => 'cod',
    ]);
    $returned = Order::factory()->for($customer)->create(['number' => 'TMB-26-00118', 'created_at' => now()->subDays(13), 'delivered_at' => null]);
    $refund = Refund::query()->create([
        'order_id' => $returned->id, 'amount' => '2350.00', 'shipping_amount' => '0.00', 'reason' => 'wrong_item', 'type' => 'full', 'method' => 'bkash', 'status' => 'completed',
    ]);
    OrderReturn::query()->create([
        'number' => 'RMA-26-00043', 'order_id' => $returned->id, 'status' => 'inspected', 'reason' => 'wrong_item', 'refund_id' => $refund->id, 'created_at' => now()->subDays(8),
    ]);
    Model::unguarded(fn () => OrderEvent::query()->create([
        'order_id' => $returned->id, 'type' => OrderEventType::RefundPaid, 'meta' => ['refund_id' => $refund->id, 'amount' => '2350.00', 'method' => 'bkash'],
        'user_id' => $staff->id, 'is_customer_visible' => false, 'created_at' => now()->subDays(6),
    ]));
    Model::unguarded(fn () => CustomerNote::query()->create(['customer_id' => $customer->id, 'user_id' => $staff->id, 'body' => 'জন্মদিনের উপহার কেনেন — Buys birthday gifts in March', 'is_pinned' => true, 'created_at' => now()->subDays(80)]));
    Conversation::query()->create([
        'channel' => 'whatsapp', 'external_thread_id' => 'wa-1', 'customer_id' => $customer->id, 'contact_name' => 'Farhana', 'contact_phone' => '+8801711258482',
        'status' => 'resolved', 'last_message_at' => now()->subHour(), 'last_message_preview' => 'Thanks, the puzzle arrived safely.', 'last_message_direction' => 'in',
    ]);

    return ['customer' => $customer, 'delivered' => $delivered, 'returned' => $returned];
}

it('guards the activity feed with customers.view for every role', function (): void {
    $customer = Customer::factory()->create();

    RoleMatrix::assert($this, P::CustomersView, fn () => $this->getJson("/api/v1/admin/customers/{$customer->id}/activity"));
});

it('guards the courier record with customers.view and risk.view for every role', function (): void {
    Http::preventStrayRequests();
    (new DeliverySeeder)->run();
    $customer = Customer::factory()->create(['phone' => '+8801711258482']);

    foreach (Role::cases() as $role) {
        $allowed = RoleMatrix::allows($role, P::CustomersView) && RoleMatrix::allows($role, P::RiskView);
        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->getJson("/api/v1/admin/customers/{$customer->id}/courier-record"));
    }
});

it('merges orders, returns, refunds, notes and conversations newest first, as summaries', function (): void {
    cdActingAs(Role::SuperAdmin);
    ['customer' => $customer, 'delivered' => $delivered] = cdHistory();

    $response = $this->getJson("/api/v1/admin/customers/{$customer->id}/activity")->assertOk();
    $events = $response->json('data');

    expect(array_column($events, 'type'))->toBe(['conversation', 'order_delivered', 'order_placed', 'refund', 'return', 'order_placed', 'note'])
        ->and($response->json('meta.next_cursor'))->toBeNull();

    expect($events[0])->toMatchArray(['group' => 'messages', 'channel' => 'whatsapp', 'status' => 'resolved', 'body' => 'Thanks, the puzzle arrived safely.', 'direction' => 'in'])
        ->and($events[1])->toMatchArray(['order' => ['id' => $delivered->id, 'number' => 'TMB-26-00133'], 'amount' => '6070.00', 'payment_method' => 'cod'])
        ->and($events[3])->toMatchArray(['group' => 'returns', 'amount' => '2350.00', 'payment_method' => 'bkash', 'reference' => 'RMA-26-00043', 'actor' => 'Mominul Islam'])
        ->and($events[4])->toMatchArray(['status' => 'inspected', 'reason' => 'wrong_item', 'reference' => 'RMA-26-00043'])
        ->and($events[6])->toMatchArray(['group' => 'notes', 'pinned' => true, 'actor' => 'Mominul Islam'])
        ->and($events[6]['body'])->toContain('জন্মদিনের');

    // Summaries only, and never a phone number (rule 20).
    expect($response->getContent())->not->toContain('1711258482');
});

it('leaves Inbox conversations out for a viewer without inbox.view', function (): void {
    ['customer' => $customer] = cdHistory();
    $role = collect(Role::cases())->first(fn (Role $r): bool => RoleMatrix::allows($r, P::CustomersView) && ! RoleMatrix::allows($r, P::InboxView));
    if ($role === null) {
        $this->markTestSkipped('Every role with customers.view also holds inbox.view.');
    }
    cdActingAs($role);

    $types = array_column($this->getJson("/api/v1/admin/customers/{$customer->id}/activity")->assertOk()->json('data'), 'type');

    expect($types)->not->toContain('conversation')->and($types)->toContain('note');
});

it('filters by an allowlisted type and answers 400 to anything else', function (): void {
    cdActingAs(Role::Manager);
    ['customer' => $customer] = cdHistory();
    $types = fn (string $q): array => array_column($this->getJson("/api/v1/admin/customers/{$customer->id}/activity?{$q}")->assertOk()->json('data'), 'type');

    expect($types('filter[type]=orders'))->toBe(['order_delivered', 'order_placed', 'order_placed'])
        ->and($types('filter[type]=returns'))->toBe(['refund', 'return'])
        ->and($types('filter[type]=notes'))->toBe(['note']);

    foreach (['filter[type]=loyalty', 'filter[order_id]=1', 'per_page=100', 'cursor=not-a-cursor', 'cursor='.base64_encode('["2026-01-01 00:00:00",99,1]')] as $query) {
        $this->getJson("/api/v1/admin/customers/{$customer->id}/activity?{$query}")->assertStatus(400);
    }
});

it('pages with a cursor across sources without repeating or skipping a line', function (): void {
    cdActingAs(Role::SuperAdmin);
    $customer = Customer::factory()->create();
    $at = now()->subDay()->startOfMinute();
    // Same-second ties across sources and within one: the cursor must still be exact.
    foreach (range(1, 15) as $i) {
        Model::unguarded(fn () => CustomerNote::query()->create(['customer_id' => $customer->id, 'body' => "Note {$i}", 'is_pinned' => false, 'created_at' => $at->copy()->subMinutes(intdiv($i, 2))]));
    }
    foreach (range(1, 12) as $i) {
        Order::factory()->for($customer)->create(['created_at' => $at->copy()->subMinutes(intdiv($i, 3)), 'delivered_at' => null]);
    }

    $first = $this->getJson("/api/v1/admin/customers/{$customer->id}/activity")->assertOk();
    $cursor = $first->json('meta.next_cursor');
    $second = $this->getJson("/api/v1/admin/customers/{$customer->id}/activity?cursor=".urlencode((string) $cursor))->assertOk();

    $keys = array_merge(array_column($first->json('data'), 'key'), array_column($second->json('data'), 'key'));
    $times = array_merge(array_column($first->json('data'), 'occurred_at'), array_column($second->json('data'), 'occurred_at'));
    $sorted = $times;
    rsort($sorted);

    expect($first->json('data'))->toHaveCount(20)
        ->and($cursor)->toBeString()
        ->and($second->json('data'))->toHaveCount(7)
        ->and($second->json('meta.next_cursor'))->toBeNull()
        ->and($keys)->toHaveCount(27)
        ->and(array_unique($keys))->toHaveCount(27)
        ->and($times)->toBe($sorted);
});

it('reports the couriers’ record of the customer’s phone without the phone, and never a zero', function (): void {
    Http::preventStrayRequests();
    (new DeliverySeeder)->run();
    cdActingAs(Role::SuperAdmin);
    $customer = Customer::factory()->create(['phone' => '+8801711258482']);

    $response = $this->getJson("/api/v1/admin/customers/{$customer->id}/courier-record")->assertOk();
    $steadfast = collect($response->json('providers'))->firstWhere('provider', 'steadfast');

    expect($steadfast['connected'])->toBeFalse()
        ->and($steadfast['reason'])->toBe('no_merchant_account')
        ->and($steadfast['total_parcels'])->toBeNull()
        ->and($response->json('checked_at'))->toBeString()
        ->and($response->getContent())->not->toContain('1711258482');
    Http::assertNothingSent();
});

it('lists one customer’s Inbox conversations through an allowlisted filter[customer_id]', function (): void {
    cdActingAs(Role::SuperAdmin);
    $farhana = Customer::factory()->create();
    $other = Customer::factory()->create();
    foreach ([[$farhana, 'wa-a'], [$farhana, 'fb-b'], [$other, 'wa-c']] as [$customer, $thread]) {
        Conversation::query()->create(['channel' => str_starts_with($thread, 'wa') ? 'whatsapp' : 'messenger', 'external_thread_id' => $thread, 'customer_id' => $customer->id, 'last_message_at' => now()]);
    }

    $response = $this->getJson("/api/v1/admin/inbox/conversations?filter[customer_id]={$farhana->id}")->assertOk();

    expect(array_unique(array_column($response->json('data'), 'customer_id')))->toBe([$farhana->id])
        ->and($response->json('data'))->toHaveCount(2)
        ->and($response->json('meta.counts.all'))->toBe(2);
    $this->getJson('/api/v1/admin/inbox/conversations?filter[customer_id]=abc')->assertStatus(400);
});
