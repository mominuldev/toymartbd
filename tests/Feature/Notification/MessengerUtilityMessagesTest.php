<?php

declare(strict_types=1);

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Services\MetaPageLogin;
use App\Domain\Notification\Actions\SyncMessengerTemplates;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Enums\WhatsAppApprovalStatus;
use App\Domain\Notification\Models\MessengerTemplate;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\NotificationPreference;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Support\MessengerTemplateBody;
use App\Domain\Ordering\Events\OrderPlaced;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderItem;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Messenger utility messages (owner decision 2026-12-18): order updates go Messenger-first to a
 * customer whose Messenger chat is linked, as a Page-owned UTILITY template made from the WhatsApp
 * copy; then WhatsApp, then SMS. UNVERIFIED against a live Page — Meta's request/response shapes
 * are from its "Send a utility message" page (read 2026-12-18), faked with Http::fake.
 */

const MU_PAGE = '151784545352643';
const MU_TOKEN = 'EAAG-page-utility-token-TEST-9876';
const MU_PSID = '2348927398743287';
const MU_TEMPLATES_URL = 'https://graph.facebook.com/v27.0/151784545352643/message_templates*';
const MU_SEND_URL = 'https://graph.facebook.com/v27.0/151784545352643/messages';

beforeEach(function (): void {
    Http::preventStrayRequests();
    InboxFixtures::configure();
    config([
        'inbox.messenger.driver' => 'messenger',
        'inbox.messenger.page_id' => MU_PAGE,
        'inbox.messenger.page_access_token' => MU_TOKEN,
        'inbox.graph_base_url' => 'https://graph.facebook.com',
        'inbox.graph_version' => 'v27.0',
        'notifications.messenger.enabled' => true,
        'notifications.messenger.cost_per_message' => '0.40',
        'notifications.whatsapp.enabled' => false,
        'notifications.sms.driver' => 'log',
    ]);
    muFakeMeta();
});

/**
 * What the fake Page answers, changed per test. Http::fake keeps the FIRST matching stub, so one
 * fake is registered (beforeEach) and reads this state rather than being faked again.
 */
function muMeta(): ArrayObject
{
    static $state = null;

    return $state ??= new ArrayObject;
}

/** Defaults: Meta approves every template it is given ("within seconds"), and accepts every send. */
function muFakeMeta(): void
{
    $meta = muMeta();
    $meta['send'] = ['recipient_id' => MU_PSID, 'message_id' => 'm_AG5Hz2Uq7tuwNEhXfYYKj8mJEM'];
    $meta['sendStatus'] = 200;
    $meta['create'] = fn (Request $r) => Http::response(['id' => (string) random_int(10 ** 14, 10 ** 15), 'status' => 'APPROVED', 'category' => 'UTILITY']);
    $meta['find'] = fn (Request $r) => Http::response(['data' => []]);

    Http::fake([
        MU_TEMPLATES_URL => fn (Request $r) => $r->method() === 'POST' ? ($meta['create'])($r) : ($meta['find'])($r),
        MU_SEND_URL => fn () => Http::response($meta['send'], $meta['sendStatus']),
    ]);
}

function muOrder(bool $linked = true, string $psid = MU_PSID): Order
{
    $customer = Customer::factory()->create(['name' => 'নুসরাত জাহান', 'preferred_language' => 'bn']);
    $order = Order::factory()->create(['customer_id' => $customer->id, 'grand_total' => '2450.00', 'due_total' => '2450.00']);
    OrderItem::factory()->create(['order_id' => $order->id, 'quantity' => 2, 'line_total' => '2380.00']);
    if ($linked) {
        InboxFixtures::conversation(['channel' => InboxChannel::Messenger, 'external_thread_id' => $psid, 'contact_phone' => null, 'customer_id' => $customer->id]);
    }

    return $order->refresh();
}

/** @return list<NotificationLog> */
function muLogs(Order $order): array
{
    return NotificationLog::query()->where('notifiable_id', $order->id)->orderBy('id')->get()->all();
}

function muStaff(Role $role = Role::SuperAdmin): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole($role)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

describe('templates on the Page', function (): void {
    it('creates every order update in both languages as a UTILITY template with named parameters', function (): void {

        $result = app(SyncMessengerTemplates::class)->handle();

        $eligible = NotificationTemplate::query()->where('channel', 'whatsapp')->where('category', NotificationCategory::OrderUpdates->value)->whereNotNull('provider_template')->count();
        expect($eligible)->toBeGreaterThan(3)
            ->and($result['templates'])->toBe($eligible * 2)
            ->and($result['approved'])->toBe($eligible * 2)
            ->and(MessengerTemplate::query()->where('status', 'approved')->count())->toBe($eligible * 2);

        Http::assertSent(function (Request $r): bool {
            if ($r->method() !== 'POST' || ! str_contains($r->url(), 'message_templates') || ! str_starts_with((string) $r['name'], 'order_placed_') || $r['language'] !== 'bn') {
                return false;
            }
            $body = $r['components'][0];

            return $r->hasHeader('Authorization', 'Bearer '.MU_TOKEN)
                && $r['category'] === 'UTILITY'
                && $r['parameter_format'] === 'NAMED'
                && $body['type'] === 'BODY'
                && str_contains($body['text'], '{{order_number}}')
                && ! str_contains($body['text'], '*')
                && in_array(['param_name' => 'order_number', 'example' => 'TMB-26-00482'], $body['example']['body_text_named_params'], true);
        });
        // Never a marketing or security template on Messenger.
        expect(MessengerTemplate::query()->whereIn('template_key', ['otp.login', 'review.request', 'customer.birthday', 'cart.recovery'])->exists())->toBeFalse();
    });

    it('re-reads a template it already made instead of creating it again', function (): void {
        app(SyncMessengerTemplates::class)->handle();
        $creates = Http::recorded(fn (Request $r) => $r->method() === 'POST')->count();

        muMeta()['find'] = fn (Request $r) => Http::response(['data' => [['id' => '1', 'name' => $r['name'], 'language' => 'bn', 'status' => 'PAUSED'], ['id' => '2', 'name' => $r['name'], 'language' => 'en', 'status' => 'PAUSED']]]);
        $result = app(SyncMessengerTemplates::class)->handle();

        expect($creates)->toBeGreaterThan(0)
            ->and($result['rejected'])->toBe($result['templates'])
            ->and(MessengerTemplate::query()->where('status', 'paused')->count())->toBe($result['templates'])
            // The second sync only read: no template was created again.
            ->and(Http::recorded(fn (Request $r) => $r->method() === 'POST')->count())->toBe($creates);
    });

    it('records a template Meta refuses and carries on', function (): void {
        muMeta()['create'] = fn (Request $r) => str_starts_with((string) $r['name'], 'order_shipped_')
            ? Http::response(['error' => ['code' => 100, 'message' => 'TAG_SHOULD_BE_MARKETING']], 400)
            : Http::response(['id' => '9', 'status' => 'APPROVED']);

        $result = app(SyncMessengerTemplates::class)->handle();

        expect($result['failed'])->toBe(2)
            ->and($result['problems'][0]['key'])->toBe('order.shipped')
            ->and($result['problems'][0]['error'])->toContain('provider_error:100')
            ->and(MessengerTemplate::query()->where('template_key', 'order.shipped')->value('status'))->toBe(WhatsAppApprovalStatus::Draft);
    });

    it('answers 409 when the Page is not connected, and lists and syncs with settings.manage_integrations only', function (): void {
        RoleMatrix::assert($this, Permission::SettingsManageIntegrations, fn () => $this->getJson('/api/v1/admin/settings/messaging/messenger-templates'));
        RoleMatrix::assert($this, Permission::SettingsManageIntegrations, fn () => $this->postJson('/api/v1/admin/settings/messaging/messenger-templates/sync'));

        muStaff();
        $rows = $this->getJson('/api/v1/admin/settings/messaging/messenger-templates')->assertOk()->json('data');
        expect(collect($rows)->pluck('status')->unique()->all())->toBe(['approved']);

        config(['inbox.messenger.page_access_token' => null]);
        $this->postJson('/api/v1/admin/settings/messaging/messenger-templates/sync')->assertStatus(409);
    });
});

describe('order updates', function (): void {
    beforeEach(function (): void {
        app(SyncMessengerTemplates::class)->handle();
    });

    it('sends to the linked chat first, as a utility message, and books Messenger\'s rate', function (): void {
        $order = muOrder();

        OrderPlaced::dispatch($order->id, $order->customer_id);

        $logs = muLogs($order);
        expect($logs)->toHaveCount(1)
            ->and($logs[0]->channel)->toBe(NotificationChannel::Messenger)
            ->and($logs[0]->status)->toBe(NotificationStatus::Sent)
            ->and($logs[0]->recipient)->toBe('PSID ••••3287')
            ->and($logs[0]->provider)->toBe('messenger')
            ->and($logs[0]->provider_message_id)->toBe('m_AG5Hz2Uq7tuwNEhXfYYKj8mJEM')
            ->and($logs[0]->cost->toDecimal())->toBe('0.40');

        Http::assertSent(function (Request $r) use ($order): bool {
            if ($r->url() !== MU_SEND_URL) {
                return false;
            }
            $template = $r['message']['template'];
            $params = collect($template['components'][0]['parameters'])->keyBy('parameter_name');

            return $r['recipient'] === ['id' => MU_PSID]
                && $r['messaging_type'] === 'UTILITY'
                && str_starts_with($template['name'], 'order_placed_')
                && $template['language'] === ['code' => 'bn']
                && $params['order_number']['text'] === $order->number
                && $params['name']['text'] === 'নুসরাত জাহান';
        });
    });

    it('goes by SMS as before when the chat is not linked, or Messenger is switched off', function (): void {
        $order = muOrder(linked: false);
        OrderPlaced::dispatch($order->id, $order->customer_id);
        expect(muLogs($order)[0]->channel)->toBe(NotificationChannel::Sms);

        Setting::put('messaging.messenger_enabled', false, SettingGroup::Notification);
        $order = muOrder(psid: '2348927398740002');
        OrderPlaced::dispatch($order->id, $order->customer_id);
        expect(muLogs($order)[0]->channel)->toBe(NotificationChannel::Sms);
        Http::assertNotSent(fn (Request $r) => $r->url() === MU_SEND_URL);
    });

    it('falls back to SMS once when Meta refuses, without logging the PSID or the token', function (): void {
        muMeta()['send'] = ['error' => ['code' => 551, 'message' => 'This person isn\'t available right now.']];
        muMeta()['sendStatus'] = 400;
        $logged = [];
        Log::listen(function ($message) use (&$logged): void {
            $logged[] = json_encode([$message->message, $message->context]);
        });
        $order = muOrder();

        OrderPlaced::dispatch($order->id, $order->customer_id);

        [$messenger, $sms] = muLogs($order);
        expect($messenger->status)->toBe(NotificationStatus::Failed)
            ->and($messenger->error)->toContain('provider_error:551')
            ->and($sms->channel)->toBe(NotificationChannel::Sms)
            ->and($sms->fallback_of_id)->toBe($messenger->id)
            ->and($sms->status)->toBe(NotificationStatus::Sent)
            ->and(implode("\n", $logged))->not->toContain(MU_PSID)
            ->and(implode("\n", $logged))->not->toContain(MU_TOKEN);
    });

    it('stops using a template whose WhatsApp copy was edited, until the next sync', function (): void {
        $row = NotificationTemplate::for('order.placed', NotificationChannel::WhatsApp);
        $row->update(['body_bn' => $row->body_bn.' ধন্যবাদ।']);
        $order = muOrder();

        OrderPlaced::dispatch($order->id, $order->customer_id);
        expect(muLogs($order)[0]->channel)->toBe(NotificationChannel::Sms);

        app(SyncMessengerTemplates::class)->handle();
        $order = muOrder(psid: '2348927398740003');
        OrderPlaced::dispatch($order->id, $order->customer_id);
        expect(muLogs($order)[0]->channel)->toBe(NotificationChannel::Messenger)
            ->and(MessengerTemplateBody::fromWhatsApp($row->refresh()->body_bn))->toEndWith('ধন্যবাদ।');
    });

    it('respects a customer who opted out of every messaging channel', function (): void {
        $order = muOrder();
        NotificationPreference::query()->create(['customer_id' => $order->customer_id, 'channel' => 'sms', 'category' => NotificationCategory::OrderUpdates->value, 'enabled' => false, 'source' => 'admin']);

        OrderPlaced::dispatch($order->id, $order->customer_id);

        $logs = muLogs($order);
        expect($logs)->toHaveCount(1)
            ->and($logs[0]->status)->toBe(NotificationStatus::Skipped)
            ->and($logs[0]->channel)->toBe(NotificationChannel::Sms);
        Http::assertNotSent(fn (Request $r) => $r->url() === MU_SEND_URL);
    });

    it('never uses a chat marked "Not a customer"', function (): void {
        $order = muOrder(linked: false);
        InboxFixtures::conversation(['channel' => InboxChannel::Messenger, 'external_thread_id' => MU_PSID, 'contact_phone' => null, 'customer_id' => $order->customer_id, 'not_customer_at' => now()]);

        OrderPlaced::dispatch($order->id, $order->customer_id);

        expect(muLogs($order)[0]->channel)->toBe(NotificationChannel::Sms);
    });
});

describe('linking a chat to a customer', function (): void {
    it('links a Messenger chat by phone, records who did, and unlinks it', function (): void {
        $user = muStaff();
        $customer = Customer::factory()->create(['phone' => '+8801712345678']);
        $chat = InboxFixtures::conversation(['channel' => InboxChannel::Messenger, 'external_thread_id' => MU_PSID, 'contact_phone' => null]);
        $url = '/api/v1/admin/inbox/conversations/'.$chat->id.'/customer';

        $this->postJson($url, ['phone' => '01712345678'])->assertOk()->assertJsonPath('customer.id', $customer->id);
        expect($chat->refresh()->customer_id)->toBe($customer->id)
            ->and(ConversationMessage::query()->where('conversation_id', $chat->id)->where('system_event', SystemEvent::CustomerLinked->value)->value('meta'))->toBe(['by' => $user->name]);

        $this->deleteJson($url)->assertOk()->assertJsonPath('customer', null);
        expect($chat->refresh()->customer_id)->toBeNull();
    });

    it('refuses an unknown or invalid phone, a WhatsApp chat, and staff without customers.view', function (): void {
        muStaff();
        $chat = InboxFixtures::conversation(['channel' => InboxChannel::Messenger, 'external_thread_id' => MU_PSID, 'contact_phone' => null]);
        $url = '/api/v1/admin/inbox/conversations/'.$chat->id.'/customer';

        $this->postJson($url, ['phone' => '01712345678'])->assertStatus(422)->assertJsonPath('errors.0.field', 'phone');
        $this->postJson($url, ['phone' => '01112345678'])->assertStatus(422); // 011 is not a mobile prefix (rule 30)

        $customer = Customer::factory()->create();
        $whatsApp = InboxFixtures::conversation();
        $this->postJson('/api/v1/admin/inbox/conversations/'.$whatsApp->id.'/customer', ['customer_id' => $customer->id])->assertStatus(409);

        foreach (Role::cases() as $role) {
            $allowed = RoleMatrix::allows($role, Permission::InboxReply) && RoleMatrix::allows($role, Permission::CustomersView);
            RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson($url, ['customer_id' => $customer->id]));
            RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->deleteJson($url));
        }
    });
});

describe('settings and login', function (): void {
    it('turns Messenger on only once the Page is connected, and keeps it when an older client saves', function (): void {
        muStaff();
        $base = ['sms_driver' => 'log', 'sms_cost_per_segment' => '0.26', 'whatsapp_enabled' => false];

        $this->putJson('/api/v1/admin/settings/messaging', $base + ['messenger_enabled' => true])->assertOk()->assertJsonPath('messenger_enabled', true);
        $this->putJson('/api/v1/admin/settings/messaging', $base)->assertOk()->assertJsonPath('messenger_enabled', true);

        config(['inbox.messenger.driver' => 'log']);
        $this->putJson('/api/v1/admin/settings/messaging', $base + ['messenger_enabled' => true])->assertStatus(422);
    });

    it('asks Facebook for the utility permission only when configured to', function (): void {
        config(['inbox.messenger.app_id' => '1123227473880556', 'inbox.messenger.login_config_id' => null]);

        expect(app(MetaPageLogin::class)->dialogUrl('state'))->not->toContain('utility_messaging');

        config(['inbox.messenger.utility_scope' => true]);
        expect(urldecode(app(MetaPageLogin::class)->dialogUrl('state')))->toContain('pages_utility_messaging');
    });
});
