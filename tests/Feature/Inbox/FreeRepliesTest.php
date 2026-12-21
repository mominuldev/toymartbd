<?php

declare(strict_types=1);

use App\Domain\Ai\Inbox\AutoReply\AutoReplyToConversation;
use App\Domain\Ai\Services\AiDrivers;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Actions\SendReply;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\AutoReplySettings;
use App\Domain\Inbox\Support\ReplyText;
use App\Domain\Ordering\Models\Order;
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
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Free answers, F2 (docs/_design/10-inbox-free-replies.md; Figma B · 48 Auto): a shared saved reply
 * answers a matching customer message by itself — no AI call, no tokens — and only when it can do so
 * completely and safely. Otherwise the AI (when on) or a person answers.
 */

const FREE = '/api/v1/admin/inbox/saved-replies';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    InboxFixtures::configure();
    $this->ai = AiDrivers::fake();
});

function freeStaff(): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** A shared reply that answers by itself on these lines and rules. */
function freeReply(string $shortcut, string $body, array $exact = [], array $words = [], array $attributes = [], array $extraMessages = []): SavedReply
{
    $reply = SavedReply::query()->create(['name' => ucfirst($shortcut), 'shortcut' => $shortcut, 'auto_send' => true, ...$attributes]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $body]);
    foreach ($extraMessages as $i => $m) {
        $reply->messages()->create(['position' => $i + 1, 'kind' => $m['kind'], 'body' => $m['body'] ?? null, 'product_id' => $m['product_id'] ?? null]);
    }
    foreach ($exact as $line) {
        $reply->triggers()->create(['kind' => SavedReplyTriggerKind::Exact, 'raw' => $line, 'normalized' => ReplyText::key($line)]);
    }
    foreach ($words as $rule) {
        $reply->triggers()->create(['kind' => SavedReplyTriggerKind::Words, 'raw' => $rule, 'normalized' => implode('+', (array) ReplyText::ruleWords($rule))]);
    }

    return $reply->refresh();
}

/** The customer writes `$texts` (one message each) in one thread; returns the conversation and the last message. */
function freeCustomerWrites(array $texts, InboxChannel $channel = InboxChannel::WhatsApp, ?string $thread = null): array
{
    $thread ??= '8801'.random_int(100_000_000, 999_999_999);
    $last = null;
    foreach ($texts as $text) {
        $last = app(IngestInboundMessage::class)->handle($channel, new InboundMessage(
            threadId: $thread,
            providerMessageId: 'wamid.'.bin2hex(random_bytes(6)),
            body: $text,
            sentAt: now(),
            contactName: 'Nusrat Jahan',
        ));
    }
    assert($last instanceof ConversationMessage);

    return [$last->conversation()->firstOrFail(), $last];
}

/** The debounced job, run now — as the queue would after the pause. */
function freeRun(ConversationMessage $message): void
{
    app()->call([new AutoReplyToConversation($message->conversation_id, $message->id), 'handle']);
}

function freeAnswers(Conversation $c): Illuminate\Support\Collection
{
    return ConversationMessage::query()->where('conversation_id', $c->id)->where('meta->author', 'auto')->orderBy('id')->get();
}

describe('matching text', function (): void {
    it('ignores spacing, punctuation, case, Bangla digits, repeated letters and greetings', function (): void {
        $key = ReplyText::key('delivery charge koto');

        foreach (['Vai, delivery charge koto???', 'DELIVERY-CHARGE  koto 🙏', 'deliverycharge kotooo', 'hi apu delivery charge koto'] as $variant) {
            expect(ReplyText::key($variant))->toBe($key, $variant);
        }
        expect(ReplyText::key('ডেলিভারি চার্জ কত?'))->toBe(ReplyText::key('ডেলিভারি   চার্জ কত।'))
            ->and(ReplyText::key('দাম ১২০০?'))->toBe(ReplyText::key('দাম 1200'))
            ->and(ReplyText::isFiller('Assalamualaikum 🙏'))->toBeTrue()
            ->and(ReplyText::isFiller('ok?'))->toBeTrue();
    });

    it('ignores an emoji with a variation selector, so "দাম কত ❤️" matches "দাম কত"', function (): void {
        expect(ReplyText::key('দাম কত ❤️'))->toBe(ReplyText::key('দাম কত'))
            ->and(ReplyText::key("price koto \u{2764}\u{FE0F}\u{FE0F}"))->toBe(ReplyText::key('price koto'))
            ->and(ReplyText::isFiller('❤️'))->toBeTrue();
    });

    it('matches a word rule only in a short message, Bangla suffixes included', function (): void {
        $rule = (array) ReplyText::ruleWords('ডেলিভারি + চার্জ');

        expect(ReplyText::matchesRule($rule, 'ঢাকার বাইরে ডেলিভারি চার্জটা কত?'))->toBeTrue()
            ->and(ReplyText::matchesRule($rule, 'ডেলিভারি কবে হবে?'))->toBeFalse()
            ->and(ReplyText::matchesRule($rule, 'আমি গতকাল একটা লেগো অর্ডার করেছি আর ডেলিভারি চার্জ নিয়ে আর ঠিকানা বদলাতে চাই'))->toBeFalse();
    });
});

describe('the 30-second rule', function (): void {
    it('cuts a typing pause so a reply goes out within 25 s of the customer message', function (): void {
        $customerAt = now()->subSeconds(20);

        expect(App\Domain\Inbox\Support\TypingDelay::within(12, $customerAt))->toBe(5)
            ->and(App\Domain\Inbox\Support\TypingDelay::within(12, $customerAt, 4))->toBe(1)
            ->and(App\Domain\Inbox\Support\TypingDelay::within(12, now()->subMinute()))->toBe(0)
            ->and(App\Domain\Inbox\Support\TypingDelay::within(6, now()))->toBe(6);
    });
});

describe('writing triggers', function (): void {
    it('saves the lines and rules of a shared reply that answers by itself', function (): void {
        freeStaff();

        $this->postJson(FREE, [
            'name' => 'Delivery charge', 'shortcut' => 'delivery', 'folder' => null, 'shared' => true, 'auto_send' => true,
            'messages' => [['kind' => 'text', 'body' => 'ঢাকার ভিতরে {delivery_inside_dhaka}।']],
            'triggers' => ['exact' => ['delivery charge koto', 'ডেলিভারি চার্জ কত', 'Delivery charge koto??', ''], 'words' => ['delivery + charge']],
        ])->assertCreated()
            ->assertJsonPath('auto_send', true)
            // The repeat in other words is kept once; the blank line is dropped.
            ->assertJsonPath('triggers.exact', ['delivery charge koto', 'ডেলিভারি চার্জ কত'])
            ->assertJsonPath('triggers.words', ['delivery + charge']);
    });

    it('refuses auto-send on a private reply, without a trigger, on a greeting-only line, or on a line another reply answers', function (): void {
        freeStaff();
        freeReply('pay', 'bKash or COD.', ['payment kivabe']);
        $base = ['name' => 'X', 'folder' => null, 'messages' => [['kind' => 'text', 'body' => 'Hi']]];

        $this->postJson(FREE, $base + ['shortcut' => 'a', 'shared' => false, 'auto_send' => true, 'triggers' => ['exact' => ['price koto']]])
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'auto_send');
        $this->postJson(FREE, $base + ['shortcut' => 'b', 'shared' => true, 'auto_send' => true, 'triggers' => ['exact' => [], 'words' => []]])
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'triggers');
        $this->postJson(FREE, $base + ['shortcut' => 'c', 'shared' => true, 'auto_send' => true, 'triggers' => ['exact' => ['Hello vai!!']]])
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'triggers.exact.0');
        $this->postJson(FREE, $base + ['shortcut' => 'd', 'shared' => true, 'auto_send' => true, 'triggers' => ['exact' => ['Payment kivabe?']]])
            ->assertUnprocessable()->assertJsonPath('errors.0.message', __('inbox.saved_replies.trigger_taken', ['shortcut' => '/pay']));
    });

    it('lets a reply keep its own lines when it is saved again', function (): void {
        freeStaff();
        $reply = freeReply('pay', 'bKash or COD.', ['payment kivabe']);

        $this->putJson(FREE.'/'.$reply->id, [
            'name' => 'Pay', 'shortcut' => 'pay', 'folder' => null, 'shared' => true, 'auto_send' => true,
            'messages' => [['kind' => 'text', 'body' => 'bKash or COD.']], 'triggers' => ['exact' => ['payment kivabe']],
        ])->assertOk()->assertJsonPath('triggers.exact', ['payment kivabe']);
    });

    it('tells whether a message would be answered free, and by which reply', function (): void {
        freeStaff();
        freeReply('delivery', 'Inside Dhaka ৳70.', ['delivery charge koto'], ['delivery + charge']);
        freeReply('off', 'Not answering.', ['return policy'], [], ['auto_send' => false]);

        $this->postJson(FREE.'/match', ['text' => 'Vai delivery charge koto??'])->assertOk()
            ->assertJsonPath('matched', true)->assertJsonPath('reply.shortcut', 'delivery')->assertJsonPath('kind', 'exact')->assertJsonPath('trigger', 'delivery charge koto');
        $this->postJson(FREE.'/match', ['text' => 'Sylhet e delivery charge?'])->assertJsonPath('kind', 'words')->assertJsonPath('trigger', 'delivery + charge');
        $this->postJson(FREE.'/match', ['text' => 'return policy'])->assertJsonPath('matched', false);
        $this->postJson(FREE.'/match', ['text' => 'hi 🙏'])->assertJsonPath('matched', false)->assertJsonPath('filler', true);
    });

    it('guards the tester', function (): void {
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->postJson(FREE.'/match', ['text' => 'delivery charge koto']));
    });
});

describe('answering by itself', function (): void {
    beforeEach(function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    });

    it('answers with the AI switched off, fills the blank on the server, and calls no AI', function (): void {
        freeReply('delivery', 'ঢাকার ভিতরে ডেলিভারি চার্জ {delivery_inside_dhaka}।', ['delivery charge koto']);
        [$c, $m] = freeCustomerWrites(['Apu, delivery charge koto?']);

        Queue::assertPushed(AutoReplyToConversation::class);
        freeRun($m);

        $answers = freeAnswers($c);
        expect($answers)->toHaveCount(1)
            ->and($answers[0]->body)->toBe('ঢাকার ভিতরে ডেলিভারি চার্জ ৳70।')
            ->and($answers[0]->meta)->toMatchArray(['author' => 'auto', 'auto_for' => $m->id, 'shortcut' => 'delivery', 'match' => 'exact'])
            ->and($answers[0]->sender_user_id)->toBeNull()
            ->and($this->ai->sent)->toBe([]);
        Queue::assertPushed(SendInboxMessage::class, fn (SendInboxMessage $job) => $job->messageId === $answers[0]->id);
        expect(SavedReply::query()->firstOrFail()->use_count)->toBe(1);
    });

    it('sends nothing when the AI is off and no reply answers by itself, but still runs to record the question (F4)', function (): void {
        freeReply('delivery', 'x', ['delivery charge koto'], [], ['auto_send' => false]);
        [$c, $m] = freeCustomerWrites(['delivery charge koto']);

        Queue::assertPushed(AutoReplyToConversation::class);
        freeRun($m);
        expect(freeAnswers($c))->toHaveCount(0)->and($this->ai->sent)->toBe([]);
    });

    it('answers before the AI, so the AI is never asked', function (): void {
        app(AutoReplySettings::class)->save(array_replace_recursive(AutoReplySettings::DEFAULTS, ['enabled' => true]), null);
        Setting::put('ai.key.anthropic', 'sk-ant-test-0000000000000000', SettingGroup::Ai, true);
        freeReply('pay', 'Cash on delivery, or bKash first.', [], ['payment']);
        [$c, $m] = freeCustomerWrites(['payment kivabe korbo?']);

        freeRun($m);

        expect(freeAnswers($c))->toHaveCount(1)->and($this->ai->sent)->toBe([]);
    });

    it('answers a burst with a greeting, but not one with a question it cannot answer', function (): void {
        freeReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', ['delivery charge koto']);

        [$c, $m] = freeCustomerWrites(['Assalamualaikum', 'delivery charge koto?']);
        freeRun($m);
        expect(freeAnswers($c))->toHaveCount(1);

        [$c2, $m2] = freeCustomerWrites(['delivery charge koto?', 'lego classic ache?']);
        freeRun($m2);
        expect(freeAnswers($c2))->toHaveCount(0);
    });

    it('sends the product card after the text', function (): void {
        $product = Product::factory()->create(['name' => 'LEGO Classic 11005', 'name_bn' => null, 'slug' => 'lego-classic-11005']);
        freeReply('lego', 'Here it is:', ['lego classic ache'], [], [], [['kind' => 'product', 'product_id' => $product->id]]);
        [$c, $m] = freeCustomerWrites(['Lego classic ache?']);

        freeRun($m);

        $answers = freeAnswers($c);
        expect($answers)->toHaveCount(2)
            ->and($answers[1]->body)->toContain('LEGO Classic 11005')->toContain('/products/lego-classic-11005')->not->toContain('৳')
            ->and($answers[1]->meta['card'])->toBe(['type' => 'product', 'product_id' => $product->id]);
    });

    it('stays quiet when a blank cannot be filled or a product left the store', function (): void {
        freeReply('status', 'Your order {order_number} is on its way.', ['order kothay']);
        $draft = Product::factory()->draft()->create();
        freeReply('card', 'Look:', ['eta ache'], [], [], [['kind' => 'product', 'product_id' => $draft->id]]);

        [$c, $m] = freeCustomerWrites(['order kothay?'], InboxChannel::Messenger);
        freeRun($m);
        [$c2, $m2] = freeCustomerWrites(['eta ache?']);
        freeRun($m2);

        expect(freeAnswers($c))->toHaveCount(0)->and(freeAnswers($c2))->toHaveCount(0);
    });

    it('stays quiet when staff switched replies off, took over, replied recently, or the window closed', function (): void {
        freeReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', ['delivery charge koto']);
        $cases = [
            ['ai_mode' => AiMode::Off],
            ['ai_handed_over_at' => now()],
            ['ai_paused_until' => now()->addHours(3)],
        ];
        foreach ($cases as $attributes) {
            [$c, $m] = freeCustomerWrites(['delivery charge koto']);
            $c->forceFill($attributes)->save();
            freeRun($m);
            expect(freeAnswers($c))->toHaveCount(0);
        }

        [$c, $m] = freeCustomerWrites(['delivery charge koto']);
        $c->forceFill(['last_inbound_at' => now()->subDays(2)])->save();
        freeRun($m);
        expect(freeAnswers($c))->toHaveCount(0);
    });

    it('answers a burst once, and does not repeat the same reply within ten minutes', function (): void {
        freeReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', ['delivery charge koto']);
        [$c, $m] = freeCustomerWrites(['delivery charge koto']);
        freeRun($m);
        freeRun($m);
        expect(freeAnswers($c))->toHaveCount(1);

        [, $again] = freeCustomerWrites(['delivery charge koto??'], InboxChannel::WhatsApp, $c->external_thread_id);
        freeRun($again);
        expect(freeAnswers($c))->toHaveCount(1);

        $this->travel(11)->minutes();
        [, $later] = freeCustomerWrites(['delivery charge koto'], InboxChannel::WhatsApp, $c->external_thread_id);
        freeRun($later);
        expect(freeAnswers($c))->toHaveCount(2);
    });

    it('withdraws a queued answer when staff reply first, and clears Needs human once sent', function (): void {
        $staff = freeStaff();
        freeReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', ['delivery charge koto']);

        [$c, $m] = freeCustomerWrites(['delivery charge koto']);
        freeRun($m);
        $answer = freeAnswers($c)->firstOrFail();
        app()->call([new SendInboxMessage($answer->id), 'handle']);
        expect($answer->refresh()->delivery_status->value)->toBe('sent')
            ->and($c->refresh()->needs_human)->toBeFalse();

        [$c2, $m2] = freeCustomerWrites(['delivery charge koto']);
        freeRun($m2);
        $queued = freeAnswers($c2)->firstOrFail();
        app(SendReply::class)->handle($c2->refresh(), $staff, 'Apu, 70 taka.');
        app()->call([new SendInboxMessage($queued->id), 'handle']);
        expect(ConversationMessage::query()->find($queued->id))->toBeNull();
    });

    it('shows the answer in the thread as a free saved-reply answer', function (): void {
        freeStaff();
        freeReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', [], ['delivery + charge']);
        [$c, $m] = freeCustomerWrites(['Sylhet e delivery charge?']);
        freeRun($m);

        $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/messages')->assertOk()
            ->assertJsonPath('data.0.author', 'auto')
            ->assertJsonPath('data.0.auto.shortcut', 'delivery')
            ->assertJsonPath('data.0.auto.match', 'words')
            ->assertJsonPath('data.0.auto.trigger', 'delivery + charge')
            ->assertJsonPath('data.0.ai', null);
    });
});

describe('a customer matched from a typed phone (audit FU-X1)', function (): void {
    it("never auto-answers a live-chat visitor with the customer's order — but does on WhatsApp", function (): void {
        freeReply('status', 'Hi {customer_name}, your order {order_number} is {order_status}: {tracking_link}', ['order kothay']);
        $victim = Customer::factory()->create(['name' => 'Rahima Begum']);
        Order::factory()->create(['customer_id' => $victim->id, 'number' => 'TMB-26-00121', 'tracking_code' => 'K7M3QX']);

        // A visitor typed the victim's phone: the chat is matched to them, nothing verified it.
        [$live, $first] = freeCustomerWrites(['hello'], InboxChannel::LiveChat);
        $live->forceFill(['customer_id' => $victim->id])->save();
        [, $m] = freeCustomerWrites(['order kothay?'], InboxChannel::LiveChat, $live->external_thread_id);
        freeRun($m);

        expect(freeAnswers($live))->toHaveCount(0)
            ->and(ConversationMessage::query()->where('conversation_id', $live->id)->where('body', 'like', '%TMB-26-00121%')->exists())->toBeFalse();

        // The same reply on WhatsApp, whose number the channel proves, answers.
        [$wa, $first] = freeCustomerWrites(['hello']);
        $wa->forceFill(['customer_id' => $victim->id])->save();
        [, $m2] = freeCustomerWrites(['order kothay?'], InboxChannel::WhatsApp, $wa->external_thread_id);
        freeRun($m2);

        expect(freeAnswers($wa))->toHaveCount(1)
            ->and(freeAnswers($wa)[0]->body)->toContain('TMB-26-00121')->toContain('Rahima')->toContain('&code=K7M3QX');
    });
});
