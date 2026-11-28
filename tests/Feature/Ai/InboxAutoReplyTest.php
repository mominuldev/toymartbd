<?php

declare(strict_types=1);

use App\Domain\Ai\Exceptions\AiException;
use App\Domain\Ai\Inbox\AutoReply\AutoReplyToConversation;
use App\Domain\Ai\Services\AiDrivers;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Actions\SendReply;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\KnowledgeEntry;
use App\Domain\Inbox\Services\AutoReplySettings;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Content\Blog\BlogKit;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Inbox AI auto-reply, stage 1 (docs/_design/09-inbox-ai-auto-reply.md). The AI answers after a
 * debounce, shows "typing…" and sends after a typing pause — never instantly — with no AI label.
 * It hands over to a person when unsure, and pauses when staff reply.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    InboxFixtures::configure();
    $this->fake = AiDrivers::fake();
    Setting::put('ai.key.anthropic', 'sk-ant-test-0000000000000000', SettingGroup::Ai, true);
    autoReplyOn();
});

function autoReplyOn(array $overrides = []): void
{
    app(AutoReplySettings::class)->save(array_replace_recursive(AutoReplySettings::DEFAULTS, ['enabled' => true], $overrides), null);
}

/** A WhatsApp thread whose customer just wrote `$text`; returns the conversation and that message. */
function autoReplyThread(string $text = 'Do you deliver to Sylhet?', InboxChannel $channel = InboxChannel::WhatsApp): array
{
    $message = app(IngestInboundMessage::class)->handle($channel, new InboundMessage(
        threadId: '8801'.random_int(100_000_000, 999_999_999),
        providerMessageId: 'wamid.'.bin2hex(random_bytes(6)),
        body: $text,
        sentAt: now(),
        contactName: 'Nusrat Jahan',
    ));
    assert($message instanceof ConversationMessage);

    return [$message->conversation()->firstOrFail(), $message];
}

function runAutoReply(ConversationMessage $message): void
{
    app()->call([new AutoReplyToConversation($message->conversation_id, $message->id), 'handle']);
}

function aiMessages(Conversation $c): Illuminate\Support\Collection
{
    return ConversationMessage::query()->where('conversation_id', $c->id)->where('meta->author', 'ai')->get();
}

it('queues the answer after a debounce when a customer writes', function (): void {
    [$c, $m] = autoReplyThread();

    Queue::assertPushed(AutoReplyToConversation::class, fn (AutoReplyToConversation $job): bool => $job->messageId === $m->id && $job->delay !== null);
});

it('never asks the AI while auto-reply is off, or off for the channel', function (): void {
    // The job is still queued (it also records unanswered questions, F4) but stops before the AI.
    autoReplyOn(['enabled' => false]);
    [$a, $m1] = autoReplyThread();
    runAutoReply($m1);
    autoReplyOn(['channels' => ['whatsapp' => false]]);
    [$b, $m2] = autoReplyThread();
    runAutoReply($m2);

    expect($this->fake->sent)->toBe([])
        ->and(aiMessages($a))->toHaveCount(0)
        ->and(aiMessages($b))->toHaveCount(0);
});

it('replies after a typing pause, with no AI label, and shows typing first', function (): void {
    [$c, $m] = autoReplyThread();
    $this->fake->respond(['reply' => 'Yes, we deliver all over Bangladesh, Sylhet included.', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);

    runAutoReply($m);

    $ai = aiMessages($c)->sole();
    expect($ai->body)->toBe('Yes, we deliver all over Bangladesh, Sylhet included.')
        ->and($ai->delivery_status)->toBe(DeliveryStatus::Queued)
        ->and($ai->sender_user_id)->toBeNull()
        ->and($ai->meta['ai_for'])->toBe($m->id)
        ->and($ai->meta['confidence'])->toBe(90);
    // Never instant: the send waits a human-looking typing time.
    Queue::assertPushed(SendInboxMessage::class, function (SendInboxMessage $job) use ($ai): bool {
        $seconds = $job->delay instanceof DateTimeInterface ? now()->diffInSeconds($job->delay) : 0;

        return $job->messageId === $ai->id && $seconds >= 3;
    });

    // The prompt never asks the model to pretend to be human, and forbids an AI label.
    $prompt = $this->fake->sent[0]['prompt']->system;
    expect($prompt)->toContain('Never claim to be a human')->toContain('Do not mention AI');

    // Sending it: an ordinary message on the channel, and the thread no longer needs a human.
    app()->call([new SendInboxMessage($ai->id), 'handle']);
    expect($ai->refresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($c->refresh()->needs_human)->toBeFalse()
        ->and($c->last_message_direction)->toBe('out');
});

it('typing time grows with the reply but stays within the bounds', function (): void {
    expect(AutoReplyToConversation::typingSeconds('Hi'))->toBeGreaterThanOrEqual(4)->toBeLessThanOrEqual(15)
        ->and(AutoReplyToConversation::typingSeconds(str_repeat('a', 2000)))->toBe(15);
});

it('answers a burst once: an older message is superseded by a newer one', function (): void {
    [$c, $first] = autoReplyThread('hi');
    $second = app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(
        threadId: $c->external_thread_id, providerMessageId: 'wamid.second', body: 'price of the gym mat?', sentAt: now(),
    ));

    runAutoReply($first);
    expect(aiMessages($c))->toHaveCount(0)->and($this->fake->sent)->toBeEmpty();

    $this->fake->respond(['reply' => 'Hello! Let me share the details.', 'handover' => false, 'reason' => 'none', 'confidence' => 88]);
    runAutoReply($second);
    expect(aiMessages($c))->toHaveCount(1);
});

it('is idempotent: running the same job twice queues one reply', function (): void {
    [$c, $m] = autoReplyThread();
    $answer = ['reply' => 'Yes, we deliver to Sylhet.', 'handover' => false, 'reason' => 'none', 'confidence' => 90];
    $this->fake->respond($answer, $answer);

    runAutoReply($m);
    runAutoReply($m);

    expect(aiMessages($c))->toHaveCount(1);
});

it('hands over when the customer asks for a person, with a holding line in their language', function (): void {
    [$c, $m] = autoReplyThread('আমি একজন মানুষের সাথে কথা বলতে চাই');
    $this->fake->respond(['reply' => '', 'handover' => true, 'reason' => 'asks_for_person', 'confidence' => 95]);

    runAutoReply($m);

    $c->refresh();
    expect($c->ai_handed_over_at)->not->toBeNull()
        ->and($c->ai_handover_reason)->toBe('asks_for_person')
        ->and($c->needs_human)->toBeTrue();
    $line = ConversationMessage::query()->where('conversation_id', $c->id)->where('system_event', SystemEvent::AiHandedOver->value)->sole();
    expect($line->meta['reason'])->toBe('asks_for_person');
    $holding = aiMessages($c)->sole();
    expect($holding->meta['holding'])->toBeTrue()->and($holding->body)->toBe(__('ai_inbox.holding', [], 'bn'));

    // Handed over: the next customer message is not answered.
    $next = app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(threadId: $c->external_thread_id, providerMessageId: 'wamid.next', body: 'hello?', sentAt: now()));
    runAutoReply($next);
    expect(aiMessages($c))->toHaveCount(1);
});

it('says when the team is back in the holding line outside office hours', function (): void {
    autoReplyOn(['office_hours' => ['open' => '10:00', 'close' => '20:00']]);
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-11-28 23:30', 'Asia/Dhaka'));
    [$c, $m] = autoReplyThread('I want to talk to someone');
    $this->fake->respond(['reply' => '', 'handover' => true, 'reason' => 'asks_for_person', 'confidence' => 95]);

    runAutoReply($m);

    expect(aiMessages($c)->sole()->body)->toBe('Thank you! Our team is away right now and will reply tomorrow at 10:00 am.');
});

it('knows office hours, including hours past midnight', function (): void {
    $settings = app(AutoReplySettings::class);
    $at = fn (string $t) => Carbon\CarbonImmutable::parse('2026-11-28 '.$t, 'Asia/Dhaka');

    expect($settings->nextOpening($at('12:00')))->toBeNull();
    autoReplyOn(['office_hours' => ['open' => '10:00', 'close' => '20:00']]);
    expect($settings->nextOpening($at('12:00')))->toBeNull()
        ->and($settings->nextOpening($at('08:15'))?->format('Y-m-d H:i'))->toBe('2026-11-28 10:00')
        ->and($settings->nextOpening($at('21:00'))?->format('Y-m-d H:i'))->toBe('2026-11-29 10:00');
    autoReplyOn(['office_hours' => ['open' => '18:00', 'close' => '02:00']]);
    expect($settings->nextOpening($at('01:00')))->toBeNull()
        ->and($settings->nextOpening($at('03:00'))?->format('H:i'))->toBe('18:00');
});

it('hands over when confidence is below the threshold', function (): void {
    [$c, $m] = autoReplyThread('Can you gift-wrap and deliver tomorrow at 5 pm?');
    $this->fake->respond(['reply' => 'Sure!', 'handover' => false, 'reason' => 'none', 'confidence' => 60]);

    runAutoReply($m);

    expect($c->refresh()->ai_handover_reason)->toBe('unsure');
});

it('hands over when the reply quotes a figure that is not in the facts, twice', function (): void {
    [$c, $m] = autoReplyThread('How much is delivery to Sylhet?');
    $bad = ['reply' => 'Delivery to Sylhet is ৳130.', 'handover' => false, 'reason' => 'none', 'confidence' => 90];
    $this->fake->respond($bad, $bad);

    runAutoReply($m);

    expect($c->refresh()->ai_handover_reason)->toBe('figure_guard')
        ->and(aiMessages($c)->sole()->meta['holding'])->toBeTrue();
});

it('may quote a figure the owner wrote in the custom instructions', function (): void {
    autoReplyOn(['custom_instructions' => 'Delivery outside Dhaka costs 130 taka.']);
    [$c, $m] = autoReplyThread('How much is delivery to Sylhet?');
    $this->fake->respond(['reply' => 'Delivery to Sylhet is 130 taka.', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);

    runAutoReply($m);

    expect(aiMessages($c)->sole()->meta['holding'])->toBeFalse();
});

it('gives the AI matching products with price, stock and link, and our delivery rates for the named district', function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    BlogKit::stockedProduct('baby-activity-gym-mat', 4, '1250.00');
    BlogKit::stockedProduct('wooden-puzzle-box', 0, '480.00');
    [$c, $m] = autoReplyThread('Gym mat price? Delivery to Sylhet?');
    $this->fake->respond(['reply' => 'The gym mat is ৳1,250 and in stock.', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);

    runAutoReply($m);

    $user = $this->fake->sent[0]['prompt']->user;
    expect($user)->toContain('Baby-activity-gym-mat')->toContain('৳1,250')->toContain('in stock')->toContain('/products/baby-activity-gym-mat')
        ->not->toContain('Wooden-puzzle-box')
        ->toContain('"customer_district"')->toContain('Sylhet')->toContain('outside Dhaka');
    // The quoted price is a fact, so FigureGuard lets the reply through.
    expect(aiMessages($c)->sole()->body)->toBe('The gym mat is ৳1,250 and in stock.');
});

it('leaves out a switched-off skill and follows the tone and language settings', function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    BlogKit::stockedProduct('baby-activity-gym-mat', 4, '1250.00');
    autoReplyOn(['skills' => ['products' => false, 'delivery' => true, 'orders' => true, 'returns' => true], 'tone' => 'formal', 'language' => 'en']);
    [$c, $m] = autoReplyThread('জিম ম্যাটের দাম কত? gym mat');
    $this->fake->respond(['reply' => '', 'handover' => true, 'reason' => 'other', 'confidence' => 90]);

    runAutoReply($m);

    $prompt = $this->fake->sent[0]['prompt'];
    expect($prompt->user)->toContain('"products": []')->not->toContain('baby-activity-gym-mat')
        ->and($prompt->system)->toContain('You do not answer questions about products, stock or prices')
        ->toContain('Always reply in simple English')->toContain('formal');
    // The holding line follows the language setting too.
    expect(aiMessages($c)->sole()->body)->toBe(__('ai_inbox.holding', [], 'en'));
});

it('answers from the matching knowledge-base articles and may quote their figures', function (): void {
    KnowledgeEntry::query()->create(['title' => 'Gift wrapping', 'keywords' => 'gift wrap, উপহার, র‍্যাপিং', 'body' => 'We gift-wrap any order for 50 taka, with a handwritten card.']);
    KnowledgeEntry::query()->create(['title' => 'Exchange policy', 'keywords' => 'exchange, বদল', 'body' => 'Unused toys can be exchanged within 7 days.']);
    KnowledgeEntry::query()->create(['title' => 'Gift wrapping (old)', 'body' => 'We charge 80 taka for gift wrap.', 'is_active' => false]);
    [$c, $m] = autoReplyThread('Can you gift wrap my order?');
    $this->fake->respond(['reply' => 'Yes! Gift wrapping is 50 taka, with a handwritten card.', 'handover' => false, 'reason' => 'none', 'confidence' => 92]);

    runAutoReply($m);

    $prompt = $this->fake->sent[0]['prompt'];
    expect($prompt->user)->toContain('"title": "Gift wrapping"')->toContain('50 taka')
        ->not->toContain('Exchange policy')->not->toContain('80 taka')
        ->and($prompt->system)->toContain('`knowledge` holds the shop');
    // 50 is in an article, so FigureGuard lets it through.
    expect(aiMessages($c)->sole()->body)->toBe('Yes! Gift wrapping is 50 taka, with a handwritten card.');
});

it('matches a Bangla knowledge keyword with a suffix', function (): void {
    KnowledgeEntry::query()->create(['title' => 'Exchange policy', 'keywords' => 'exchange, বদল', 'body' => 'Unused toys can be exchanged within 7 days.']);
    [, $m] = autoReplyThread('খেলনাটা বদলাতে চাই');
    $this->fake->respond(['reply' => '', 'handover' => true, 'reason' => 'refund_return_payment', 'confidence' => 90]);

    runAutoReply($m);

    expect($this->fake->sent[0]['prompt']->user)->toContain('Exchange policy');
});

it('finds a Bangla district with a suffix, and never guesses an unknown place', function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    [, $m] = autoReplyThread('সিলেটে ডেলিভারি চার্জ কত?');
    $this->fake->respond(['reply' => '', 'handover' => true, 'reason' => 'unsure', 'confidence' => 40]);
    runAutoReply($m);
    expect($this->fake->sent[0]['prompt']->user)->toContain('"name": "Sylhet"');

    [, $m2] = autoReplyThread('Delivery to Gotham city?');
    $this->fake->respond(['reply' => '', 'handover' => true, 'reason' => 'unsure', 'confidence' => 40]);
    runAutoReply($m2);
    expect($this->fake->sent[1]['prompt']->user)->toContain('"customer_district": null');
});

it('hands over on a photo or voice note, and on a provider error', function (): void {
    $msg = app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(
        threadId: '8801999000111', providerMessageId: 'wamid.img', body: null, sentAt: now(), unsupportedType: 'image',
    ));
    runAutoReply($msg);
    expect($msg->conversation()->firstOrFail()->ai_handover_reason)->toBe('attachment');

    [$c, $m] = autoReplyThread();
    $this->fake->respond(new AiException(AiException::PROVIDER, 'down'));
    runAutoReply($m);
    expect($c->refresh()->ai_handover_reason)->toBe('provider_error');
});

it('stays silent without a provider or past the spending cap — staff see Needs human', function (): void {
    Setting::query()->where('key', 'ai.key.anthropic')->delete();
    [$c, $m] = autoReplyThread();

    runAutoReply($m);

    expect(aiMessages($c))->toHaveCount(0)->and($c->refresh()->ai_handed_over_at)->toBeNull()->and($c->needs_human)->toBeTrue();
});

it('never answers outside the 24-hour window or with the human-agent tag', function (): void {
    config(['inbox.messenger.human_agent' => true]);
    [$c, $m] = autoReplyThread('hello', InboxChannel::Messenger);
    $c->update(['last_inbound_at' => now()->subHours(30)]);

    runAutoReply($m);

    expect(aiMessages($c))->toHaveCount(0)->and($this->fake->sent)->toBeEmpty();
});

it('stops at the hourly loop guard and hands over', function (): void {
    [$c, $m] = autoReplyThread();
    for ($i = 0; $i < 20; $i++) {
        ConversationMessage::query()->create([
            'conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => MessageDirection::Out, 'kind' => MessageKind::Text,
            'body' => 'reply '.$i, 'meta' => ['author' => 'ai', 'ai_for' => 0], 'delivery_status' => DeliveryStatus::Sent,
        ]);
    }

    runAutoReply($m);

    expect($c->refresh()->ai_handover_reason)->toBe('loop_guard')->and($this->fake->sent)->toBeEmpty();
});

it('a staff reply pauses the AI for resume_hours and withdraws a queued AI reply', function (): void {
    (new RolesAndPermissionsSeeder)->run();
    $staff = User::factory()->withRole(Role::SuperAdmin)->create();
    [$c, $m] = autoReplyThread();
    $this->fake->respond(['reply' => 'Yes, we deliver to Sylhet.', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);
    runAutoReply($m);
    $ai = aiMessages($c)->sole();

    app(SendReply::class)->handle($c, $staff, 'Hi Nusrat, yes — 2 to 3 days.');

    $c->refresh();
    expect($c->ai_paused_until?->diffInHours(now(), true))->toBeGreaterThan(11.9)
        ->and(ConversationMessage::query()->where('conversation_id', $c->id)->where('system_event', SystemEvent::AiPaused->value)->exists())->toBeTrue();

    // The AI's queued reply is withdrawn when its turn comes — it never reaches the customer.
    app()->call([new SendInboxMessage($ai->id), 'handle']);
    expect(ConversationMessage::query()->find($ai->id))->toBeNull();

    // Paused: the customer's next message is not answered.
    $next = app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(threadId: $c->external_thread_id, providerMessageId: 'wamid.n2', body: 'ok thanks', sentAt: now()));
    runAutoReply($next);
    expect(aiMessages($c))->toHaveCount(0);
});

it('withdraws a queued AI reply when the customer writes again before it goes', function (): void {
    [$c, $m] = autoReplyThread();
    $this->fake->respond(['reply' => 'Yes, we deliver to Sylhet.', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);
    runAutoReply($m);
    $ai = aiMessages($c)->sole();
    app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(threadId: $c->external_thread_id, providerMessageId: 'wamid.more', body: 'and to Bogura?', sentAt: now()));

    app()->call([new SendInboxMessage($ai->id), 'handle']);

    expect(ConversationMessage::query()->find($ai->id))->toBeNull();
});

it('shows typing to the customer on Messenger before answering', function (): void {
    config(['inbox.messenger.driver' => 'messenger', 'inbox.messenger.page_id' => '1234567890', 'inbox.messenger.page_access_token' => 'EAAG-test']);
    Http::fake(['graph.facebook.com/*' => Http::response(['recipient_id' => 'x'])]);
    [$c, $m] = autoReplyThread('hello', InboxChannel::Messenger);
    $this->fake->respond(['reply' => 'Hello! How can we help?', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);

    runAutoReply($m);

    Http::assertSent(fn ($r): bool => ($r->data()['sender_action'] ?? null) === 'typing_on' && $r->data()['recipient']['id'] === $c->external_thread_id);
    Http::assertSent(fn ($r): bool => ($r->data()['sender_action'] ?? null) === 'mark_seen');
});

it('shows read + typing on WhatsApp with the customer message id', function (): void {
    config(['inbox.whatsapp.driver' => 'cloud', 'inbox.whatsapp.phone_number_id' => '555', 'inbox.whatsapp.access_token' => 'EAAG-wa']);
    Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);
    [$c, $m] = autoReplyThread();
    $this->fake->respond(['reply' => 'Yes, we deliver to Sylhet.', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);

    runAutoReply($m);

    Http::assertSent(fn ($r): bool => ($r->data()['typing_indicator']['type'] ?? null) === 'text' && $r->data()['message_id'] === $m->provider_message_id && $r->data()['status'] === 'read');
});

describe('per-chat controls', function (): void {
    beforeEach(function (): void {
        (new RolesAndPermissionsSeeder)->run();
        $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web');
    });

    it('turns the AI off and on for one chat, and shows its state', function (): void {
        [$c] = autoReplyThread();

        $json = $this->postJson("/api/v1/admin/inbox/conversations/{$c->id}/ai", ['mode' => 'off'])->assertOk()->json();
        expect($json['ai']['state'])->toBe('off')->and($c->refresh()->ai_mode)->toBe(AiMode::Off);

        $json = $this->postJson("/api/v1/admin/inbox/conversations/{$c->id}/ai", ['mode' => 'auto'])->assertOk()->json();
        expect($json['ai']['state'])->toBe('active');
        $this->postJson("/api/v1/admin/inbox/conversations/{$c->id}/ai", ['mode' => 'maybe'])->assertUnprocessable();
    });

    it('takes over and hands back; handing back answers the waiting customer', function (): void {
        [$c] = autoReplyThread();
        Queue::fake();

        $this->postJson("/api/v1/admin/inbox/conversations/{$c->id}/ai/take-over")->assertOk()->assertJsonPath('ai.state', 'handed_over')->assertJsonPath('ai.handover_reason', 'taken_over');
        $this->postJson("/api/v1/admin/inbox/conversations/{$c->id}/ai/hand-back")->assertOk()->assertJsonPath('ai.state', 'active');

        Queue::assertPushed(AutoReplyToConversation::class);
    });

    it('labels AI messages for staff and reports typing while one is queued', function (): void {
        [$c, $m] = autoReplyThread();
        $this->fake->respond(['reply' => 'Yes, we deliver to Sylhet.', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);
        runAutoReply($m);

        $this->getJson("/api/v1/admin/inbox/conversations/{$c->id}")->assertOk()->assertJsonPath('ai.typing', true);
        $rows = $this->getJson("/api/v1/admin/inbox/conversations/{$c->id}/messages")->assertOk()->json('data');
        expect($rows[0]['author'])->toBe('ai')->and($rows[0]['ai']['confidence'])->toBe(90)->and($rows[1]['author'])->toBe('customer');
    });

    it('reports the 7-day stats: chats, AI vs human median first reply, handovers', function (): void {
        [$c, $m] = autoReplyThread();
        $m->forceFill(['created_at' => now()->subMinutes(30)])->save();
        ConversationMessage::query()->create([
            'conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => MessageDirection::Out, 'kind' => MessageKind::Text, 'body' => 'Yes!',
            'meta' => ['author' => 'ai', 'ai_for' => $m->id, 'holding' => false], 'delivery_status' => DeliveryStatus::Sent, 'sent_at' => now()->subMinutes(30)->addSeconds(12),
        ]);
        [$c2, $m2] = autoReplyThread('hello?');
        $m2->forceFill(['created_at' => now()->subMinutes(20)])->save();
        $staff = User::query()->firstOrFail();
        ConversationMessage::query()->create([
            'conversation_id' => $c2->id, 'channel' => $c2->channel, 'direction' => MessageDirection::Out, 'kind' => MessageKind::Text, 'body' => 'Hi!',
            'sender_user_id' => $staff->id, 'delivery_status' => DeliveryStatus::Sent,
        ])->forceFill(['created_at' => now()->subMinutes(6)])->save();

        $this->getJson('/api/v1/admin/settings/inbox-auto-reply')->assertOk()
            ->assertJsonPath('stats.conversations', 2)
            ->assertJsonPath('stats.replied', 1)
            ->assertJsonPath('stats.median_first_reply_seconds.ai', 12)
            ->assertJsonPath('stats.median_first_reply_seconds.humans', 840);
    });

    it('reads and saves the auto-reply settings', function (): void {
        $this->getJson('/api/v1/admin/settings/inbox-auto-reply')->assertOk()->assertJsonPath('enabled', true)->assertJsonPath('provider_connected', true)
            ->assertJsonPath('skills.products', true)->assertJsonPath('tone', 'friendly')->assertJsonPath('stats.median_first_reply_seconds.ai', null)
            ->assertJsonPath('sources.rate_card', null);

        $this->putJson('/api/v1/admin/settings/inbox-auto-reply', [
            'enabled' => true, 'channels' => ['whatsapp' => true, 'messenger' => false], 'skills' => ['orders' => true, 'delivery' => true, 'products' => true, 'returns' => true], 'tone' => 'friendly', 'language' => 'customer', 'resume_hours' => 6, 'confidence' => 80,
            'order_facts' => false, 'office_hours' => ['open' => '10:00', 'close' => '20:00'], 'custom_instructions' => 'ঢাকার ভিতরে ডেলিভারি ৬০ টাকা।',
        ])->assertOk()->assertJsonPath('resume_hours', 6)->assertJsonPath('tone', 'friendly')->assertJsonPath('channels.messenger', false)->assertJsonPath('office_hours.open', '10:00');

        $this->putJson('/api/v1/admin/settings/inbox-auto-reply', [
            'enabled' => true, 'channels' => ['whatsapp' => true, 'messenger' => true], 'skills' => ['orders' => true, 'delivery' => true, 'products' => true, 'returns' => true], 'tone' => 'friendly', 'language' => 'customer', 'resume_hours' => 100, 'confidence' => 80,
            'order_facts' => false, 'office_hours' => null, 'custom_instructions' => null,
        ])->assertUnprocessable();
        $this->putJson('/api/v1/admin/settings/inbox-auto-reply', [
            'enabled' => true, 'channels' => ['whatsapp' => true, 'messenger' => true], 'skills' => ['orders' => true, 'delivery' => true, 'products' => true, 'returns' => true], 'tone' => 'friendly', 'language' => 'customer', 'resume_hours' => 12, 'confidence' => 80,
            'order_facts' => false, 'office_hours' => ['open' => '25:00', 'close' => '20:00'], 'custom_instructions' => null,
        ])->assertUnprocessable()->assertJsonPath('errors.0.field', 'office_hours.open');
    });
});

describe('test console', function (): void {
    beforeEach(function (): void {
        (new RolesAndPermissionsSeeder)->run();
        $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web');
    });

    it('answers a typed message as a dry run: nothing is stored or sent, and it says what it used', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        BlogKit::stockedProduct('baby-activity-gym-mat', 4, '1250.00');
        autoReplyOn(['enabled' => false, 'custom_instructions' => 'We take bKash and cash on delivery.']);
        $this->fake->respond(['reply' => 'জি, জিম ম্যাট ৳1,250, স্টকে আছে।', 'handover' => false, 'reason' => 'none', 'confidence' => 92]);
        $messages = ConversationMessage::query()->count();

        $json = $this->postJson('/api/v1/admin/settings/inbox-auto-reply/test', ['message' => 'gym mat er dam koto? Sylhet e delivery?'])->assertOk()->json();

        expect($json['reply'])->toBe('জি, জিম ম্যাট ৳1,250, স্টকে আছে।')
            ->and($json['handover_reason'])->toBeNull()
            ->and($json['confidence'])->toBe(92)
            ->and($json['used'])->toContain('Baby-activity-gym-mat · ৳1,250 · in stock')
            ->and(implode("\n", $json['used']))->toContain('Sylhet → outside Dhaka')->toContain('Your custom instructions');
        expect(ConversationMessage::query()->count())->toBe($messages);
        Queue::assertNotPushed(SendInboxMessage::class);
    });

    it('shows a handover as a handover', function (): void {
        $this->fake->respond(['reply' => '', 'handover' => true, 'reason' => 'refund_return_payment', 'confidence' => 90]);

        $this->postJson('/api/v1/admin/settings/inbox-auto-reply/test', ['message' => 'I want my money back'])
            ->assertOk()->assertJsonPath('reply', null)->assertJsonPath('handover_reason', 'refund_return_payment');
        $this->postJson('/api/v1/admin/settings/inbox-auto-reply/test', ['message' => ''])->assertUnprocessable();
    });
});

describe('knowledge base', function (): void {
    beforeEach(function (): void {
        (new RolesAndPermissionsSeeder)->run();
        $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web');
    });

    it('adds, lists, edits and removes articles, and counts the active ones as a source', function (): void {
        $id = $this->postJson('/api/v1/admin/settings/inbox-auto-reply/knowledge', [
            'title' => 'ডেলিভারি কত দিনে?', 'keywords' => 'delivery time, কত দিন', 'body' => 'ঢাকায় 1-2 দিন, ঢাকার বাইরে 3-5 দিন।', 'is_active' => true,
        ])->assertCreated()->assertJsonPath('title', 'ডেলিভারি কত দিনে?')->json('id');

        $this->getJson('/api/v1/admin/settings/inbox-auto-reply/knowledge')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/settings/inbox-auto-reply')->assertJsonPath('sources.knowledge', 1);

        $this->putJson("/api/v1/admin/settings/inbox-auto-reply/knowledge/{$id}", ['title' => 'Delivery time', 'keywords' => null, 'body' => 'Dhaka 1-2 days.', 'is_active' => false])
            ->assertOk()->assertJsonPath('is_active', false)->assertJsonPath('keywords', null);
        $this->getJson('/api/v1/admin/settings/inbox-auto-reply')->assertJsonPath('sources.knowledge', 0);

        $this->deleteJson("/api/v1/admin/settings/inbox-auto-reply/knowledge/{$id}")->assertNoContent();
        expect(KnowledgeEntry::query()->count())->toBe(0);
    });

    it('validates an article and stops at 200', function (): void {
        $this->postJson('/api/v1/admin/settings/inbox-auto-reply/knowledge', ['title' => '', 'keywords' => null, 'body' => str_repeat('a', 4001), 'is_active' => true])
            ->assertUnprocessable();
        for ($i = 0; $i < KnowledgeEntry::MAX_ENTRIES; $i++) {
            KnowledgeEntry::query()->create(['title' => 'T'.$i, 'body' => 'B']);
        }
        $this->postJson('/api/v1/admin/settings/inbox-auto-reply/knowledge', ['title' => 'One more', 'keywords' => null, 'body' => 'x', 'is_active' => true])
            ->assertUnprocessable();
    });

    it('shows a used article in the test console', function (): void {
        KnowledgeEntry::query()->create(['title' => 'Gift wrapping', 'keywords' => 'gift wrap', 'body' => 'We gift-wrap any order for 50 taka.']);
        $this->fake->respond(['reply' => 'Yes, 50 taka.', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);

        $this->postJson('/api/v1/admin/settings/inbox-auto-reply/test', ['message' => 'gift wrap hobe?'])
            ->assertOk()->assertJsonPath('reply', 'Yes, 50 taka.')->assertJsonFragment(['Knowledge: Gift wrapping']);
    });
});

describe('role matrix', function (): void {
    it('guards the knowledge base: read with settings.view, write with settings.manage_integrations', function (): void {
        RoleMatrix::assert($this, Permission::SettingsView, fn () => $this->getJson('/api/v1/admin/settings/inbox-auto-reply/knowledge'));
        RoleMatrix::assert($this, Permission::SettingsManageIntegrations, fn () => $this->postJson('/api/v1/admin/settings/inbox-auto-reply/knowledge', ['title' => 'T', 'keywords' => null, 'body' => 'B', 'is_active' => true]), 201);
        $entry = KnowledgeEntry::query()->create(['title' => 'T', 'body' => 'B']);
        RoleMatrix::assert($this, Permission::SettingsManageIntegrations, fn () => $this->putJson("/api/v1/admin/settings/inbox-auto-reply/knowledge/{$entry->id}", ['title' => 'T2', 'keywords' => null, 'body' => 'B', 'is_active' => true]));
        RoleMatrix::assert($this, Permission::SettingsManageIntegrations, function () {
            $e = KnowledgeEntry::query()->create(['title' => 'D', 'body' => 'B']);

            return $this->deleteJson("/api/v1/admin/settings/inbox-auto-reply/knowledge/{$e->id}");
        }, 204);
    });

    it('guards POST /settings/inbox-auto-reply/test with settings.manage_integrations', function (): void {
        RoleMatrix::assert($this, Permission::SettingsManageIntegrations, fn () => $this->postJson('/api/v1/admin/settings/inbox-auto-reply/test', ['message' => 'hello']));
    });

    it('guards GET /settings/inbox-auto-reply with settings.view', function (): void {
        RoleMatrix::assert($this, Permission::SettingsView, fn () => $this->getJson('/api/v1/admin/settings/inbox-auto-reply'));
    });

    it('guards PUT /settings/inbox-auto-reply with settings.manage_integrations', function (): void {
        RoleMatrix::assert($this, Permission::SettingsManageIntegrations, fn () => $this->putJson('/api/v1/admin/settings/inbox-auto-reply', [
            'enabled' => false, 'channels' => ['whatsapp' => true, 'messenger' => true], 'skills' => ['orders' => true, 'delivery' => true, 'products' => true, 'returns' => true], 'tone' => 'friendly', 'language' => 'customer', 'resume_hours' => 12, 'confidence' => 75, 'order_facts' => false, 'office_hours' => null, 'custom_instructions' => '',
        ]));
    });

    it('guards POST /inbox/conversations/{id}/ai with inbox.reply', function (): void {
        [$c] = autoReplyThread();
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson("/api/v1/admin/inbox/conversations/{$c->id}/ai", ['mode' => 'off']));
    });

    it('guards POST /inbox/conversations/{id}/ai/take-over with inbox.reply', function (): void {
        [$c] = autoReplyThread();
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson("/api/v1/admin/inbox/conversations/{$c->id}/ai/take-over"));
    });

    it('guards POST /inbox/conversations/{id}/ai/hand-back with inbox.reply', function (): void {
        [$c] = autoReplyThread();
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson("/api/v1/admin/inbox/conversations/{$c->id}/ai/hand-back"));
    });
});
