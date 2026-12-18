<?php

declare(strict_types=1);

use App\Domain\Customer\Models\Customer;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Notification\Actions\CreateCustomTemplate;
use App\Domain\Notification\Actions\MarkRetargetingRecovered;
use App\Domain\Notification\Actions\RunRetargetingCampaigns;
use App\Domain\Notification\Actions\SetNotificationPreference;
use App\Domain\Notification\Actions\SetWhatsAppApprovalStatus;
use App\Domain\Notification\Contracts\SmsGateway;
use App\Domain\Notification\Data\CustomTemplateData;
use App\Domain\Notification\DTOs\SmsResult;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Enums\RetargetingStatus;
use App\Domain\Notification\Enums\TemplateKind;
use App\Domain\Notification\Enums\WhatsAppApprovalStatus;
use App\Domain\Notification\Jobs\SendNotification;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Models\RetargetingSend;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Support\RoleMatrix;

/*
 * Retargeting campaigns (Figma B · 52 / B · 53, docs/api/retargeting.md): marketing messages,
 * only with consent, never in quiet hours, at most one per customer per frequency cap across
 * every campaign and automation, never twice for the same reason, and credited with the orders
 * they bring back (revenue on delivery only). Nothing sends until someone with
 * marketing.send_campaigns schedules the campaign.
 */

final class RetargetingRecordingSms implements SmsGateway
{
    /** @var list<array{to: string, body: string, template: string}> */
    public array $sent = [];

    public function send(string $e164Phone, string $body, string $template): SmsResult
    {
        $this->sent[] = ['to' => $e164Phone, 'body' => $body, 'template' => $template];

        return SmsResult::accepted('rt-'.count($this->sent), 1, Money::of('0.26'));
    }
}

function rtSms(): RetargetingRecordingSms
{
    $fake = new RetargetingRecordingSms;
    app()->bind(App\Domain\Notification\Drivers\NullSmsGateway::class, fn () => $fake);
    config(['notifications.sms.driver' => 'null', 'notifications.whatsapp.enabled' => false]);

    return $fake;
}

/** A staff-made marketing template on SMS (and optionally WhatsApp), the way Message templates creates one. */
function rtTemplate(array $channels = [NotificationChannel::Sms]): string
{
    $rows = app(CreateCustomTemplate::class)->handle(new CustomTemplateData(
        nameEn: 'Win back',
        nameBn: 'ফিরে আসুন',
        kind: TemplateKind::Marketing,
        channels: $channels,
        variables: ['name', 'coupon_code', 'campaign_url'],
        bodyEn: 'Smart Junior: {name}, new toys for you! Code {coupon_code}. {campaign_url} Reply STOP to opt out.',
        bodyBn: 'Smart Junior: {name}, নতুন খেলনা এসেছে! কোড {coupon_code}। {campaign_url} বন্ধ করতে STOP লিখুন।',
    ), null);

    return $rows[0]->key;
}

/** A lapsed customer (last order 200 days ago), opted in to SMS marketing unless told otherwise. */
function rtLapsed(?bool $sms = true, array $attributes = []): Customer
{
    $customer = Customer::factory()->create([
        'name' => 'Rumana Akter',
        'preferred_language' => 'en',
        'orders_count' => 2,
        'last_order_at' => now()->subDays(200),
        ...$attributes,
    ]);
    if ($sms !== null) {
        app(SetNotificationPreference::class)->handle($customer->id, NotificationChannel::Sms, NotificationCategory::Marketing, $sms, 'storefront');
    }

    return $customer;
}

/** @return array<string, mixed> */
function rtPayload(string $templateKey, array $overrides = []): array
{
    return [
        'name' => 'Win back · 180 days',
        'audience' => 'lapsed',
        'filters' => ['last_order' => 'any', 'district_id' => null, 'min_lifetime_value' => null],
        'channel' => 'sms',
        'template_key' => $templateKey,
        'coupon_id' => null,
        'utm_campaign' => 'winback-180',
        'timing' => 'trigger',
        'delay' => 180,
        'send_on' => null,
        'window_from' => '10:00',
        'window_to' => '20:00',
        'frequency_cap_days' => 7,
        'stop_on_order' => true,
        'stop_on_reply' => true,
        ...$overrides,
    ];
}

function rtStaff(Role $role = Role::Manager): User
{
    if (! Spatie\Permission\Models\Role::query()->exists()) {
        (new RolesAndPermissionsSeeder)->run();
    }
    $user = User::factory()->withRole($role)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** A campaign made and scheduled through the API, as a manager would. */
function rtLive(string $templateKey, array $overrides = []): RetargetingCampaign
{
    $id = test()->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($templateKey, $overrides))->assertCreated()->json('id');
    test()->postJson("/api/v1/admin/retargeting/campaigns/{$id}/schedule")->assertOk();

    return RetargetingCampaign::query()->findOrFail($id);
}

function rtRun(): array
{
    return app(RunRetargetingCampaigns::class)->handle(now());
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => 'https://smartjunior.com.bd', 'services.storefront.revalidate_secret' => '', 'notifications.store_url' => 'smartjunior.com.bd']);
    // 11:00 Dhaka on a Monday — inside the default 10:00–20:00 window, outside quiet hours.
    $this->travelTo(Carbon::parse('2026-12-07 05:00:00', 'UTC'));
});

it('saves a new campaign as a draft that sends nothing until someone schedules it', function (): void {
    $sms = rtSms();
    $key = rtTemplate();
    rtLapsed();
    rtStaff();

    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key))
        ->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('stats.clicked', null)
        ->assertJsonPath('link', 'https://smartjunior.com.bd/?utm_source=sms&utm_medium=retargeting&utm_campaign=winback-180');

    expect(rtRun()['queued'])->toBe(0)->and($sms->sent)->toBe([])->and(NotificationLog::query()->count())->toBe(0);
});

it('counts reach on the server, consent-filtered, and messages only opted-in customers', function (): void {
    $sms = rtSms();
    $key = rtTemplate();
    $optedIn = rtLapsed(true);
    rtLapsed(null);                     // never asked: marketing is off by default
    rtLapsed(false);                    // explicit opt-out
    $whatsAppOnly = rtLapsed(null);     // opted in on WhatsApp, not on SMS
    app(SetNotificationPreference::class)->handle($whatsAppOnly->id, NotificationChannel::WhatsApp, NotificationCategory::Marketing, true, 'storefront');
    Customer::factory()->create(['orders_count' => 1, 'last_order_at' => now()->subDays(10)]); // active, not lapsed
    rtStaff();

    $reach = $this->postJson('/api/v1/admin/retargeting/reach', rtPayload($key))->assertOk()->json();
    expect($reach)->toMatchArray(['in_audience' => 4, 'reachable' => 1, 'no_consent' => 2, 'opted_out' => 1, 'recently_messaged' => 0, 'blocker' => null, 'rate_confirmed' => true])
        ->and($reach['estimated_cost'])->toBe('0.52') // the template's 2 segments with sample values (coupon, longer name and domain)
        ->and($reach['preview']['en'])->toContain('Rumana, new toys for you!');

    rtLive($key);
    expect(rtRun()['queued'])->toBe(1)
        ->and($sms->sent)->toHaveCount(1)
        ->and($sms->sent[0]['to'])->toBe($optedIn->phone)
        ->and($sms->sent[0]['body'])->toContain('https://smartjunior.com.bd/en?utm_source=sms&utm_medium=retargeting&utm_campaign=winback-180')
        ->and(App\Domain\Notification\Support\SmsSegments::count($sms->sent[0]['body']))->toBe(1); // no coupon here: the estimate is on the high side

    $log = NotificationLog::query()->sole();
    expect($log->category)->toBe(NotificationCategory::Marketing)
        ->and($log->status)->toBe(NotificationStatus::Sent)
        ->and($log->recipient)->not->toBe($optedIn->phone)   // masked (rule 20)
        ->and(json_encode($log->payload))->not->toContain(substr($optedIn->phone, -8));
});

it('never sends in the Dhaka quiet hours or outside the campaign window', function (): void {
    $sms = rtSms();
    $key = rtTemplate();
    rtLapsed();
    rtStaff();
    rtLive($key, ['window_from' => '10:00', 'window_to' => '20:00']);

    $this->travelTo(Carbon::parse('2026-12-07 16:00:00', 'UTC')); // 22:00 Dhaka: quiet hours
    expect(rtRun()['queued'])->toBe(0);
    $this->travelTo(Carbon::parse('2026-12-07 14:30:00', 'UTC')); // 20:30 Dhaka: after the window, before quiet hours
    expect(rtRun()['queued'])->toBe(0);
    $this->travelTo(Carbon::parse('2026-12-08 02:30:00', 'UTC')); // 08:30 Dhaka: still quiet
    expect(rtRun()['queued'])->toBe(0)->and($sms->sent)->toBe([]);

    $this->travelTo(Carbon::parse('2026-12-08 04:15:00', 'UTC')); // 10:15 Dhaka
    expect(rtRun()['queued'])->toBe(1)->and($sms->sent)->toHaveCount(1);
});

it('holds the store-wide frequency cap across campaigns and the cart reminder', function (): void {
    $sms = rtSms();
    $key = rtTemplate();
    $customer = rtLapsed();
    $other = rtLapsed();
    // A cart reminder (marketing) to $other three days ago counts towards the cap.
    NotificationLog::query()->create([
        'channel' => NotificationChannel::Sms, 'template' => 'cart.recovery', 'category' => NotificationCategory::Marketing, 'locale' => 'bn',
        'recipient' => '017****0000', 'recipient_hash' => NotificationLog::hashRecipient($other->phone),
        'status' => NotificationStatus::Sent, 'queued_at' => now()->subDays(3), 'sent_at' => now()->subDays(3),
        'created_at' => now()->subDays(3),
    ]);
    rtStaff();
    rtLive($key, ['name' => 'First']);
    rtLive($key, ['name' => 'Second', 'utm_campaign' => 'second']);

    $run = rtRun();
    expect($run['queued'])->toBe(1)                                  // one message to $customer, not two
        ->and($run['skipped']['frequency_cap'])->toBe(3)             // $other by both campaigns, $customer by the second
        ->and($sms->sent)->toHaveCount(1)
        ->and($sms->sent[0]['to'])->toBe($customer->phone);

    // Five days later $other's cap has passed; $customer's (two days old) has not.
    $this->travel(5)->days();
    $run = rtRun();
    expect($run['queued'])->toBe(1)->and($sms->sent[1]['to'])->toBe($other->phone);

    // A week after the first message, the second campaign may reach $customer.
    $this->travel(3)->days();
    expect(rtRun()['queued'])->toBe(1)->and($sms->sent[2]['to'])->toBe($customer->phone);
});

it('sends at most once per campaign and reason: re-runs, retried jobs and a lost race send nothing more', function (): void {
    $sms = rtSms();
    $key = rtTemplate();
    $customer = rtLapsed();
    rtStaff();
    $campaign = rtLive($key, ['frequency_cap_days' => 7]);

    expect(rtRun()['queued'])->toBe(1);
    $this->travel(30)->days();
    expect(rtRun()['queued'])->toBe(0); // same last order → same subject → never again

    // The queue retries the job: the log is no longer queued, so nothing is sent twice.
    $log = NotificationLog::query()->sole();
    (new SendNotification($log->id))->handle(app(App\Domain\Notification\Services\SmsDrivers::class), app(App\Domain\Notification\Contracts\WhatsAppGateway::class), app(App\Domain\Notification\Actions\QueueSmsFallback::class), app(App\Domain\Ordering\Queries\OrderRiderContact::class));
    expect($sms->sent)->toHaveCount(1);

    // A second scheduler that already wrote the row: UNIQUE (campaign, customer, subject) stops it.
    expect(fn () => RetargetingSend::query()->create(['campaign_id' => $campaign->id, 'customer_id' => $customer->id, 'subject' => RetargetingSend::query()->sole()->subject]))
        ->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
    expect(RetargetingSend::query()->count())->toBe(1)->and($sms->sent)->toHaveCount(1);

    // The customer orders and lapses again: a new last order is a new reason, sent once.
    Customer::query()->whereKey($customer->id)->update(['last_order_at' => now()->subDays(181)]);
    expect(rtRun()['queued'])->toBe(1)->and(rtRun()['queued'])->toBe(0)->and($sms->sent)->toHaveCount(2);
});

it('credits an order within the attribution window, counting revenue only once it is delivered', function (): void {
    rtSms();
    $key = rtTemplate();
    $customer = rtLapsed();
    $late = rtLapsed();
    rtStaff();
    $campaign = rtLive($key);
    expect(rtRun()['queued'])->toBe(2);

    $this->travel(2)->days();
    $order = Order::factory()->create(['customer_id' => $customer->id, 'grand_total' => '2450.00', 'status' => OrderStatus::Confirmed]);
    app(MarkRetargetingRecovered::class)->handle($order->id);
    app(MarkRetargetingRecovered::class)->handle($order->id); // idempotent

    $this->travel(8)->days(); // 10 days after the message: outside the 7-day window
    $tooLate = Order::factory()->create(['customer_id' => $late->id, 'grand_total' => '999.00']);
    app(MarkRetargetingRecovered::class)->handle($tooLate->id);

    $stats = $this->getJson("/api/v1/admin/retargeting/campaigns/{$campaign->id}")->assertOk()->json('stats');
    expect($stats)->toMatchArray(['sent' => 2, 'orders' => 1, 'delivered_orders' => 0, 'revenue' => '0.00', 'cost' => '0.52', 'clicked' => null, 'delivered' => null]);

    Order::query()->whereKey($order->id)->update(['status' => OrderStatus::Delivered->value]);
    $stats = $this->getJson("/api/v1/admin/retargeting/campaigns/{$campaign->id}")->assertOk()->json('stats');
    expect($stats)->toMatchArray(['orders' => 1, 'delivered_orders' => 1, 'revenue' => '2450.00']);

    $overview = $this->getJson('/api/v1/admin/retargeting/overview?from=2026-11-01&to=2026-12-31')->assertOk()->json();
    expect($overview['kpis'])->toMatchArray(['sent' => 2, 'recovered_orders' => 1, 'revenue_recovered' => '2450.00', 'cost' => '0.52', 'clicked' => null])
        ->and($overview['kpis']['cost_per_order'])->toBe('0.52')
        ->and(collect($overview['audiences'])->firstWhere('audience', 'back_in_stock'))->toMatchArray(['available' => false, 'status' => 'unavailable', 'performance' => null]);
});

it('refuses audiences without data, email, an unapproved WhatsApp template and nobody to reach', function (): void {
    rtSms();
    $key = rtTemplate([NotificationChannel::Sms, NotificationChannel::WhatsApp]);
    rtStaff();

    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key, ['audience' => 'back_in_stock']))->assertUnprocessable()->assertJsonFragment(['field' => 'audience']);
    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key, ['audience' => 'viewed_not_bought']))->assertUnprocessable();
    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key, ['channel' => 'email']))->assertUnprocessable()->assertJsonFragment(['field' => 'channel']);
    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key, ['frequency_cap_days' => 3]))->assertUnprocessable()->assertJsonFragment(['field' => 'frequency_cap_days']);
    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload('custom.nope'))->assertUnprocessable()->assertJsonFragment(['field' => 'template_key']);
    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key, ['audience' => 'birthday', 'timing' => 'once', 'send_on' => '2026-12-10', 'delay' => null]))->assertUnprocessable()->assertJsonFragment(['field' => 'timing']);

    // Nobody opted in yet: the draft saves, but Schedule is refused.
    rtLapsed(null);
    $id = $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key))->assertCreated()->json('id');
    $this->postJson("/api/v1/admin/retargeting/campaigns/{$id}/schedule")->assertUnprocessable()->assertJsonFragment(['field' => 'audience']);

    // WhatsApp: off, then on but the template not approved, then approved.
    rtLapsed(true);
    $wa = $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key, ['channel' => 'whatsapp']))->assertCreated()->json();
    expect($wa['blocker'])->toBe('whatsapp_off');
    config(['notifications.whatsapp.enabled' => true]);
    $this->postJson("/api/v1/admin/retargeting/campaigns/{$wa['id']}/schedule")->assertUnprocessable()->assertJsonFragment(['field' => 'channel']);

    // A coupon is only named: a personal or inactive coupon is refused.
    $inactive = Coupon::factory()->create(['is_active' => false]);
    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key, ['coupon_id' => $inactive->id]))->assertUnprocessable()->assertJsonFragment(['field' => 'coupon_id']);
    $coupon = Coupon::factory()->create(['code' => 'WELCOMEBACK10', 'is_active' => true]);
    $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key, ['coupon_id' => $coupon->id]))->assertCreated()->assertJsonPath('coupon_code', 'WELCOMEBACK10');
});

it('sends a WhatsApp campaign only with an approved marketing template, logged at the marketing rate', function (): void {
    rtSms();
    $key = rtTemplate([NotificationChannel::WhatsApp]);
    $template = NotificationTemplate::query()->where('key', $key)->sole();
    $template->forceFill(['provider_template' => 'winback_lapsed'])->save();
    app(SetWhatsAppApprovalStatus::class)->handle($template, WhatsAppApprovalStatus::Approved, null);
    config(['notifications.whatsapp.enabled' => true, 'notifications.whatsapp.driver' => 'log', 'retargeting.whatsapp_marketing_rate' => '1.20']);
    $customer = rtLapsed(null);
    app(SetNotificationPreference::class)->handle($customer->id, NotificationChannel::WhatsApp, NotificationCategory::Marketing, true, 'storefront');
    rtStaff();

    $reach = $this->postJson('/api/v1/admin/retargeting/reach', rtPayload($key, ['channel' => 'whatsapp']))->assertOk()->json();
    expect($reach)->toMatchArray(['reachable' => 1, 'estimated_cost' => '1.20', 'rate_confirmed' => true, 'blocker' => null]);

    rtLive($key, ['channel' => 'whatsapp']);
    expect(rtRun()['queued'])->toBe(1);
    $log = NotificationLog::query()->sole();
    expect($log->channel)->toBe(NotificationChannel::WhatsApp)->and($log->status)->toBe(NotificationStatus::Sent)->and($log->cost->toDecimal())->toBe('1.20');

    config(['retargeting.whatsapp_marketing_rate' => null]);
    expect($this->postJson('/api/v1/admin/retargeting/reach', rtPayload($key, ['channel' => 'whatsapp']))->json())
        ->toMatchArray(['estimated_cost' => null, 'rate_confirmed' => false]);
});

it('sends a test to the staff number only, never to a customer', function (): void {
    $sms = rtSms();
    $key = rtTemplate();
    rtLapsed();
    rtStaff();

    $this->postJson('/api/v1/admin/retargeting/test', rtPayload($key, ['phone' => '01811223344', 'locale' => 'bn']))
        ->assertOk()->assertJsonPath('accepted', true)->assertJsonPath('recipient', '018****3344');
    expect($sms->sent)->toHaveCount(1)
        ->and($sms->sent[0]['to'])->toBe('+8801811223344')
        ->and($sms->sent[0]['body'])->toContain('নতুন খেলনা')
        ->and(NotificationLog::query()->sole()->category)->not->toBe(NotificationCategory::Marketing);

    $this->postJson('/api/v1/admin/retargeting/test', rtPayload($key, ['phone' => '01111223344', 'locale' => 'bn']))->assertUnprocessable(); // 011 is not a mobile prefix (rule 30)
});

it('pauses, resumes and deletes only drafts', function (): void {
    rtSms();
    $key = rtTemplate();
    rtLapsed();
    rtStaff();
    $campaign = rtLive($key);

    $this->putJson("/api/v1/admin/retargeting/campaigns/{$campaign->id}", rtPayload($key, ['name' => 'Edited']))->assertUnprocessable();
    $this->postJson("/api/v1/admin/retargeting/campaigns/{$campaign->id}/pause")->assertOk()->assertJsonPath('status', 'paused');
    expect(rtRun()['queued'])->toBe(0);
    $this->putJson("/api/v1/admin/retargeting/campaigns/{$campaign->id}", rtPayload($key, ['name' => 'Edited']))->assertOk()->assertJsonPath('name', 'Edited');
    $this->deleteJson("/api/v1/admin/retargeting/campaigns/{$campaign->id}")->assertUnprocessable();
    $this->postJson("/api/v1/admin/retargeting/campaigns/{$campaign->id}/schedule")->assertOk()->assertJsonPath('status', 'live');

    $draft = $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($key))->json('id');
    $this->deleteJson("/api/v1/admin/retargeting/campaigns/{$draft}")->assertNoContent();
    $this->getJson('/api/v1/admin/retargeting/campaigns?filter[status]=live')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/retargeting/campaigns?filter[nope]=1')->assertStatus(400);
    $this->getJson('/api/v1/admin/retargeting/campaigns?filter[status]=nope')->assertStatus(400);
});

it('runs a dated campaign on its Dhaka day only, then completes it', function (): void {
    $sms = rtSms();
    $key = rtTemplate();
    rtLapsed();
    rtStaff();
    $campaign = rtLive($key, ['timing' => 'once', 'delay' => null, 'send_on' => '2026-12-09']);
    expect($campaign->status)->toBe(RetargetingStatus::Scheduled);

    expect(rtRun()['queued'])->toBe(0);
    $this->travelTo(Carbon::parse('2026-12-09 05:00:00', 'UTC'));
    expect(rtRun()['queued'])->toBe(1)->and($campaign->refresh()->status)->toBe(RetargetingStatus::Live);
    $this->travelTo(Carbon::parse('2026-12-10 05:00:00', 'UTC'));
    rtRun();
    expect($campaign->refresh()->status)->toBe(RetargetingStatus::Completed)->and($sms->sent)->toHaveCount(1);
});

it('targets carts the cart reminder did not message, and birthdays with the parent\'s birthday consent', function (): void {
    rtSms();
    $key = rtTemplate();
    rtStaff();

    // Two carts left 3 hours ago by opted-in customers; the cart reminder already messaged one.
    $fresh = rtLapsed(true, ['last_order_at' => null, 'orders_count' => 0]);
    $reminded = rtLapsed(true, ['last_order_at' => null, 'orders_count' => 0]);
    $cartA = App\Domain\Cart\Models\Cart::factory()->forCustomer($fresh->id)->create();
    $cartB = App\Domain\Cart\Models\Cart::factory()->forCustomer($reminded->id)->create();
    App\Domain\Cart\Models\Cart::query()->whereKey([$cartA->id, $cartB->id])->update(['item_count' => 2, 'updated_at' => now()->subHours(3)]);
    App\Domain\Notification\Models\CartRecovery::query()->create([
        'cart_id' => $cartB->id, 'customer_id' => $reminded->id, 'status' => 'messaged', 'locale' => 'bn', 'cart_value' => '1500.00', 'item_count' => 2, 'abandoned_at' => now()->subHours(2),
    ]);
    $reach = $this->postJson('/api/v1/admin/retargeting/reach', rtPayload($key, ['audience' => 'abandoned_cart', 'delay' => 2]))->assertOk()->json();
    expect($reach)->toMatchArray(['in_audience' => 1, 'reachable' => 1]);

    // A parent with the birthday consent but no marketing opt-in is reachable for the birthday audience only.
    $parent = Customer::factory()->create();
    app(App\Domain\Notification\Actions\SetMessageConsent::class)->handle($parent->id, App\Domain\Notification\Enums\MessageConsentPurpose::Birthday, true, 'storefront', null);
    App\Domain\Customer\Models\CustomerChild::query()->create(['customer_id' => $parent->id, 'name' => 'Ayaan', 'birth_month' => 12, 'birth_day' => 15]);
    $reach = $this->postJson('/api/v1/admin/retargeting/reach', rtPayload($key, ['audience' => 'birthday', 'delay' => 14]))->assertOk()->json();
    expect($reach)->toMatchArray(['in_audience' => 1, 'reachable' => 1, 'no_consent' => 0]);
});

describe('403 role matrix', function (): void {
    beforeEach(function (): void {
        rtSms();
        $this->templateKey = rtTemplate();
        rtLapsed();
        $this->campaign = RetargetingCampaign::query()->create([
            ...rtPayload($this->templateKey), 'filters' => [], 'status' => RetargetingStatus::Draft,
        ]);
    });

    $draft = fn (): RetargetingCampaign => RetargetingCampaign::query()->create([...rtPayload(test()->templateKey), 'filters' => [], 'status' => RetargetingStatus::Draft]);

    it('guards reading with marketing.view', function (): void {
        RoleMatrix::assert($this, Permission::MarketingView, fn () => $this->getJson('/api/v1/admin/retargeting/overview'));
        RoleMatrix::assert($this, Permission::MarketingView, fn () => $this->getJson('/api/v1/admin/retargeting/options'));
        RoleMatrix::assert($this, Permission::MarketingView, fn () => $this->getJson('/api/v1/admin/retargeting/campaigns'));
        RoleMatrix::assert($this, Permission::MarketingView, fn () => $this->getJson("/api/v1/admin/retargeting/campaigns/{$this->campaign->id}"));
        RoleMatrix::assert($this, Permission::MarketingView, fn () => $this->postJson('/api/v1/admin/retargeting/reach', rtPayload($this->templateKey)));
    });

    it('guards building and test sends with marketing.manage', function () use ($draft): void {
        RoleMatrix::assert($this, Permission::MarketingManage, fn () => $this->postJson('/api/v1/admin/retargeting/campaigns', rtPayload($this->templateKey)), 201);
        RoleMatrix::assert($this, Permission::MarketingManage, fn () => $this->putJson("/api/v1/admin/retargeting/campaigns/{$this->campaign->id}", rtPayload($this->templateKey)));
        RoleMatrix::assert($this, Permission::MarketingManage, fn () => $this->deleteJson('/api/v1/admin/retargeting/campaigns/'.$draft()->id), 204);
        RoleMatrix::assert($this, Permission::MarketingManage, fn () => $this->postJson('/api/v1/admin/retargeting/test', rtPayload($this->templateKey, ['phone' => '01811223344', 'locale' => 'en'])));
    });

    it('guards schedule and pause with marketing.send_campaigns', function () use ($draft): void {
        RoleMatrix::assert($this, Permission::MarketingSendCampaigns, fn () => $this->postJson('/api/v1/admin/retargeting/campaigns/'.$draft()->id.'/schedule'));
        RoleMatrix::assert($this, Permission::MarketingSendCampaigns, function () use ($draft) {
            $live = $draft();
            $live->forceFill(['status' => RetargetingStatus::Live])->save();

            return $this->postJson("/api/v1/admin/retargeting/campaigns/{$live->id}/pause");
        });
    });
});
