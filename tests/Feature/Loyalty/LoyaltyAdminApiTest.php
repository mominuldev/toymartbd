<?php

declare(strict_types=1);

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Services\LoyaltyInvariant;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\Role;
use Illuminate\Support\Str;
use Tests\Feature\Loyalty\LoyaltyKit;
use Tests\Feature\Orders\Support;

/*
 * Loyalty admin API (Figma B · 49–51): overview figures, members, ledgers, settings and the
 * audited adjustment. Every figure is the server's (rule 1).
 */

/** @return array<string, mixed> */
function loyaltyBody(array $overrides = []): array
{
    $body = LoyaltyProgram::placeholder()->toArray();
    unset($body['earn_online']);

    return array_replace($body, $overrides);
}

function adjustPoints(int $customerId, array $body): Illuminate\Testing\TestResponse
{
    return test()->postJson("/api/v1/admin/customers/{$customerId}/loyalty/adjustments", $body, ['Idempotency-Key' => (string) Str::uuid()]);
}

it('shows the placeholder program until saved, then saves it with an audit row', function (): void {
    $owner = Support::actingAs(Role::SuperAdmin);

    $this->getJson('/api/v1/admin/loyalty/settings')->assertOk()
        ->assertJsonPath('saved', false)
        ->assertJsonPath('enabled', false)
        ->assertJsonPath('points_per_100', 1)
        ->assertJsonPath('tiers.2.code', 'gold')
        ->assertJsonPath('example.basis', '1950.00')
        ->assertJsonPath('example.points', 19)
        ->assertJsonPath('redeem_available', false);

    $this->putJson('/api/v1/admin/loyalty/settings', loyaltyBody(['enabled' => true, 'rounding' => 'nearest']))->assertOk()
        ->assertJsonPath('saved', true)
        ->assertJsonPath('enabled', true)
        ->assertJsonPath('example.points', 20)
        ->assertJsonPath('updated_by.id', $owner->id);

    $audit = AuditSensitive::query()->where('action', AuditAction::LoyaltySettingsChanged)->sole();
    expect($audit->before)->toBe(['enabled' => false, 'rounding' => 'down'])
        ->and($audit->after)->toBe(['enabled' => true, 'rounding' => 'nearest']);
});

it('validates the tiers: from ৳0, ascending, multiplier 1–10, distinct codes', function (): void {
    Support::actingAs(Role::Manager);
    $tiers = LoyaltyProgram::placeholder()->toArray()['tiers'];

    $bad = $tiers;
    $bad[0]['threshold'] = '100';
    $bad[2]['threshold'] = '5000';
    $bad[1]['multiplier'] = '0.5';
    $this->putJson('/api/v1/admin/loyalty/settings', loyaltyBody(['tiers' => $bad]))
        ->assertUnprocessable()
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/validation-error');

    $dup = $tiers;
    $dup[1]['code'] = 'member';
    $this->putJson('/api/v1/admin/loyalty/settings', loyaltyBody(['tiers' => $dup, 'rounding' => 'up']))->assertUnprocessable();
});

it('computes the overview figures on the server', function (): void {
    $c = Customer::factory()->create();
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('1000.00', $c)); // delivered while the program was off: not a member
    LoyaltyKit::programOn();
    $a = Customer::factory()->create();
    $b = Customer::factory()->create();
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('5000.00', $a)); // 50 + 200 bonus
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('4000.00', $a)); // 40 (still Member before it)
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('1000.00', $b)); // 10 + 200 bonus
    Support::actingAs(Role::Viewer);

    $this->getJson('/api/v1/admin/loyalty/overview')->assertOk()
        ->assertJsonPath('enabled', true)
        ->assertJsonPath('members', 2)
        ->assertJsonPath('customers_with_delivered', 3)
        ->assertJsonPath('members_share_percent', 67)
        ->assertJsonPath('points_outstanding', 500)
        ->assertJsonPath('repeat_rate.overall_percent', 33)
        ->assertJsonPath('repeat_rate.members_percent', 50)
        ->assertJsonPath('repeat_rate.others_percent', 0)
        ->assertJsonPath('tiers.0.members', 1)
        ->assertJsonPath('tiers.1.members', 1)
        ->assertJsonPath('tiers.1.share_percent', 50)
        ->assertJsonPath('flow.issued', 500)
        ->assertJsonPath('flow.net', 500)
        ->assertJsonPath('top_members.0.customer_id', $a->id)
        ->assertJsonPath('top_members.0.tier', 'silver')
        ->assertJsonPath('top_members.0.spend_12m', '9000.00')
        ->assertJsonPath('recent.0.type', 'bonus');
});

it('lists members with allowlisted filters and sorts, phones masked', function (): void {
    LoyaltyKit::programOn();
    $gold = Customer::factory()->create(['name' => 'Farhana Yasmin']);
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('25000.00', $gold));
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('1000.00'));
    Support::actingAs(Role::OrderOperator);

    $this->getJson('/api/v1/admin/loyalty/members?filter[tier]=gold')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Farhana Yasmin')
        ->assertJsonPath('data.0.phone_masked', $gold->maskedPhone());
    $this->getJson('/api/v1/admin/loyalty/members?filter[search]=farhana&sort=points')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/loyalty/members?sort=-points')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/admin/loyalty/members?filter[colour]=red')->assertStatus(400);
    $this->getJson('/api/v1/admin/loyalty/members?sort=name')->assertStatus(400);
    $this->getJson('/api/v1/admin/loyalty/ledger?filter[type]=nope')->assertStatus(400);
    $this->getJson('/api/v1/admin/loyalty/ledger?filter[type]=bonus')->assertOk()->assertJsonCount(2, 'data');
});

it('shows a customer\'s balances, tier progress and ledger with the running balance', function (): void {
    LoyaltyKit::programOn(['first_order_bonus_enabled' => false]);
    $customer = Customer::factory()->create();
    $order = LoyaltyKit::deliveredOrder('6000.00', $customer);
    LoyaltyKit::deliver($order);
    Support::actingAs(Role::Viewer);

    $this->getJson("/api/v1/admin/customers/{$customer->id}/loyalty")->assertOk()
        ->assertJsonPath('member', true)
        ->assertJsonPath('points_balance', 60)
        ->assertJsonPath('spend_12m', '6000.00')
        ->assertJsonPath('tier.code', 'member')
        ->assertJsonPath('next_tier.code', 'silver')
        ->assertJsonPath('to_next_tier', '2000.00')
        ->assertJsonPath('progress_percent', 75)
        ->assertJsonPath('can_exceed_limit', false);

    $this->getJson("/api/v1/admin/customers/{$customer->id}/loyalty/ledger")->assertOk()
        ->assertJsonPath('data.0.type', 'earned')
        ->assertJsonPath('data.0.balance_after', 60)
        ->assertJsonPath('data.0.order.number', $order->number)
        ->assertJsonPath('meta.total', 1);

    $other = Customer::factory()->create();
    $this->getJson("/api/v1/admin/customers/{$other->id}/loyalty")->assertOk()->assertJsonPath('member', false)->assertJsonPath('points_balance', 0);
});

it('adjusts with loyalty.adjust: a new audited row, never an edit', function (): void {
    $user = Support::actingAs(Role::OrderOperator);
    $customer = Customer::factory()->create();

    adjustPoints($customer->id, ['direction' => 'add', 'points' => 200, 'reason' => 'goodwill_late_delivery', 'note' => 'Rider 2 days late'])
        ->assertCreated()
        ->assertJsonPath('points_balance', 200);
    adjustPoints($customer->id, ['direction' => 'deduct', 'points' => 50, 'reason' => 'correction'])
        ->assertCreated()
        ->assertJsonPath('points_balance', 150);

    $rows = LoyaltyTransaction::query()->orderBy('id')->get();
    expect($rows->pluck('points')->all())->toBe([200, -50])
        ->and($rows[0]->reason?->value)->toBe('goodwill_late_delivery')
        ->and($rows[0]->note)->toBe('Rider 2 days late')
        ->and($rows[0]->created_by)->toBe($user->id)
        ->and($rows[1]->balance_after)->toBe(150);

    $audits = AuditSensitive::query()->where('action', AuditAction::LoyaltyPointsAdjusted)->orderBy('id')->get();
    expect($audits)->toHaveCount(2)
        ->and($audits[0]->model_id)->toBe($customer->id)
        ->and($audits[0]->before)->toBe(['points_balance' => 0])
        ->and($audits[1]->after['direction'])->toBe('deduct');
    expect(LoyaltyInvariant::violations())->toBe([]);

    $this->getJson('/api/v1/admin/audit?filter[area]=loyalty')->assertForbidden(); // order operators can't read the log
});

it('refuses an adjustment above the staff limit unless the owner makes it, and below zero for anyone', function (): void {
    $customer = Customer::factory()->create();
    Support::actingAs(Role::Manager);
    adjustPoints($customer->id, ['direction' => 'add', 'points' => 1001, 'reason' => 'missing_points'])->assertUnprocessable();
    adjustPoints($customer->id, ['direction' => 'deduct', 'points' => 1, 'reason' => 'correction'])->assertUnprocessable();
    adjustPoints($customer->id, ['direction' => 'add', 'points' => 10, 'reason' => 'not_a_reason'])->assertUnprocessable();
    expect(LoyaltyTransaction::query()->count())->toBe(0);

    auth()->forgetGuards();
    Support::actingAs(Role::SuperAdmin);
    adjustPoints($customer->id, ['direction' => 'add', 'points' => 5000, 'reason' => 'missing_points'])->assertCreated()->assertJsonPath('points_balance', 5000);
    $this->getJson('/api/v1/admin/audit?filter[area]=loyalty')->assertOk()->assertJsonPath('data.0.kind', 'loyalty_points_added')->assertJsonPath('data.0.subject.label', $customer->name);
});

it('needs an Idempotency-Key to adjust, and replays a double submit', function (): void {
    Support::actingAs(Role::Manager);
    $customer = Customer::factory()->create();
    $this->postJson("/api/v1/admin/customers/{$customer->id}/loyalty/adjustments", ['direction' => 'add', 'points' => 5, 'reason' => 'other'])->assertStatus(400);

    $headers = ['Idempotency-Key' => (string) Str::uuid()];
    $body = ['direction' => 'add', 'points' => 5, 'reason' => 'other'];
    $this->postJson("/api/v1/admin/customers/{$customer->id}/loyalty/adjustments", $body, $headers)->assertCreated();
    $this->postJson("/api/v1/admin/customers/{$customer->id}/loyalty/adjustments", $body, $headers)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
    expect(LoyaltyTransaction::query()->count())->toBe(1);
});
