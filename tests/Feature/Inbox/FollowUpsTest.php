<?php

declare(strict_types=1);

use App\Domain\Ai\Services\AiDrivers;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Actions\RunFollowUps;
use App\Domain\Inbox\Actions\SendFollowUp;
use App\Domain\Inbox\Actions\SendReply;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Enums\FollowUpTemperature;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\FollowUpJudge;
use App\Domain\Inbox\Services\FollowUpSettings;
use App\Domain\Inbox\Services\FreeReplyGate;
use App\Domain\Inbox\Support\FollowUpLexicon;
use App\Domain\Ordering\Models\Order;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Follow-ups inside Meta's 24-hour window, F8 (docs/_design/10-inbox-free-replies.md §11): quiet customers
 * judged hot or warm by rules 3 hours after their last message, reminded at 3 h and 20 h (hot) or 20 h
 * (warm), never after 23 h, at most 2 per visit — free, no AI.
 */

const FOLLOW_UPS = '/api/v1/admin/inbox/follow-ups';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    InboxFixtures::configure();
    $this->ai = AiDrivers::fake();
    Carbon::setTestNow('2026-11-29 10:00:00');
});

function fuStaff(): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

function fuReply(string $shortcut, string $body, array $attributes = [], array $extraMessages = []): SavedReply
{
    $reply = SavedReply::query()->create(['name' => ucfirst($shortcut), 'shortcut' => $shortcut, ...$attributes]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $body]);
    foreach ($extraMessages as $i => $m) {
        $reply->messages()->create(['position' => $i + 1, 'kind' => $m['kind'], 'body' => $m['body'] ?? null, 'product_id' => $m['product_id'] ?? null]);
    }

    return $reply->refresh();
}

/** Follow-ups on with these replies. */
function fuOn(?SavedReply $hot1, ?SavedReply $hot2 = null, ?SavedReply $warm = null, array $overrides = []): void
{
    app(FollowUpSettings::class)->save(array_replace_recursive(FollowUpSettings::DEFAULTS, [
        'enabled' => true,
        'hot' => ['enabled' => true, 'first_reply_id' => $hot1?->id, 'second_reply_id' => $hot2?->id],
        'warm' => ['enabled' => true, 'reply_id' => $warm?->id],
    ], $overrides), null);
}

/** @return array{0: Conversation, 1: ConversationMessage} */
function fuWrites(string $text, InboxChannel $channel = InboxChannel::WhatsApp, ?string $thread = null): array
{
    $message = app(IngestInboundMessage::class)->handle($channel, new InboundMessage(
        threadId: $thread ?? '8801'.random_int(100_000_000, 999_999_999),
        providerMessageId: 'wamid.'.bin2hex(random_bytes(6)),
        body: $text,
        sentAt: now(),
        contactName: 'Nusrat Jahan',
    ));
    assert($message instanceof ConversationMessage);

    return [$message->conversation()->firstOrFail(), $message];
}

function fuRun(): array
{
    return app(RunFollowUps::class)->handle();
}

function fuRow(Conversation $c): ?InboxFollowUp
{
    return InboxFollowUp::query()->where('conversation_id', $c->id)->orderByDesc('id')->first();
}

function fuMessages(Conversation $c): Illuminate\Support\Collection
{
    return ConversationMessage::query()->where('conversation_id', $c->id)->where('meta->author', 'follow_up')->orderBy('id')->get();
}

function fuSend(ConversationMessage $m): void
{
    app()->call([new SendInboxMessage($m->id), 'handle']);
}

function fuPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'enabled' => false,
        'hot' => ['enabled' => true, 'first_reply_id' => null, 'second_reply_id' => null],
        'warm' => ['enabled' => true, 'reply_id' => null],
        'channels' => ['whatsapp' => true, 'messenger' => true],
    ], $overrides);
}

describe('judging by rules', function (): void {
    it('reads hot, warm and none from Bangla, Banglish and English', function (string $text, FollowUpTemperature $expected): void {
        expect(FollowUpLexicon::judge($text))->toBe($expected);
    })->with([
        'banglish hot' => ['LEGO ta koyta ache? delivery koto din lagbe?', FollowUpTemperature::Hot],
        'banglish intent' => ['ei khelna ta nibo, thikana dicchi', FollowUpTemperature::Hot],
        'bangla hot' => ['এই খেলনাটার ঠিকানায় ডেলিভারি হবে?', FollowUpTemperature::Hot],
        'bangla precomposed ya' => ["পুতুল ক\u{09DF}টা আছে?", FollowUpTemperature::Hot],
        'english hot' => ['Is this toy available? Please deliver to Mirpur', FollowUpTemperature::Hot],
        'banglish price' => ['dam koto vai?', FollowUpTemperature::Warm],
        'bangla price' => ['দামটা কত?', FollowUpTemperature::Warm],
        'bangla digits price' => ['৫০০ টাকা?', FollowUpTemperature::Warm],
        'english product' => ['Do you have this in stock?', FollowUpTemperature::Warm],
        'greeting' => ['Assalamualaikum', FollowUpTemperature::None],
        'order status' => ['amar order kothay?', FollowUpTemperature::None],
    ]);

    it('hears no in Bangla, Banglish and English, whole words only', function (): void {
        foreach (['lagbe na vai', 'ekhon dorkar nai', 'No thanks!', 'না থাক', 'আর দরকার নেই', 'লাগবেনা'] as $no) {
            expect(FollowUpLexicon::saysNo($no))->toBeTrue($no);
        }
        foreach (['nibo', 'lagbe?', 'thakbe to?', 'দরকার আছে'] as $yes) {
            expect(FollowUpLexicon::saysNo($yes))->toBeFalse($yes);
        }
    });

    it('counts a product card we sent and a catalogue name as asking about a product', function (): void {
        $judge = app(FollowUpJudge::class);
        [$c] = fuWrites('delivery hobe?');
        expect($judge->temperature($c, $judge->visitStart($c)))->toBe(FollowUpTemperature::None);

        ConversationMessage::query()->create([
            'conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => 'out', 'kind' => 'text',
            'body' => 'LEGO Classic — https://shop.test/products/lego', 'meta' => ['card' => ['type' => 'product', 'product_id' => 1]], 'delivery_status' => 'sent',
        ]);
        expect($judge->temperature($c, $judge->visitStart($c)))->toBe(FollowUpTemperature::Hot);

        Product::factory()->create(['name' => 'Magformers Rainbow 30', 'name_bn' => null]);
        Brand::query()->create(['name' => 'Fisher-Price', 'slug' => 'fisher-price', 'status' => 'active']);
        [$c2] = fuWrites('magformers ta pathaben?');
        [$c3] = fuWrites('fisher er kono set nai?');
        expect($judge->temperature($c2, $judge->visitStart($c2)))->toBe(FollowUpTemperature::Hot)
            ->and($judge->temperature($c3, $judge->visitStart($c3)))->toBe(FollowUpTemperature::Warm);
    });

    it('starts a visit with a customer message after 24 hours of their silence', function (): void {
        $judge = app(FollowUpJudge::class);
        [$c, $first] = fuWrites('hi');
        $this->travel(10)->hours();
        fuWrites('dam koto?', InboxChannel::WhatsApp, $c->external_thread_id);
        expect($judge->visitStart($c->refresh())->equalTo($first->created_at))->toBeTrue();

        $this->travel(25)->hours();
        [, $back] = fuWrites('abar elam', InboxChannel::WhatsApp, $c->external_thread_id);
        expect($judge->visitStart($c->refresh())->equalTo($back->created_at))->toBeTrue();
    });
});

describe('the schedule', function (): void {
    beforeEach(function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        $this->hot1 = fuReply('fu-hot', '{customer_name}, অর্ডারটা কনফার্ম করবেন? ঠিকানা দিলেই পাঠিয়ে দেব।');
        $this->hot2 = fuReply('fu-hot-2', 'আজকের মধ্যে অর্ডার করলে কালই পাবেন।');
        $this->warm = fuReply('fu-warm', 'আর কিছু জানতে চাইলে বলবেন।');
        fuOn($this->hot1, $this->hot2, $this->warm);
    });

    it('reminds a hot customer at 3 h and 20 h, then stops', function (): void {
        [$c, $m] = fuWrites('LEGO ta koyta ache? delivery koto din?');
        fuRun();
        expect(fuRow($c)->status)->toBe(FollowUpStatus::Watching)->and(fuMessages($c))->toHaveCount(0);

        $this->travel(2 * 60 + 59)->minutes();
        fuRun();
        expect(fuRow($c)->status)->toBe(FollowUpStatus::Watching);

        $this->travel(1)->minutes();
        fuRun();
        $row = fuRow($c);
        $first = fuMessages($c)->sole();
        expect($row->temperature)->toBe(FollowUpTemperature::Hot)
            ->and($row->status)->toBe(FollowUpStatus::Planned)
            ->and($row->step)->toBe(1)
            ->and($row->next_due_at->equalTo($m->created_at->copy()->addHours(20)))->toBeTrue()
            ->and($first->body)->toBe('Nusrat, অর্ডারটা কনফার্ম করবেন? ঠিকানা দিলেই পাঠিয়ে দেব।')
            ->and($first->meta)->toBe(['author' => 'follow_up', 'follow_up_id' => $row->id, 'step' => 1, 'temperature' => 'hot', 'saved_reply_id' => $this->hot1->id, 'shortcut' => 'fu-hot'])
            ->and($first->delivery_status->value)->toBe('queued')
            ->and($first->sender_user_id)->toBeNull()
            ->and($this->hot1->refresh()->use_count)->toBe(1);
        Queue::assertPushed(SendInboxMessage::class, fn (SendInboxMessage $job) => $job->messageId === $first->id);
        fuSend($first);
        expect($first->refresh()->delivery_status->value)->toBe('sent');

        $this->travel(17)->hours();
        fuRun();
        expect(fuMessages($c))->toHaveCount(2)
            ->and(fuMessages($c)->last()->meta['step'])->toBe(2)
            ->and(fuRow($c)->status)->toBe(FollowUpStatus::Sent)
            ->and(fuRow($c)->next_due_at)->toBeNull();

        $this->travel(2)->hours();
        fuRun();
        expect(fuMessages($c))->toHaveCount(2)->and($this->ai->sent)->toBe([]);
    });

    it('reminds a warm customer once at 20 h', function (): void {
        [$c, $m] = fuWrites('dam koto?');
        $this->travel(3)->hours();
        fuRun();
        expect(fuRow($c)->status)->toBe(FollowUpStatus::Planned)
            ->and(fuRow($c)->temperature)->toBe(FollowUpTemperature::Warm)
            ->and(fuRow($c)->next_due_at->equalTo($m->created_at->copy()->addHours(20)))->toBeTrue()
            ->and(fuMessages($c))->toHaveCount(0);

        $this->travel(16 * 60 + 59)->minutes();
        fuRun();
        expect(fuMessages($c))->toHaveCount(0);

        $this->travel(1)->minutes();
        fuRun();
        expect(fuMessages($c)->sole()->meta)->toMatchArray(['step' => 1, 'temperature' => 'warm', 'shortcut' => 'fu-warm'])
            ->and(fuRow($c)->status)->toBe(FollowUpStatus::Sent);
    });

    it('sends only one hot reminder when no second reply is chosen', function (): void {
        fuOn($this->hot1, null, $this->warm);
        [$c] = fuWrites('ei khelna ta nibo, thikana dicchi');
        $this->travel(3)->hours();
        fuRun();
        expect(fuRow($c)->status)->toBe(FollowUpStatus::Sent)->and(fuMessages($c))->toHaveCount(1);
    });

    it('never sends after 23 hours, even when the runner was down', function (): void {
        [$c] = fuWrites('LEGO ta koyta ache? delivery hobe?');
        $this->travel(3)->hours();
        fuRun();
        expect(fuMessages($c))->toHaveCount(1);

        $this->travel(20 * 60 + 1)->minutes(); // 23 h 01 after the customer's message
        fuRun();
        expect(fuMessages($c))->toHaveCount(1)
            ->and(fuRow($c)->status)->toBe(FollowUpStatus::Skipped)
            ->and(fuRow($c)->skip_reason?->value)->toBe('window_closing');

        // A plan never judged in time is closed too.
        [$c2] = fuWrites('dam koto?');
        fuRun();
        $this->travel(23)->hours();
        fuRun();
        expect(fuRow($c2)->status)->toBe(FollowUpStatus::Cancelled)->and(fuMessages($c2))->toHaveCount(0);
    });

    it('sends nothing to a customer who asked nothing about a product', function (): void {
        [$c] = fuWrites('Assalamualaikum');
        $this->travel(3)->hours();
        fuRun();
        expect(fuRow($c)->status)->toBe(FollowUpStatus::Cancelled)->and(fuRow($c)->temperature)->toBe(FollowUpTemperature::None);

        // Writing again re-opens the visit's watch: judged 3 h after the new message.
        fuWrites('lego ache? dam koto?', InboxChannel::WhatsApp, $c->external_thread_id);
        fuRun();
        expect(fuRow($c)->status)->toBe(FollowUpStatus::Watching);
        $this->travel(3)->hours();
        fuRun();
        expect(fuRow($c)->temperature)->toBe(FollowUpTemperature::Warm)->and(InboxFollowUp::query()->where('conversation_id', $c->id)->count())->toBe(1);
    });

    it('ends the plan when the customer replies to a reminder', function (): void {
        [$c] = fuWrites('LEGO koyta ache? delivery?');
        $this->travel(3)->hours();
        fuRun();
        fuSend(fuMessages($c)->sole());

        $this->travel(1)->hours();
        fuWrites('ji, Mirpur 10', InboxChannel::WhatsApp, $c->external_thread_id);
        fuRun();
        expect(fuRow($c)->status)->toBe(FollowUpStatus::Replied)
            ->and(fuRow($c)->replied_at)->not->toBeNull()
            ->and(fuRow($c)->next_due_at)->toBeNull();

        $this->travel(20)->hours();
        fuRun();
        expect(fuMessages($c))->toHaveCount(1);
    });

    it('is idempotent per follow-up and step', function (): void {
        [$c] = fuWrites('LEGO koyta ache? delivery?');
        $this->travel(3)->hours();
        fuRun();
        fuRun();
        expect(fuMessages($c))->toHaveCount(1);

        // A retried send of a step already written writes nothing more.
        $row = fuRow($c);
        $row->forceFill(['step' => 0, 'status' => FollowUpStatus::Planned, 'next_due_at' => now()])->save();
        expect(app(SendFollowUp::class)->handle($row->refresh()))->toBeTrue()->and(fuMessages($c))->toHaveCount(1);
    });

    it('sends the product cards after the text', function (): void {
        $product = Product::factory()->create(['name' => 'LEGO Classic 11005', 'name_bn' => null, 'slug' => 'lego-classic-11005']);
        fuOn(fuReply('fu-card', 'এটা এখনও স্টকে আছে:', [], [['kind' => 'product', 'product_id' => $product->id]]));
        [$c] = fuWrites('LEGO koyta ache? delivery?');
        $this->travel(3)->hours();
        fuRun();
        $messages = fuMessages($c);
        expect($messages)->toHaveCount(2)
            ->and($messages[1]->meta['card'])->toBe(['type' => 'product', 'product_id' => $product->id])
            ->and($messages[1]->meta['step'])->toBe(1)
            ->and(fuRow($c)->last_sent_message_id)->toBe($messages[0]->id);
    });
});

describe('skipping', function (): void {
    beforeEach(function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        $this->hot1 = fuReply('fu-hot', 'অর্ডারটা কনফার্ম করবেন?');
        $this->warm = fuReply('fu-warm', 'আর কিছু জানতে চাইলে বলবেন।');
        fuOn($this->hot1, null, $this->warm);
    });

    /** Write a hot question, wait 3 h, run: the row. */
    function fuJudged(?Closure $before = null, string $text = 'LEGO koyta ache? delivery?', InboxChannel $channel = InboxChannel::WhatsApp): InboxFollowUp
    {
        [$c] = fuWrites($text, $channel);
        if ($before !== null) {
            $before($c);
        }
        test()->travel(3)->hours();
        fuRun();

        return fuRow($c->refresh());
    }

    it('skips when a teammate has the chat', function (): void {
        $staff = fuStaff();
        $assigned = fuJudged(fn (Conversation $c) => $c->forceFill(['assigned_to' => $staff->id])->save());
        $replied = fuJudged(function (Conversation $c) use ($staff): void {
            app(SendReply::class)->handle($c->refresh(), $staff, 'Apu, bolun.');
            $c->forceFill(['ai_paused_until' => null])->save();
        });

        foreach ([$assigned, $replied] as $row) {
            expect($row->status)->toBe(FollowUpStatus::Skipped)->and($row->skip_reason?->value)->toBe('teammate_has_chat');
        }
        expect(ConversationMessage::query()->where('meta->author', 'follow_up')->count())->toBe(0);
    });

    it('skips a customer who ordered after the visit started', function (): void {
        $row = fuJudged(function (Conversation $c): void {
            $customer = Customer::factory()->create(['name' => 'Shahriar Kabir', 'phone' => '+8801712345678']);
            $c->forceFill(['customer_id' => $customer->id])->save();
            Order::factory()->create(['customer_id' => $customer->id]);
        });

        expect($row->skip_reason?->value)->toBe('ordered')->and($row->ordered_at)->not->toBeNull();
    });

    it('skips a customer who said no', function (): void {
        $row = fuJudged(fn (Conversation $c) => fuWrites('ok, lagbe na', InboxChannel::WhatsApp, $c->external_thread_id));

        expect($row->skip_reason?->value)->toBe('said_no');
    });

    it('skips a contact marked not a customer', function (): void {
        if (! Schema::hasColumn('inbox_conversations', 'not_customer_at')) {
            $this->markTestSkipped('F5 adds conversations.not_customer_at.');
        }
        $row = fuJudged(fn (Conversation $c) => $c->forceFill(['not_customer_at' => now()])->save());

        expect($row->skip_reason?->value)->toBe('not_customer');
    });

    it('skips a chat whose automatic replies are off, paused or handed over', function (): void {
        foreach ([['ai_mode' => AiMode::Off], ['ai_paused_until' => now()->addDays(2)], ['ai_handed_over_at' => now()]] as $attributes) {
            $row = fuJudged(fn (Conversation $c) => $c->forceFill($attributes)->save());
            expect($row->skip_reason?->value)->toBe('automation_off', json_encode(array_keys($attributes)));
        }
    });

    it('skips a reply that cannot be filled, is archived or not chosen', function (): void {
        fuOn(fuReply('fu-status', 'Your order {order_number} is waiting.'), null, $this->warm);
        expect(fuJudged(channel: InboxChannel::Messenger)->skip_reason?->value)->toBe('reply_not_ready');

        fuOn($this->hot1, null, $this->warm);
        $this->hot1->forceFill(['archived_at' => now()])->save();
        expect(fuJudged()->skip_reason?->value)->toBe('reply_not_ready');

        fuOn(null, null, $this->warm, ['hot' => ['first_reply_id' => null]]);
        expect(fuJudged()->skip_reason?->value)->toBe('reply_not_ready');
    });

    it('skips at the due time when the channel, the temperature or follow-ups were switched off', function (): void {
        [$c] = fuWrites('dam koto?');
        [$c2] = fuWrites('dam koto?', InboxChannel::Messenger);
        [$c3] = fuWrites('dam koto?');
        $this->travel(3)->hours();
        fuRun();
        expect(fuRow($c)->status)->toBe(FollowUpStatus::Planned);

        fuOn($this->hot1, null, $this->warm, ['channels' => ['messenger' => false]]);
        $this->travel(17)->hours();
        fuRun();
        expect(fuRow($c2)->skip_reason?->value)->toBe('channel_off')->and(fuRow($c)->status)->toBe(FollowUpStatus::Sent);

        // Follow-ups switched off: a plan made before ends `disabled` rather than hanging.
        $this->travel(5)->hours();
        [$c4] = fuWrites('dam koto?');
        $this->travel(3)->hours();
        fuRun();
        fuOn($this->hot1, null, $this->warm, ['enabled' => false]);
        $this->travel(17)->hours();
        fuRun();
        expect(fuRow($c4)->skip_reason?->value)->toBe('disabled');

        // Hot reminders off: a hot visit is skipped `disabled`; and with follow-ups off nothing new is watched.
        fuOn($this->hot1, null, $this->warm, ['hot' => ['enabled' => false]]);
        expect(fuJudged()->skip_reason?->value)->toBe('disabled');
        fuOn($this->hot1, null, $this->warm, ['enabled' => false]);
        [$c5] = fuWrites('dam koto?');
        fuRun();
        expect(fuRow($c5))->toBeNull()->and($c3)->not->toBeNull();
    });
});

describe('sending', function (): void {
    beforeEach(function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        $this->hot1 = fuReply('fu-hot', 'অর্ডারটা কনফার্ম করবেন?');
        $this->hot2 = fuReply('fu-hot-2', 'আজই শেষ সুযোগ।');
        fuOn($this->hot1, $this->hot2);
    });

    function fuQueued(): array
    {
        [$c] = fuWrites('LEGO koyta ache? delivery?');
        test()->travel(3)->hours();
        fuRun();

        return [$c->refresh(), fuMessages($c)->sole()];
    }

    it('withdraws a queued reminder when the customer writes first, and watches again', function (): void {
        [$c, $m] = fuQueued();
        fuWrites('ekhon busy', InboxChannel::WhatsApp, $c->external_thread_id);
        fuSend($m);

        expect(ConversationMessage::query()->find($m->id))->toBeNull()
            ->and(fuRow($c)->status)->toBe(FollowUpStatus::Watching)
            ->and(fuRow($c)->step)->toBe(0);
    });

    it('withdraws a queued reminder when staff reply first', function (): void {
        $staff = fuStaff();
        [$c, $m] = fuQueued();
        app(SendReply::class)->handle($c, $staff, 'Apu, bolun.');
        fuSend($m);

        expect(ConversationMessage::query()->find($m->id))->toBeNull()
            ->and(fuRow($c)->status)->toBe(FollowUpStatus::Skipped)
            ->and(fuRow($c)->skip_reason?->value)->toBe('teammate_has_chat');
    });

    it('withdraws a queued reminder when automatic replies were switched off', function (): void {
        [$c, $m] = fuQueued();
        $c->forceFill(['ai_mode' => AiMode::Off])->save();
        fuSend($m);

        expect(ConversationMessage::query()->find($m->id))->toBeNull()->and(fuRow($c)->skip_reason?->value)->toBe('automation_off');
    });

    it('leaves Needs human as it is once sent, and becomes the last message', function (): void {
        [$c, $m] = fuQueued();
        expect($c->needs_human)->toBeTrue();
        fuSend($m);

        $c->refresh();
        expect($c->needs_human)->toBeTrue()
            ->and($c->last_message_direction)->toBe('out')
            ->and($c->last_message_preview)->toBe('অর্ডারটা কনফার্ম করবেন?');
    });

    it('counts towards the hourly automatic-reply limit and waits when it is reached', function (): void {
        [$c, $m] = fuQueued();
        expect(FreeReplyGate::overHourlyLimit($c))->toBeFalse();
        foreach (range(1, 19) as $i) {
            ConversationMessage::query()->create([
                'conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => 'out', 'kind' => 'text',
                'body' => 'auto '.$i, 'meta' => ['author' => 'auto'], 'delivery_status' => 'sent',
            ]);
        }
        expect(FreeReplyGate::overHourlyLimit($c))->toBeTrue(); // 19 free answers + 1 follow-up

        // The second reminder, due now, waits 10 minutes.
        fuSend($m);
        fuRow($c)->forceFill(['next_due_at' => now()])->save();
        fuRun();
        expect(fuMessages($c))->toHaveCount(1)->and(fuRow($c)->next_due_at->equalTo(now()->addMinutes(10)))->toBeTrue();
    });

    it('shows in the thread as a follow-up', function (): void {
        fuStaff();
        [$c, $m] = fuQueued();

        $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/messages')->assertOk()
            ->assertJsonPath('data.0.author', 'follow_up')
            ->assertJsonPath('data.0.follow_up', ['step' => 1, 'temperature' => 'hot', 'shortcut' => 'fu-hot'])
            ->assertJsonPath('data.0.auto', null)
            ->assertJsonPath('data.1.author', 'customer')
            ->assertJsonPath('data.1.follow_up', null);
    });
});

describe('settings', function (): void {
    it('is off by default and saves the whole card', function (): void {
        fuStaff();
        $hot = fuReply('fu-hot', 'Order korben?');
        $warm = fuReply('fu-warm', 'Kichu jante chaile bolben.');

        $this->getJson(FOLLOW_UPS.'/settings')->assertOk()
            ->assertJsonPath('enabled', false)
            ->assertJsonPath('hot', ['enabled' => true, 'first_reply_id' => null, 'second_reply_id' => null])
            ->assertJsonPath('warm', ['enabled' => true, 'reply_id' => null])
            ->assertJsonPath('channels', ['whatsapp' => true, 'messenger' => true, 'instagram' => false])
            ->assertJsonPath('can_update', true);

        $this->putJson(FOLLOW_UPS.'/settings', fuPayload(['enabled' => true, 'hot' => ['first_reply_id' => $hot->id], 'warm' => ['reply_id' => $warm->id], 'channels' => ['messenger' => false]]))
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('hot.first_reply_id', $hot->id)
            ->assertJsonPath('warm.reply_id', $warm->id)
            ->assertJsonPath('channels.messenger', false);

        expect(app(FollowUpSettings::class)->watchedChannels())->toBe([InboxChannel::WhatsApp]);
    });

    it('refuses a missing, private, archived or unknown reply', function (): void {
        $staff = fuStaff();
        $private = fuReply('mine', 'Hi', ['owner_user_id' => $staff->id]);
        $archived = fuReply('old', 'Hi', ['archived_at' => now()]);
        $shared = fuReply('fu-warm', 'Hi');

        $this->putJson(FOLLOW_UPS.'/settings', fuPayload(['enabled' => true, 'warm' => ['reply_id' => $shared->id]]))
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'hot.first_reply_id')->assertJsonPath('errors.0.message', __('inbox_followups.reply_required'));
        $this->putJson(FOLLOW_UPS.'/settings', fuPayload(['enabled' => true, 'hot' => ['first_reply_id' => $shared->id]]))
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'warm.reply_id');
        foreach ([$private->id, $archived->id, 999_999] as $id) {
            $this->putJson(FOLLOW_UPS.'/settings', fuPayload(['hot' => ['second_reply_id' => $id]]))
                ->assertUnprocessable()->assertJsonPath('errors.0.field', 'hot.second_reply_id')->assertJsonPath('errors.0.message', __('inbox_followups.reply_unavailable'));
        }
        // A switched-off temperature needs no reply; off with nothing chosen is fine.
        $this->putJson(FOLLOW_UPS.'/settings', fuPayload(['enabled' => true, 'hot' => ['enabled' => false], 'warm' => ['reply_id' => $shared->id]]))->assertOk();
        $this->putJson(FOLLOW_UPS.'/settings', fuPayload())->assertOk();
        $this->putJson(FOLLOW_UPS.'/settings', fuPayload(['channels' => ['live_chat' => true]]))->assertUnprocessable();
    });
});

describe('the list and the stats', function (): void {
    it('counts watching, planned, sent, replied and ordered after', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        fuOn(fuReply('fu-hot', 'Order korben?'), fuReply('fu-hot-2', 'Ajkei sesh!'), fuReply('fu-warm', 'Bolben.'));
        fuStaff();

        [$hot] = fuWrites('LEGO koyta ache? delivery?');
        [$warm] = fuWrites('dam koto?');
        $this->travel(3)->hours();
        [$watching] = fuWrites('hi, lego ache?');
        fuRun();
        fuSend(fuMessages($hot)->sole());

        $this->getJson(FOLLOW_UPS.'/stats')->assertOk()
            ->assertExactJson(['watching' => 1, 'planned' => 2, 'sent' => 1, 'replied' => 0, 'ordered' => 0, 'days' => 14]);

        $customer = Customer::factory()->create(['name' => 'Farhana Yasmin', 'phone' => '+8801911000222']);
        $hot->forceFill(['customer_id' => $customer->id])->save();
        $this->travel(1)->hours();
        Order::factory()->create(['customer_id' => $customer->id]);
        fuWrites('ji nibo', InboxChannel::WhatsApp, $hot->external_thread_id);
        fuRun();

        $this->getJson(FOLLOW_UPS.'/stats')->assertOk()->assertJsonPath('replied', 1)->assertJsonPath('ordered', 1);
        expect($watching)->not->toBeNull()->and($warm)->not->toBeNull();
    });

    it('lists each tab and refuses an unlisted filter', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        fuOn(fuReply('fu-hot', 'Order korben?'), null, fuReply('fu-warm', 'Bolben.'));
        fuStaff();

        [$hot] = fuWrites('LEGO koyta ache? delivery?');
        [$warm] = fuWrites('dam koto?');
        [$no] = fuWrites('dam koto?');
        fuWrites('na thak', InboxChannel::WhatsApp, $no->external_thread_id);
        $this->travel(3)->hours();
        [$watching] = fuWrites('lego ache?');
        fuRun();

        $this->getJson(FOLLOW_UPS.'?filter[status]=watching')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.conversation.id', $watching->id)->assertJsonPath('data.0.status', 'watching');
        $this->getJson(FOLLOW_UPS.'?filter[status]=upcoming')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.conversation.id', $warm->id)->assertJsonPath('data.0.temperature', 'warm')
            ->assertJsonPath('data.0.next_due_at', $warm->last_inbound_at->copy()->addHours(20)->toIso8601String());
        $this->getJson(FOLLOW_UPS.'?filter[status]=sent')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.conversation', ['id' => $hot->id, 'contact_name' => 'Nusrat Jahan', 'channel' => 'whatsapp'])
            ->assertJsonPath('data.0.step', 1);
        $this->getJson(FOLLOW_UPS.'?filter[status]=skipped')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.skip_reason', 'said_no');
        $this->getJson(FOLLOW_UPS)->assertOk()->assertJsonCount(4, 'data');
        $this->getJson(FOLLOW_UPS.'?filter[status]=cancelled')->assertStatus(400);
        $this->getJson(FOLLOW_UPS.'?filter[phone]=1')->assertStatus(400);
    });
});

it('guards every route', function (): void {
    RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(FOLLOW_UPS));
    RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(FOLLOW_UPS.'/stats'));
    RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(FOLLOW_UPS.'/settings'));
    RoleMatrix::assert($this, Permission::InboxManageSavedReplies, fn () => $this->putJson(FOLLOW_UPS.'/settings', fuPayload()));
});

it('is scheduled every minute', function (): void {
    $events = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains((string) $e->command, 'toymart:inbox:follow-ups'));
    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('* * * * *');
    $this->artisan('toymart:inbox:follow-ups')->assertSuccessful();
});
