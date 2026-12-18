<?php

declare(strict_types=1);

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Actions\RecordBroadcastOptOut;
use App\Domain\Inbox\Actions\RunBroadcasts;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Jobs\SendBroadcastChunk;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\BroadcastAudience;
use App\Domain\Inbox\Services\FreeReplyGate;
use App\Domain\Ordering\Models\Order;
use App\Http\Resources\Admin\Inbox\InboxMessageResource;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Broadcasts to recent chatters, F9 (docs/_design/10-inbox-free-replies.md §14): one shared saved reply,
 * filled in per recipient on the server, to everyone who wrote within the last 1–23 hours — test first,
 * then send now or schedule (Dhaka time); chunked, rate-limited, re-checked per recipient.
 */

const BROADCASTS = '/api/v1/admin/inbox/broadcasts';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    InboxFixtures::configure();
    Carbon::setTestNow('2026-11-29 10:00:00');
});

function bcStaff(): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

function bcReply(string $shortcut = 'eid', string $body = 'আসসালামু আলাইকুম {customer_name}! আজ ফ্রি ডেলিভারি।', array $attributes = []): SavedReply
{
    $reply = SavedReply::query()->create(['name' => ucfirst($shortcut), 'shortcut' => $shortcut, ...$attributes]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $body]);

    return $reply->refresh();
}

/** A chat whose customer last wrote `$minutesAgo` minutes ago. */
function bcChat(string $name, int $minutesAgo = 60, InboxChannel $channel = InboxChannel::WhatsApp, array $attributes = []): Conversation
{
    $at = now()->subMinutes($minutesAgo);
    $c = Conversation::query()->create([
        'channel' => $channel,
        'external_thread_id' => 'thread-'.bin2hex(random_bytes(5)),
        'contact_name' => $name,
        'last_inbound_at' => $at,
        'last_message_at' => $at,
        ...$attributes,
    ]);
    $m = new ConversationMessage;
    $m->forceFill([
        'conversation_id' => $c->id, 'channel' => $channel, 'direction' => MessageDirection::In, 'kind' => MessageKind::Text,
        'body' => 'দাম কত?', 'created_at' => $at, 'updated_at' => $at,
    ])->save();

    return $c->refresh();
}

function bcPayload(?SavedReply $reply, array $audience = [], array $overrides = []): array
{
    return array_replace([
        'name' => 'Free delivery hour',
        'audience' => array_replace([
            'channels' => ['whatsapp', 'messenger'],
            'inbound_within_hours' => 23,
            'interests' => [],
            'bought_before' => 'any',
            'skip_recent_hours' => 24,
        ], $audience),
        'saved_reply_id' => $reply?->id,
        'offer_note' => null,
        'offer_valid_until' => null,
    ], $overrides);
}

function bcKey(): array
{
    return ['Idempotency-Key' => 'key-'.bin2hex(random_bytes(8))];
}

/** A draft through the API; with a test already sent to `$testChat` when given. */
function bcDraft(?SavedReply $reply, array $audience = [], ?Conversation $testChat = null): InboxBroadcast
{
    $id = test()->postJson(BROADCASTS, bcPayload($reply, $audience))->assertCreated()->json('id');
    if ($testChat !== null) {
        test()->postJson(BROADCASTS."/{$id}/test", ['conversation_id' => $testChat->id], bcKey())->assertOk();
    }

    return InboxBroadcast::query()->findOrFail($id);
}

/** Run every pushed chunk job (once each), then every pushed send job. */
function bcRunChunks(): void
{
    Queue::pushed(SendBroadcastChunk::class)->each(fn (SendBroadcastChunk $job) => app()->call([$job, 'handle']));
}

function bcSendAll(): void
{
    ConversationMessage::query()->where('meta->author', 'broadcast')->where('delivery_status', DeliveryStatus::Queued->value)->orderBy('id')->pluck('id')
        ->each(fn (int $id) => app()->call([new SendInboxMessage($id), 'handle']));
}

function bcRecipient(InboxBroadcast $b, Conversation $c): ?InboxBroadcastRecipient
{
    return InboxBroadcastRecipient::query()->where('broadcast_id', $b->id)->where('conversation_id', $c->id)->first();
}

function bcReach(array $audience = [], ?SavedReply $reply = null): Illuminate\Testing\TestResponse
{
    return test()->postJson(BROADCASTS.'/reach', ['audience' => bcPayload(null, $audience)['audience'], 'saved_reply_id' => $reply?->id]);
}

describe('the audience', function (): void {
    it('counts chats that wrote within the hours on the chosen channels, never live chat or the web form', function (): void {
        bcStaff();
        bcChat('Nusrat', 30);
        bcChat('Rafi', 5 * 60, InboxChannel::Messenger);
        bcChat('Old', 25 * 60);
        bcChat('Live', 10, InboxChannel::LiveChat);
        bcChat('Form', 10, InboxChannel::WebForm);

        bcReach()->assertOk()->assertJsonPath('count', 2);
        bcReach(['inbound_within_hours' => 1])->assertJsonPath('count', 1);
        bcReach(['channels' => ['messenger']])->assertJsonPath('count', 1);
        bcReach(['channels' => ['live_chat']])->assertUnprocessable();
        bcReach(['inbound_within_hours' => 24])->assertUnprocessable();
    });

    it('never reaches a chat older than 23 hours, even inside Meta’s 24', function (): void {
        bcStaff();
        bcChat('Nusrat', 22 * 60 + 50);
        bcReach()->assertJsonPath('count', 1);

        $this->travel(11)->minutes();
        bcReach()->assertJsonPath('count', 0);
    });

    it('filters by follow-up interest and by bought before', function (): void {
        bcStaff();
        $hot = bcChat('Hot', 60);
        $warm = bcChat('Warm', 60);
        $none = bcChat('None', 60);
        foreach ([[$hot, 'hot'], [$warm, 'warm']] as [$c, $t]) {
            InboxFollowUp::query()->create(['conversation_id' => $c->id, 'visit_started_at' => now()->subHours(2), 'inbound_at' => now()->subHour(), 'judged_at' => now(), 'temperature' => $t, 'status' => FollowUpStatus::Planned]);
        }
        bcReach(['interests' => ['hot']])->assertJsonPath('count', 1);
        bcReach(['interests' => ['hot', 'warm']])->assertJsonPath('count', 2);
        bcReach(['interests' => ['none']])->assertJsonPath('count', 1);
        bcReach(['interests' => []])->assertJsonPath('count', 3);

        $customer = Customer::factory()->create(['name' => 'Hot Buyer', 'phone' => '+8801712345678']);
        $hot->forceFill(['customer_id' => $customer->id])->save();
        Order::factory()->create(['customer_id' => $customer->id, 'status' => 'delivered']);
        $other = Customer::factory()->create(['name' => 'Pending', 'phone' => '+8801812345678']);
        $warm->forceFill(['customer_id' => $other->id])->save();
        Order::factory()->create(['customer_id' => $other->id, 'status' => 'pending']);

        bcReach(['bought_before' => 'yes'])->assertJsonPath('count', 1);
        bcReach(['bought_before' => 'no'])->assertJsonPath('count', 2);
        expect($none->id)->toBeInt();
    });

    it('always excludes not-a-customer chats, automation off / handed over / paused, and recent broadcasts — counted by reason', function (): void {
        bcStaff();
        bcChat('Ok', 60);
        bcChat('Supplier', 60, attributes: ['not_customer_at' => now()]);
        bcChat('Off', 60, attributes: ['ai_mode' => AiMode::Off]);
        bcChat('Handed', 60, attributes: ['ai_handed_over_at' => now()]);
        bcChat('Paused', 60, attributes: ['ai_paused_until' => now()->addHour()]);
        $recent = bcChat('Recent', 60);
        $other = InboxBroadcast::query()->create(['name' => 'Earlier', 'status' => BroadcastStatus::Sent, 'audience' => []]);
        InboxBroadcastRecipient::query()->create(['broadcast_id' => $other->id, 'conversation_id' => $recent->id, 'status' => BroadcastRecipientStatus::Sent, 'written_at' => now()->subHours(5), 'sent_at' => now()->subHours(5)]);

        bcReach()->assertJsonPath('count', 1)
            ->assertJsonPath('excluded.not_customer', 1)
            ->assertJsonPath('excluded.automation_off', 3)
            ->assertJsonPath('excluded.recently_broadcast', 1);
        bcReach(['skip_recent_hours' => 6])->assertJsonPath('count', 1);
        $this->travel(2)->hours();
        bcReach(['skip_recent_hours' => 6])->assertJsonPath('excluded.recently_broadcast', 0);
    });

    it('opts a chat out when the customer replies STOP, and leaves it out from then on', function (string $word): void {
        bcStaff();
        $c = bcChat('Nusrat', 30);
        bcChat('Rafi', 30);
        $message = app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(
            threadId: $c->external_thread_id,
            providerMessageId: 'wamid.'.bin2hex(random_bytes(6)),
            body: $word,
            sentAt: now(),
            contactName: 'Nusrat',
        ));
        expect($message)->not->toBeNull()
            ->and($c->refresh()->getAttribute('broadcasts_opted_out_at'))->not->toBeNull();

        bcReach()->assertJsonPath('count', 1)->assertJsonPath('excluded.opted_out', 1);
        expect(app(BroadcastAudience::class)->sendBlocker($c)?->value)->toBe('opted_out')
            ->and(RecordBroadcastOptOut::isStop('stop please, how much?'))->toBeFalse();
    })->with(['STOP', 'stop', 'Stop!', 'বন্ধ']);

    it('previews the reply filled in for the first recipient, on the server', function (): void {
        bcStaff();
        bcChat('Nusrat Jahan', 30);
        $reply = bcReply();

        bcReach([], $reply)->assertOk()
            ->assertJsonPath('sample.contact_name', 'Nusrat Jahan')
            ->assertJsonPath('preview.text', "আসসালামু আলাইকুম Nusrat! আজ ফ্রি ডেলিভারি।\n\nবন্ধ করতে STOP লিখুন")
            ->assertJsonPath('preview.ready', true);
    });
});

describe('drafts and the test', function (): void {
    it('saves a draft; a private or archived reply is refused', function (): void {
        $user = bcStaff();
        $reply = bcReply();
        $this->postJson(BROADCASTS, bcPayload($reply, [], ['offer_note' => 'Free delivery until 9 pm', 'offer_valid_until' => '2026-11-29 21:00']))
            ->assertCreated()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('saved_reply.shortcut', 'eid')
            ->assertJsonPath('offer_valid_until', '2026-11-29T15:00:00+00:00')
            ->assertJsonPath('can_send', true);

        $private = bcReply('mine', 'hi', ['owner_user_id' => $user->id]);
        $archived = bcReply('old', 'hi', ['archived_at' => now()]);
        $this->postJson(BROADCASTS, bcPayload($private))->assertUnprocessable();
        $this->postJson(BROADCASTS, bcPayload($archived))->assertUnprocessable();
    });

    it('will not send or schedule before a test landed', function (): void {
        bcStaff();
        $b = bcDraft(bcReply());

        $this->postJson(BROADCASTS."/{$b->id}/send", [], bcKey())->assertStatus(409)->assertJsonPath('type', 'https://smartjunior.com.bd/problems/conflict');
        $this->postJson(BROADCASTS."/{$b->id}/schedule", ['scheduled_at' => '2026-11-29 20:00'], bcKey())->assertStatus(409);
        $this->postJson(BROADCASTS."/{$b->id}/send")->assertStatus(400); // no Idempotency-Key
    });

    it('sends the test to one chat as an automatic message marked test, only inside its window', function (): void {
        bcStaff();
        $mine = bcChat('Shop phone', 20);
        $closed = bcChat('Yesterday', 25 * 60);
        $b = bcDraft(bcReply());

        $this->postJson(BROADCASTS."/{$b->id}/test", ['conversation_id' => $closed->id], bcKey())->assertStatus(409);
        $this->getJson(BROADCASTS.'/test-chats')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);

        $this->postJson(BROADCASTS."/{$b->id}/test", ['conversation_id' => $mine->id], bcKey())->assertOk()->assertJsonPath('status', 'draft');
        $msg = ConversationMessage::query()->where('conversation_id', $mine->id)->where('meta->author', 'broadcast')->sole();
        expect($msg->meta)->toMatchArray(['test' => true, 'broadcast_id' => $b->id, 'messaging_type' => 'UPDATE'])
            ->and($msg->body)->toBe("আসসালামু আলাইকুম Shop! আজ ফ্রি ডেলিভারি।\n\nবন্ধ করতে STOP লিখুন")
            ->and($msg->sender_user_id)->toBeNull()
            ->and($b->refresh()->tested_at)->not->toBeNull();
        Queue::assertPushed(SendInboxMessage::class, 1);
        expect(InboxBroadcastRecipient::query()->count())->toBe(0); // a test is not a recipient

        // Choosing a different reply clears the test.
        $this->putJson(BROADCASTS."/{$b->id}", bcPayload(bcReply('other', 'নতুন খেলনা এসেছে!')))->assertOk()->assertJsonPath('tested_at', null);
    });
});

describe('sending', function (): void {
    it('schedules in Dhaka time and the runner starts it then', function (): void {
        bcStaff();
        $mine = bcChat('Shop', 20);
        bcChat('Nusrat', 60);
        $b = bcDraft(bcReply(), [], $mine);

        $this->postJson(BROADCASTS."/{$b->id}/schedule", ['scheduled_at' => '2026-11-29 15:00'], bcKey())->assertUnprocessable(); // 09:00 UTC: past
        $this->postJson(BROADCASTS."/{$b->id}/schedule", ['scheduled_at' => '2026-11-29T18:30'], bcKey())
            ->assertOk()->assertJsonPath('status', 'scheduled')->assertJsonPath('scheduled_at', '2026-11-29T12:30:00+00:00');

        app(RunBroadcasts::class)->handle();
        expect($b->refresh()->status)->toBe(BroadcastStatus::Scheduled);

        $this->travelTo(Carbon::parse('2026-11-29 12:30:00'));
        expect(app(RunBroadcasts::class)->handle()['started'])->toBe(1)
            ->and($b->refresh()->status)->toBe(BroadcastStatus::Sending)
            ->and(InboxBroadcastRecipient::query()->where('broadcast_id', $b->id)->count())->toBe(2);
    });

    it('chunks the send at the configured rate and re-checks every recipient when its turn comes', function (): void {
        bcStaff();
        config(['inbox_broadcasts.per_second' => 2]);
        $mine = bcChat('Shop', 20);
        $chats = collect(['A', 'B', 'C', 'D'])->map(fn (string $n) => bcChat($n, 60))->all();
        $late = bcChat('Late', 22 * 60 + 58);
        $b = bcDraft(bcReply(), [], $mine);

        $this->postJson(BROADCASTS."/{$b->id}/send", [], bcKey())->assertOk()->assertJsonPath('status', 'sending')->assertJsonPath('stats.queued', 6);
        $pushed = Queue::pushed(SendBroadcastChunk::class);
        expect($pushed)->toHaveCount(3)
            ->and($pushed->map(fn ($j) => count($j->recipientIds))->all())->toBe([2, 2, 2]);

        // Between the start and the chunks: one chat is marked not a customer, and minutes pass.
        $chats[0]->forceFill(['not_customer_at' => now()])->save();
        $this->travel(3)->minutes();
        bcRunChunks();

        expect(bcRecipient($b, $chats[0])->skip_reason?->value)->toBe('not_customer')
            ->and(bcRecipient($b, $late)->skip_reason?->value)->toBe('window_closed')
            ->and(bcRecipient($b, $chats[1])->written_at)->not->toBeNull()
            ->and($b->refresh()->status)->toBe(BroadcastStatus::Sent);

        bcSendAll();
        $c1 = $chats[1]->refresh();
        expect(bcRecipient($b, $c1)->status)->toBe(BroadcastRecipientStatus::Sent)
            ->and($c1->last_message_direction)->toBe('out')
            ->and($c1->needs_human)->toBeFalse()
            ->and(FreeReplyGate::overHourlyLimit($c1))->toBeFalse();
        $this->getJson(BROADCASTS."/{$b->id}")->assertJsonPath('stats.sent', 4)
            ->assertJsonPath('stats.skipped_by_reason.not_customer', 1)
            ->assertJsonPath('stats.skipped_by_reason.window_closed', 1);
    });

    it('leaves Needs human as it is when a broadcast lands', function (): void {
        bcStaff();
        $mine = bcChat('Shop', 20);
        $waiting = bcChat('Waiting', 60, attributes: ['needs_human' => true]);
        $b = bcDraft(bcReply(), [], $mine);
        $this->postJson(BROADCASTS."/{$b->id}/send", [], bcKey())->assertOk();
        bcRunChunks();
        bcSendAll();
        expect($waiting->refresh()->needs_human)->toBeTrue()->and($waiting->last_message_preview)->toContain('ফ্রি ডেলিভারি');
    });

    it('skips a chat whose reply cannot be filled in', function (): void {
        bcStaff();
        $mine = bcChat('Shop', 20);
        $customer = Customer::factory()->create(['name' => 'Linked', 'phone' => '+8801712345679']);
        $linked = bcChat('Linked', 60, attributes: ['customer_id' => $customer->id]);
        Order::factory()->create(['customer_id' => $customer->id]);
        $unlinked = bcChat('Unlinked', 60);
        $reply = bcReply('order', 'আপনার অর্ডার {order_number} এর জন্য ফ্রি ডেলিভারি!');
        $b = InboxBroadcast::query()->create(['name' => 'x', 'audience' => bcPayload(null)['audience'], 'saved_reply_id' => $reply->id, 'tested_at' => now()]);
        expect($mine->id)->toBeInt();

        $this->postJson(BROADCASTS."/{$b->id}/send", [], bcKey())->assertOk();
        bcRunChunks();
        expect(bcRecipient($b, $unlinked)->skip_reason?->value)->toBe('reply_not_ready')
            ->and(bcRecipient($b, $linked)->written_at)->not->toBeNull();
    });

    it('is idempotent: the same key replays, a second start is refused', function (): void {
        bcStaff();
        $mine = bcChat('Shop', 20);
        bcChat('Nusrat', 60);
        $b = bcDraft(bcReply(), [], $mine);
        $key = bcKey();

        $first = $this->postJson(BROADCASTS."/{$b->id}/send", [], $key)->assertOk();
        $this->postJson(BROADCASTS."/{$b->id}/send", [], $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $first->json('id'));
        $this->postJson(BROADCASTS."/{$b->id}/send", [], bcKey())->assertStatus(409);
        expect(InboxBroadcastRecipient::query()->where('broadcast_id', $b->id)->count())->toBe(2);
        Queue::assertPushed(SendBroadcastChunk::class, 1);
    });

    it('cancels: the rest of the queue stops and queued messages are withdrawn', function (): void {
        bcStaff();
        config(['inbox_broadcasts.per_second' => 1]);
        $mine = bcChat('Shop', 20);
        $a = bcChat('A', 60);
        $c = bcChat('C', 90);
        $b = bcDraft(bcReply(), [], $mine);
        $this->postJson(BROADCASTS."/{$b->id}/send", [], bcKey())->assertOk();

        // The first chunk wrote its message; then the owner cancels.
        $first = Queue::pushed(SendBroadcastChunk::class)->first();
        app()->call([$first, 'handle']);
        $this->postJson(BROADCASTS."/{$b->id}/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        bcRunChunks();
        bcSendAll();

        $rows = InboxBroadcastRecipient::query()->where('broadcast_id', $b->id)->get();
        expect($rows->every(fn ($r) => $r->status === BroadcastRecipientStatus::Skipped && $r->skip_reason?->value === 'cancelled'))->toBeTrue()
            ->and(ConversationMessage::query()->where('meta->author', 'broadcast')->where('meta->test', false)->count())->toBe(0);
        $this->postJson(BROADCASTS."/{$b->id}/cancel")->assertStatus(409);
        expect([$a->id, $c->id])->toHaveCount(2);
    });

    it('cancels a scheduled broadcast before it starts', function (): void {
        bcStaff();
        $mine = bcChat('Shop', 20);
        $b = bcDraft(bcReply(), [], $mine);
        $this->postJson(BROADCASTS."/{$b->id}/schedule", ['scheduled_at' => '2026-11-29 20:00'], bcKey())->assertOk();
        $this->postJson(BROADCASTS."/{$b->id}/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->travel(1)->days();
        app(RunBroadcasts::class)->handle();
        expect(InboxBroadcastRecipient::query()->count())->toBe(0);
    });

    it('withdraws a queued message when the window closed before its turn', function (): void {
        bcStaff();
        $mine = bcChat('Shop', 20);
        $x = bcChat('X', 60);
        $b = bcDraft(bcReply(), [], $mine);
        $this->postJson(BROADCASTS."/{$b->id}/send", [], bcKey())->assertOk();
        bcRunChunks();

        $this->travel(23)->hours();
        bcSendAll();
        expect(bcRecipient($b, $x)->status)->toBe(BroadcastRecipientStatus::Skipped)
            ->and(bcRecipient($b, $x)->skip_reason?->value)->toBe('window_closed')
            ->and(ConversationMessage::query()->where('conversation_id', $x->id)->where('meta->author', 'broadcast')->count())->toBe(0);
    });

    it('stamps replied within 24 h and ordered within 7 days, shown in the list', function (): void {
        bcStaff();
        $mine = bcChat('Shop', 20);
        $customer = Customer::factory()->create(['name' => 'Buyer', 'phone' => '+8801712345670']);
        $buyer = bcChat('Buyer', 60, attributes: ['customer_id' => $customer->id]);
        $quiet = bcChat('Quiet', 60);
        $b = bcDraft(bcReply(), [], $mine);
        $this->postJson(BROADCASTS."/{$b->id}/send", [], bcKey())->assertOk();
        bcRunChunks();
        bcSendAll();

        $this->travel(2)->hours();
        ConversationMessage::query()->create(['conversation_id' => $buyer->id, 'channel' => InboxChannel::WhatsApp, 'direction' => MessageDirection::In, 'kind' => MessageKind::Text, 'body' => 'নিবো', 'created_at' => now()]);
        Order::factory()->create(['customer_id' => $customer->id, 'created_at' => now()]);
        app(RunBroadcasts::class)->handle();

        $this->getJson(BROADCASTS.'?filter[status]=sent')->assertOk()
            ->assertJsonPath('data.0.id', $b->id)
            ->assertJsonPath('data.0.stats.sent', 3)
            ->assertJsonPath('data.0.stats.replied', 1)
            ->assertJsonPath('data.0.stats.ordered', 1);
        $this->getJson(BROADCASTS.'?filter[status]=drafts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(BROADCASTS.'?filter[status]=nope')->assertStatus(400);
        expect($quiet->id)->toBeInt();
    });

    it('shows a broadcast message in the thread with its name', function (): void {
        bcStaff();
        $mine = bcChat('Shop', 20);
        bcDraft(bcReply(), [], $mine);
        $msg = ConversationMessage::query()->where('meta->author', 'broadcast')->sole();
        $data = (new InboxMessageResource($msg))->toArray(request());
        expect($data['author'])->toBe('broadcast')
            ->and($data['broadcast'])->toBe(['id' => $msg->meta['broadcast_id'], 'name' => 'Free delivery hour', 'test' => true]);
    });
});

it('is scheduled every minute', function (): void {
    $events = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains((string) $e->command, 'toymart:inbox:broadcasts'));
    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('* * * * *');
    $this->artisan('toymart:inbox:broadcasts')->assertSuccessful();
});

describe('role matrix', function (): void {
    it('reads with inbox.view', function (): void {
        $b = InboxBroadcast::query()->create(['name' => 'x', 'audience' => []]);
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(BROADCASTS));
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(BROADCASTS."/{$b->id}"));
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(BROADCASTS.'/test-chats'));
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->postJson(BROADCASTS.'/reach', ['audience' => bcPayload(null)['audience']]));
    });

    it('writes, tests, sends, schedules and cancels with marketing.send_campaigns AND inbox.reply', function (Role $role): void {
        $allowed = RoleMatrix::allows($role, Permission::MarketingSendCampaigns) && RoleMatrix::allows($role, Permission::InboxReply);
        $reply = bcReply('r'.$role->value);
        $chat = bcChat('Shop', 20);
        $draft = fn () => InboxBroadcast::query()->create(['name' => 'x', 'audience' => bcPayload(null)['audience'], 'saved_reply_id' => $reply->id]);
        $tested = fn () => InboxBroadcast::query()->create(['name' => 'x', 'audience' => bcPayload(null)['audience'], 'saved_reply_id' => $reply->id, 'tested_at' => now()]);
        $scheduled = fn () => InboxBroadcast::query()->create(['name' => 'x', 'status' => BroadcastStatus::Scheduled, 'scheduled_at' => now()->addHour(), 'audience' => [], 'saved_reply_id' => $reply->id, 'tested_at' => now()]);

        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson(BROADCASTS, bcPayload($reply)), 201);
        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->putJson(BROADCASTS.'/'.$draft()->id, bcPayload($reply)));
        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson(BROADCASTS.'/'.$draft()->id.'/test', ['conversation_id' => $chat->id], bcKey()));
        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson(BROADCASTS.'/'.$tested()->id.'/send', [], bcKey()));
        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson(BROADCASTS.'/'.$tested()->id.'/schedule', ['scheduled_at' => '2026-11-30 10:00'], bcKey()));
        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson(BROADCASTS.'/'.$scheduled()->id.'/cancel'));
    })->with(array_map(static fn (Role $r): array => [$r], array_combine(Role::values(), Role::cases())));
});
