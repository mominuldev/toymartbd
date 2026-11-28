<?php

declare(strict_types=1);

use App\Domain\Ai\Models\AiRequest;
use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Events\CustomerMessageReceived;
use App\Domain\Inbox\Events\InboxConversationChanged;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Tests\Support\RoleMatrix;

/*
 * Inbox analytics (F10, docs/_design/10-inbox-free-replies.md): bursts attributed to the first
 * answer after them (free / AI / team), welcomes, follow-ups and the AI holding line never count
 * as answers, Dhaka-date buckets across the UTC/Dhaka midnight, zero-filled days, AI spend from
 * ai_requests, saved-by-free null when nothing prices it, orders from chat, the allowlist and the
 * 403 role matrix.
 *
 * Now = 2026-11-17 08:30 UTC = 14:30 Dhaka. The default range (7d) is Dhaka 11-11 … 11-17,
 * i.e. UTC 2026-11-10 18:00 → 2026-11-17 18:00.
 */

const INBOX_ANALYTICS = '/api/v1/admin/inbox/analytics';

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-17 08:30:00', 'UTC'));
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->manager = User::factory()->withRole(Role::Manager)->create()->refresh();
    $this->staff = User::factory()->withRole(Role::SuperAdmin)->create();
    Event::fake([InboxConversationChanged::class, CustomerMessageReceived::class]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function iaConversation(?Customer $customer = null, InboxChannel $channel = InboxChannel::WhatsApp): Conversation
{
    return Conversation::query()->create([
        'channel' => $channel,
        'external_thread_id' => 'thread-'.random_int(100_000, 999_999),
        'customer_id' => $customer?->id,
        'contact_name' => 'রহিম Rahim',
    ]);
}

function iaIn(Conversation $c, string $utc, string $body = 'দাম কত? price?'): ConversationMessage
{
    $m = new ConversationMessage(['conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => MessageDirection::In, 'kind' => MessageKind::Text, 'body' => $body]);
    $m->created_at = CarbonImmutable::parse($utc, 'UTC');
    $m->save();

    return $m;
}

/** @param  array<string, mixed>|null  $meta */
function iaOut(Conversation $c, string $utc, ?array $meta = null, ?int $staff = null, ?string $sentUtc = null, DeliveryStatus $status = DeliveryStatus::Sent): ConversationMessage
{
    $m = new ConversationMessage([
        'conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => MessageDirection::Out, 'kind' => MessageKind::Text,
        'body' => 'ধন্যবাদ, thanks', 'meta' => $meta, 'sender_user_id' => $staff, 'delivery_status' => $status,
        'sent_at' => $status === DeliveryStatus::Failed ? null : CarbonImmutable::parse($sentUtc ?? $utc, 'UTC'),
    ]);
    $m->created_at = CarbonImmutable::parse($utc, 'UTC');
    $m->save();

    return $m;
}

function iaAi(string $utc, string $cost, string $feature = 'inbox_reply', string $status = AiRequest::OK): void
{
    $r = new AiRequest(['feature' => $feature, 'provider' => 'anthropic', 'model' => 'test', 'status' => $status, 'input_tokens' => 10, 'output_tokens' => 10, 'cost_usd' => $cost, 'latency_ms' => 1]);
    $r->created_at = CarbonImmutable::parse($utc, 'UTC');
    $r->save();
}

/** The fixture week: one burst of each kind, plus everything that must NOT count. */
function iaWeek(User $staff): array
{
    $price = SavedReply::query()->create(['name' => 'দাম Price', 'shortcut' => 'price', 'auto_send' => true]);
    $hours = SavedReply::query()->create(['name' => 'Hours', 'shortcut' => 'hours', 'auto_send' => true]);
    $welcome = SavedReply::query()->create(['name' => 'Welcome', 'shortcut' => 'hi', 'auto_send' => false]);

    $customerA = Customer::factory()->create();
    $a = iaConversation($customerA);
    // Burst 1 — Dhaka 11-16 23:59 (UTC 17:59): a welcome (not an answer), then a free answer of two messages.
    $first = iaIn($a, '2026-11-16 17:59:00');
    iaIn($a, '2026-11-16 17:59:30');
    iaOut($a, '2026-11-16 17:59:40', ['author' => 'welcome', 'welcome_for' => $first->id, 'saved_reply_id' => $welcome->id]);
    iaOut($a, '2026-11-16 18:00:00', ['author' => 'auto', 'auto_for' => $first->id + 1, 'saved_reply_id' => $price->id], sentUtc: '2026-11-16 18:00:10');
    iaOut($a, '2026-11-16 18:00:00', ['author' => 'auto', 'auto_for' => $first->id + 1, 'saved_reply_id' => $price->id, 'card' => ['type' => 'product']], sentUtc: '2026-11-16 18:00:12');
    // Burst 2 — Dhaka 11-17 00:05 (UTC 11-16 18:05): the team answers after 15 minutes.
    iaIn($a, '2026-11-16 18:05:00');
    iaOut($a, '2026-11-16 18:20:00', staff: $staff->id);

    $b = iaConversation(null, InboxChannel::Messenger);
    // Dhaka 11-10 23:50 — before the range; its AI answer at Dhaka 11-11 00:10 does not count.
    iaIn($b, '2026-11-10 17:50:00');
    iaOut($b, '2026-11-10 18:10:00', ['author' => 'ai', 'holding' => false]);
    // Dhaka 11-12: the holding line and a follow-up are not answers; the AI's reply is.
    iaIn($b, '2026-11-12 10:00:00');
    iaOut($b, '2026-11-12 10:00:05', ['author' => 'ai', 'holding' => true]);
    iaOut($b, '2026-11-12 10:00:10', ['author' => 'follow_up']);
    iaOut($b, '2026-11-12 10:00:20', ['author' => 'ai', 'holding' => false]);

    $c = iaConversation();
    // Dhaka 11-13: a failed staff send is not an answer → unanswered.
    iaIn($c, '2026-11-13 09:00:00');
    iaOut($c, '2026-11-13 09:05:00', staff: $staff->id, status: DeliveryStatus::Failed);
    // A free answer of /hours outside the range does not reach the top list.
    $d = iaConversation();
    iaIn($d, '2026-11-01 09:00:00');
    iaOut($d, '2026-11-01 09:00:10', ['author' => 'auto', 'auto_for' => 1, 'saved_reply_id' => $hours->id]);

    return ['customerA' => $customerA, 'price' => $price];
}

it('attributes each customer burst to its first answer: free, AI, team or unanswered', function (): void {
    iaWeek($this->staff);

    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS)->assertOk()
        ->assertJsonPath('range', ['preset' => '7d', 'from' => '2026-11-11', 'to' => '2026-11-17'])
        ->assertJsonPath('customers_who_wrote', 3)
        ->assertJsonPath('answered', ['free' => 1, 'ai' => 1, 'team' => 1, 'unanswered' => 1])
        ->assertJsonPath('automatic_share', ['total' => '50.0', 'free' => '25.0', 'ai' => '25.0'])
        // automatic: 70 s (free, to sent_at) and 20 s (AI) → 45; team: 15 min.
        ->assertJsonPath('first_reply_seconds', ['automatic_median' => 45, 'team_median' => 900])
        ->assertJsonPath('welcomes_sent', 1)
        ->assertJsonPath('follow_ups_sent', 1);
});

it('buckets by the Dhaka date of the burst and zero-fills every day', function (): void {
    iaWeek($this->staff);

    $daily = $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS)->assertOk()->json('daily');

    expect($daily)->toBe([
        ['date' => '2026-11-11', 'free' => 0, 'ai' => 0, 'team' => 0],
        ['date' => '2026-11-12', 'free' => 0, 'ai' => 1, 'team' => 0],
        ['date' => '2026-11-13', 'free' => 0, 'ai' => 0, 'team' => 0],
        ['date' => '2026-11-14', 'free' => 0, 'ai' => 0, 'team' => 0],
        ['date' => '2026-11-15', 'free' => 0, 'ai' => 0, 'team' => 0],
        ['date' => '2026-11-16', 'free' => 1, 'ai' => 0, 'team' => 0],
        ['date' => '2026-11-17', 'free' => 0, 'ai' => 0, 'team' => 1],
    ]);
});

it('takes today as the Dhaka day, not the UTC day', function (): void {
    iaWeek($this->staff);

    // Dhaka 11-17 = UTC 11-16 18:00 → 11-17 18:00: only burst 2 (UTC 11-16 18:05).
    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS.'?range=today')->assertOk()
        ->assertJsonPath('customers_who_wrote', 1)
        ->assertJsonPath('answered', ['free' => 0, 'ai' => 0, 'team' => 1, 'unanswered' => 0])
        ->assertJsonPath('automatic_share', ['total' => '0.0', 'free' => '0.0', 'ai' => '0.0'])
        ->assertJsonPath('daily', [['date' => '2026-11-17', 'free' => 0, 'ai' => 0, 'team' => 1]])
        ->assertJsonPath('welcomes_sent', 0);

    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS.'?range=custom&filter[from]=2026-11-16&filter[to]=2026-11-16')->assertOk()
        ->assertJsonPath('answered', ['free' => 1, 'ai' => 0, 'team' => 0, 'unanswered' => 0])
        ->assertJsonPath('welcomes_sent', 1);
});

it('lists the saved replies that answered most, counting a multi-message answer once', function (): void {
    ['price' => $price] = iaWeek($this->staff);

    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS)->assertOk()
        ->assertJsonPath('top_saved_replies', [['saved_reply_id' => $price->id, 'shortcut' => 'price', 'name' => 'দাম Price', 'free' => 1, 'sent_by_staff' => null]]);
});

it('sums inbox AI spend in the range and prices the free answers at the average successful request', function (): void {
    iaWeek($this->staff);
    iaAi('2026-11-12 10:00:15', '0.010000');
    iaAi('2026-11-14 10:00:00', '0.030000');
    iaAi('2026-11-14 11:00:00', '0.002000', status: AiRequest::FAILED);
    iaAi('2026-11-14 12:00:00', '1.000000', feature: 'advisor');      // not the inbox
    iaAi('2026-11-10 17:00:00', '5.000000');                          // Dhaka 11-10: before the range

    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS)->assertOk()
        ->assertJsonPath('ai_spend_usd', '0.04')
        // 1 free answer × (0.04 / 2 successful requests)
        ->assertJsonPath('saved_by_free_usd', '0.02');
});

it('returns saved_by_free null when no AI request prices it', function (): void {
    iaWeek($this->staff);
    iaAi('2026-11-14 11:00:00', '0.002000', status: AiRequest::FAILED);

    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS)->assertOk()
        ->assertJsonPath('ai_spend_usd', '0.00')
        ->assertJsonPath('saved_by_free_usd', null);
});

it('returns an empty, zero-filled report with nothing in the range', function (): void {
    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS.'?range=today')->assertOk()
        ->assertJsonPath('customers_who_wrote', 0)
        ->assertJsonPath('answered', ['free' => 0, 'ai' => 0, 'team' => 0, 'unanswered' => 0])
        ->assertJsonPath('automatic_share', null)
        ->assertJsonPath('first_reply_seconds', ['automatic_median' => null, 'team_median' => null])
        ->assertJsonPath('ai_spend_usd', '0.00')
        ->assertJsonPath('saved_by_free_usd', null)
        ->assertJsonPath('daily', [['date' => '2026-11-17', 'free' => 0, 'ai' => 0, 'team' => 0]])
        ->assertJsonPath('top_saved_replies', [])
        ->assertJsonPath('orders_from_chat', ['count' => 0, 'total' => '0.00', 'basis' => 'customer_wrote_within_7_days']);
});

it('counts orders placed by customers who wrote within the 7 days before', function (): void {
    ['customerA' => $customerA] = iaWeek($this->staff);
    // Wrote Dhaka 11-16 23:59 → ordered the next morning: counts.
    Order::factory()->total('1450.00')->create(['customer_id' => $customerA->id, 'placed_at' => CarbonImmutable::parse('2026-11-17 01:00:00', 'UTC')]);
    // Before they wrote: no.
    Order::factory()->total('999.00')->create(['customer_id' => $customerA->id, 'placed_at' => CarbonImmutable::parse('2026-11-11 00:00:00', 'UTC')]);
    // Cancelled: no.
    Order::factory()->total('500.00')->status(OrderStatus::Cancelled)->create(['customer_id' => $customerA->id, 'placed_at' => CarbonImmutable::parse('2026-11-17 02:00:00', 'UTC')]);
    // Never chatted: no.
    Order::factory()->total('700.00')->create(['customer_id' => Customer::factory()->create()->id, 'placed_at' => CarbonImmutable::parse('2026-11-17 02:00:00', 'UTC')]);
    // Wrote 9 days before ordering: no.
    $late = Customer::factory()->create();
    iaIn(iaConversation($late), '2026-11-05 09:00:00');
    Order::factory()->total('300.00')->create(['customer_id' => $late->id, 'placed_at' => CarbonImmutable::parse('2026-11-14 09:00:00', 'UTC')]);

    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS)->assertOk()
        ->assertJsonPath('orders_from_chat', ['count' => 1, 'total' => '1450.00', 'basis' => 'customer_wrote_within_7_days']);
});

it('rejects an unlisted or malformed parameter with 400', function (string $query): void {
    $this->actingAs($this->manager)->getJson(INBOX_ANALYTICS.'?'.$query)
        ->assertStatus(400)
        ->assertJsonPath('type', fn (string $t): bool => str_ends_with($t, 'bad-request'));
})->with([
    'unknown preset' => 'range=year',
    'unknown filter' => 'filter[channel]=whatsapp',
    'unknown parameter' => 'page=2',
    'malformed date' => 'range=custom&filter[from]=2026-13-01&filter[to]=2026-11-17',
    'future date' => 'range=custom&filter[from]=2026-11-17&filter[to]=2026-11-20',
    'dates with a preset' => 'range=7d&filter[from]=2026-11-01',
    'half a custom range' => 'range=custom&filter[from]=2026-11-01',
    'over 400 days' => 'range=custom&filter[from]=2025-01-01&filter[to]=2026-11-17',
]);

it('guards GET /inbox/analytics for every role', function (Role $role, bool $allowed): void {
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->getJson(INBOX_ANALYTICS));
})->with(RoleMatrix::dataset(Permission::ReportsView));

it('refuses a guest with 401', function (): void {
    $this->getJson(INBOX_ANALYTICS)->assertUnauthorized();
});
