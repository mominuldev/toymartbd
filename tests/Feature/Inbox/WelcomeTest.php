<?php

declare(strict_types=1);

use App\Domain\Ai\Inbox\AutoReply\AutoReplyToConversation;
use App\Domain\Ai\Services\AiDrivers;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Actions\SendReply;
use App\Domain\Inbox\Actions\SendWelcome;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Listeners\WelcomeCustomer;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\FreeReplyGate;
use App\Domain\Inbox\Services\WelcomeSettings;
use App\Domain\Inbox\Support\ReplyText;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * The welcome message, F3 (docs/_design/10-inbox-free-replies.md §9): a shared saved reply that goes
 * by itself, free, on a customer's first message or when they come back after a quiet gap. It is not
 * an answer: the free answer (F2) or the AI still answers what they asked.
 */

const WELCOME = '/api/v1/admin/inbox/welcome';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    InboxFixtures::configure();
    $this->ai = AiDrivers::fake();
});

function welcomeStaff(): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

function welcomeReply(string $shortcut, string $body, array $attributes = [], array $extraMessages = []): SavedReply
{
    $reply = SavedReply::query()->create(['name' => ucfirst($shortcut), 'shortcut' => $shortcut, ...$attributes]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $body]);
    foreach ($extraMessages as $i => $m) {
        $reply->messages()->create(['position' => $i + 1, 'kind' => $m['kind'], 'body' => $m['body'] ?? null, 'product_id' => $m['product_id'] ?? null]);
    }

    return $reply->refresh();
}

/** Switch the welcome on with these replies. */
function welcomeOn(SavedReply $new, ?SavedReply $returning = null, array $overrides = []): void
{
    app(WelcomeSettings::class)->save(array_replace_recursive(WelcomeSettings::DEFAULTS, [
        'enabled' => true,
        'new_reply_id' => $new->id,
        'returning_reply_id' => $returning?->id,
    ], $overrides), null);
}

/** @return array{0: Conversation, 1: ConversationMessage} */
function welcomeWrites(string $text, InboxChannel $channel = InboxChannel::WhatsApp, ?string $thread = null): array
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

/** The queued listener, run now. */
function welcomeRun(ConversationMessage $message): bool
{
    return app(SendWelcome::class)->handle(Conversation::query()->findOrFail($message->conversation_id), $message);
}

function welcomes(Conversation $c): Illuminate\Support\Collection
{
    return ConversationMessage::query()->where('conversation_id', $c->id)->where('meta->author', 'welcome')->orderBy('id')->get();
}

function welcomePayload(array $overrides = []): array
{
    return array_replace_recursive([
        'enabled' => false, 'new_reply_id' => null, 'returning_reply_id' => null, 'quiet_hours' => 168,
        'channels' => ['whatsapp' => true, 'messenger' => true],
    ], $overrides);
}

describe('settings', function (): void {
    it('is off by default and saves the whole screen', function (): void {
        welcomeStaff();
        $hello = welcomeReply('hello', 'আসসালামু আলাইকুম! Smart Junior-এ স্বাগতম।');
        $back = welcomeReply('welcome-back', 'Welcome back, {customer_name}!');

        $this->getJson(WELCOME)->assertOk()
            ->assertJsonPath('enabled', false)->assertJsonPath('new_reply_id', null)->assertJsonPath('returning_reply_id', null)
            ->assertJsonPath('quiet_hours', 168)->assertJsonPath('channels', ['whatsapp' => true, 'messenger' => true, 'instagram' => false])
            ->assertJsonPath('can_update', true);

        $this->putJson(WELCOME, welcomePayload(['enabled' => true, 'new_reply_id' => $hello->id, 'returning_reply_id' => $back->id, 'quiet_hours' => 72, 'channels' => ['messenger' => false]]))
            ->assertOk()
            ->assertJsonPath('enabled', true)->assertJsonPath('new_reply_id', $hello->id)->assertJsonPath('returning_reply_id', $back->id)
            ->assertJsonPath('quiet_hours', 72)->assertJsonPath('channels', ['whatsapp' => true, 'messenger' => false, 'instagram' => false]);

        expect(app(WelcomeSettings::class)->enabledFor(InboxChannel::WhatsApp))->toBeTrue()
            ->and(app(WelcomeSettings::class)->enabledFor(InboxChannel::Messenger))->toBeFalse()
            ->and(app(WelcomeSettings::class)->enabledFor(InboxChannel::LiveChat))->toBeFalse();
    });

    it('refuses a missing, private, archived or unknown reply and a quiet gap out of bounds', function (): void {
        $staff = welcomeStaff();
        $private = welcomeReply('mine', 'Hi', ['owner_user_id' => $staff->id]);
        $archived = welcomeReply('old', 'Hi', ['archived_at' => now()]);
        $shared = welcomeReply('hello', 'Hi');

        $this->putJson(WELCOME, welcomePayload(['enabled' => true]))
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'new_reply_id')->assertJsonPath('errors.0.message', __('inbox.welcome.reply_required'));
        foreach ([$private->id, $archived->id, 999_999] as $id) {
            $this->putJson(WELCOME, welcomePayload(['enabled' => true, 'new_reply_id' => $id]))
                ->assertUnprocessable()->assertJsonPath('errors.0.field', 'new_reply_id')->assertJsonPath('errors.0.message', __('inbox.welcome.reply_unavailable'));
        }
        $this->putJson(WELCOME, welcomePayload(['enabled' => true, 'new_reply_id' => $shared->id, 'returning_reply_id' => $archived->id]))
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'returning_reply_id');
        $this->putJson(WELCOME, welcomePayload(['quiet_hours' => 23]))->assertUnprocessable()->assertJsonPath('errors.0.field', 'quiet_hours');
        $this->putJson(WELCOME, welcomePayload(['quiet_hours' => 2161]))->assertUnprocessable()->assertJsonPath('errors.0.field', 'quiet_hours');
        // Off with no reply chosen is fine.
        $this->putJson(WELCOME, welcomePayload())->assertOk();
    });

    it('guards both routes', function (): void {
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(WELCOME));
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, fn () => $this->putJson(WELCOME, welcomePayload()));
    });
});

describe('welcoming', function (): void {
    beforeEach(function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        $this->hello = welcomeReply('hello', 'আসসালামু আলাইকুম {customer_name}! Smart Junior-এ স্বাগতম।');
    });

    it('is queued for every message while it is on, and not at all while it is off', function (): void {
        welcomeWrites('hi');
        Queue::assertNotPushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === WelcomeCustomer::class);

        welcomeOn($this->hello);
        welcomeWrites('hi');
        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === WelcomeCustomer::class);
    });

    it('skips the welcome once an automatic answer to that message was written', function (): void {
        welcomeOn($this->hello);
        [$c, $m] = welcomeWrites('delivery charge koto?');
        ConversationMessage::query()->create([
            'conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => 'out', 'kind' => 'text',
            'body' => 'ঢাকার ভিতরে ৳70।', 'meta' => ['author' => 'auto', 'auto_for' => $m->id], 'delivery_status' => 'queued',
        ]);

        expect(welcomeRun($m))->toBeFalse()->and(welcomes($c))->toHaveCount(0);
    });

    it('welcomes a first message, then the free answer still answers what they asked', function (): void {
        welcomeOn($this->hello);
        $reply = SavedReply::query()->create(['name' => 'Delivery', 'shortcut' => 'delivery', 'auto_send' => true]);
        $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => 'ঢাকার ভিতরে ডেলিভারি চার্জ {delivery_inside_dhaka}।']);
        $reply->triggers()->create(['kind' => SavedReplyTriggerKind::Exact, 'raw' => 'delivery charge koto', 'normalized' => ReplyText::key('delivery charge koto')]);

        [$c, $m] = welcomeWrites('Apu, delivery charge koto?');
        expect(welcomeRun($m))->toBeTrue();

        $welcome = welcomes($c)->sole();
        expect($welcome->body)->toBe('আসসালামু আলাইকুম Nusrat! Smart Junior-এ স্বাগতম।')
            ->and($welcome->meta)->toBe(['author' => 'welcome', 'welcome_for' => $m->id, 'saved_reply_id' => $this->hello->id, 'shortcut' => 'hello', 'returning' => false])
            ->and($welcome->sender_user_id)->toBeNull()
            ->and($welcome->delivery_status->value)->toBe('queued')
            ->and($this->hello->refresh()->use_count)->toBe(1);
        Queue::assertPushed(SendInboxMessage::class, fn (SendInboxMessage $job) => $job->messageId === $welcome->id);

        // The customer adds a greeting before the debounce: the burst still holds the question.
        [, $m2] = welcomeWrites('Assalamualaikum', InboxChannel::WhatsApp, $c->external_thread_id);
        app()->call([new SendInboxMessage($welcome->id), 'handle']);
        app()->call([new AutoReplyToConversation($m2->conversation_id, $m2->id), 'handle']);

        $answer = ConversationMessage::query()->where('conversation_id', $c->id)->where('meta->author', 'auto')->sole();
        expect($answer->body)->toBe('ঢাকার ভিতরে ডেলিভারি চার্জ ৳70।')
            ->and(welcomes($c))->toHaveCount(1)
            ->and($this->ai->sent)->toBe([]);
        app()->call([new SendInboxMessage($answer->id), 'handle']);
        expect($answer->refresh()->delivery_status->value)->toBe('sent')
            ->and($welcome->refresh()->delivery_status->value)->toBe('sent')
            ->and($c->refresh()->needs_human)->toBeFalse();
    });

    it('welcomes a returning customer after the quiet gap with the returning reply, else the new one', function (): void {
        $back = welcomeReply('welcome-back', 'Welcome back, {customer_name}! 🎉');
        welcomeOn($this->hello, $back);

        [$c, $m] = welcomeWrites('hi');
        welcomeRun($m);
        $this->travel(2)->days();
        [, $soon] = welcomeWrites('lego ache?', InboxChannel::WhatsApp, $c->external_thread_id);
        expect(welcomeRun($soon))->toBeFalse();

        $this->travel(8)->days();
        [, $later] = welcomeWrites('আবার এসেছি', InboxChannel::WhatsApp, $c->external_thread_id);
        expect(welcomeRun($later))->toBeTrue();
        $returning = welcomes($c)->last();
        expect($returning->body)->toBe('Welcome back, Nusrat! 🎉')
            ->and($returning->meta['returning'])->toBeTrue()
            ->and($returning->meta['welcome_for'])->toBe($later->id);

        // No returning reply chosen → the new-customer one, still marked returning.
        welcomeOn($this->hello);
        $this->travel(8)->days();
        [, $again] = welcomeWrites('hello', InboxChannel::WhatsApp, $c->external_thread_id);
        welcomeRun($again);
        expect(welcomes($c)->last()->meta)->toMatchArray(['saved_reply_id' => $this->hello->id, 'returning' => true]);
    });

    it('skips a second message of the first visit', function (): void {
        welcomeOn($this->hello);
        [$c, $m] = welcomeWrites('hi');
        welcomeRun($m);
        [, $m2] = welcomeWrites('price koto?', InboxChannel::WhatsApp, $c->external_thread_id);

        expect(welcomeRun($m2))->toBeFalse()->and(welcomes($c))->toHaveCount(1);
    });

    it('skips when off, the channel is off, or it is live chat', function (): void {
        app(WelcomeSettings::class)->save(array_replace(WelcomeSettings::DEFAULTS, ['new_reply_id' => $this->hello->id]), null);
        [, $m] = welcomeWrites('hi');
        expect(welcomeRun($m))->toBeFalse();

        welcomeOn($this->hello, null, ['channels' => ['messenger' => false]]);
        [, $m] = welcomeWrites('hi', InboxChannel::Messenger);
        expect(welcomeRun($m))->toBeFalse();

        $live = InboxFixtures::conversation(['channel' => InboxChannel::LiveChat, 'last_inbound_at' => now()]);
        $in = ConversationMessage::query()->create(['conversation_id' => $live->id, 'channel' => InboxChannel::LiveChat, 'direction' => 'in', 'kind' => 'text', 'body' => 'hi']);
        expect(app(SendWelcome::class)->handle($live, $in))->toBeFalse();

        expect(ConversationMessage::query()->where('meta->author', 'welcome')->count())->toBe(0);
    });

    it('skips a chat staff own, switched off, paused, handed over or outside the window', function (): void {
        welcomeOn($this->hello);
        $cases = [
            ['assigned_to' => User::factory()->create()->id],
            ['ai_mode' => AiMode::Off],
            ['ai_paused_until' => now()->addHours(3)],
            ['ai_handed_over_at' => now()],
            ['last_inbound_at' => now()->subDays(2)],
        ];
        foreach ($cases as $attributes) {
            [$c, $m] = welcomeWrites('hi');
            $c->forceFill($attributes)->save();
            expect(welcomeRun($m))->toBeFalse(json_encode(array_keys($attributes)))->and(welcomes($c))->toHaveCount(0);
        }
    });

    it('skips a returning customer whose order is still on its way', function (): void {
        welcomeOn($this->hello);
        $comesBack = function (string $name, string $phone, OrderStatus $status): ConversationMessage {
            $customer = Customer::factory()->create(['name' => $name, 'phone' => $phone]);
            [$c, $m] = welcomeWrites('hi');
            $c->forceFill(['customer_id' => $customer->id])->save();
            welcomeRun($m);
            Order::factory()->status($status)->create(['customer_id' => $customer->id]);
            $this->travel(8)->days();
            [, $back] = welcomeWrites('order kothay?', InboxChannel::WhatsApp, $c->external_thread_id);

            return $back;
        };

        $waiting = $comesBack('Shahriar Kabir', '+8801712345678', OrderStatus::Shipped);
        expect(welcomeRun($waiting))->toBeFalse();

        $delivered = $comesBack('Farhana Yasmin', '+8801911000222', OrderStatus::Delivered);
        expect(welcomeRun($delivered))->toBeTrue()
            ->and(ConversationMessage::query()->where('meta->welcome_for', $delivered->id)->sole()->body)->toBe('আসসালামু আলাইকুম Farhana! Smart Junior-এ স্বাগতম।');
    });

    it('skips a reply with an unfilled blank, a product off the store, or one archived since', function (): void {
        welcomeOn(welcomeReply('status', 'Your order {order_number} is on its way.'));
        [, $m] = welcomeWrites('hi', InboxChannel::Messenger);
        expect(welcomeRun($m))->toBeFalse();

        $draft = Product::factory()->draft()->create();
        welcomeOn(welcomeReply('card', 'Look:', [], [['kind' => 'product', 'product_id' => $draft->id]]));
        [, $m] = welcomeWrites('hi');
        expect(welcomeRun($m))->toBeFalse();

        welcomeOn($this->hello);
        $this->hello->forceFill(['archived_at' => now()])->save();
        [, $m] = welcomeWrites('hi');
        expect(welcomeRun($m))->toBeFalse();
    });

    it('sends the product card after the text', function (): void {
        $product = Product::factory()->create(['name' => 'LEGO Classic 11005', 'name_bn' => null, 'slug' => 'lego-classic-11005']);
        welcomeOn(welcomeReply('hello-card', 'Smart Junior-এ স্বাগতম! এই সপ্তাহের সেরা:', [], [['kind' => 'product', 'product_id' => $product->id]]));
        [$c, $m] = welcomeWrites('hi');
        welcomeRun($m);

        $out = welcomes($c);
        expect($out)->toHaveCount(2)
            ->and($out[1]->body)->toContain('/products/lego-classic-11005')->not->toContain('৳')
            ->and($out[1]->meta['card'])->toBe(['type' => 'product', 'product_id' => $product->id]);
    });

    it('welcomes a message once, however often the job runs', function (): void {
        welcomeOn($this->hello);
        [$c, $m] = welcomeWrites('hi');

        expect(welcomeRun($m))->toBeTrue()->and(welcomeRun($m))->toBeTrue()->and(welcomes($c))->toHaveCount(1)
            ->and($this->hello->refresh()->use_count)->toBe(1);
    });

    it('leaves Needs human on once sent, and stays out of the hourly limit', function (): void {
        welcomeOn($this->hello);
        [$c, $m] = welcomeWrites('hi');
        welcomeRun($m);
        $welcome = welcomes($c)->sole();

        app()->call([new SendInboxMessage($welcome->id), 'handle']);

        $c->refresh();
        expect($welcome->refresh()->delivery_status->value)->toBe('sent')
            ->and($c->needs_human)->toBeTrue()
            ->and($c->last_message_direction)->toBe('out')
            ->and(FreeReplyGate::overHourlyLimit($c))->toBeFalse();
    });

    it('is withdrawn when staff reply first', function (): void {
        $staff = welcomeStaff();
        welcomeOn($this->hello);
        [$c, $m] = welcomeWrites('hi');
        welcomeRun($m);
        $welcome = welcomes($c)->sole();

        app(SendReply::class)->handle($c->refresh(), $staff, 'Apu, bolun.');
        app()->call([new SendInboxMessage($welcome->id), 'handle']);

        expect(ConversationMessage::query()->find($welcome->id))->toBeNull();
    });

    it('shows in the thread as the welcome message', function (): void {
        welcomeStaff();
        welcomeOn($this->hello);
        [$c, $m] = welcomeWrites('hi');
        welcomeRun($m);

        $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/messages')->assertOk()
            ->assertJsonPath('data.0.author', 'welcome')
            ->assertJsonPath('data.0.welcome', ['saved_reply_id' => $this->hello->id, 'shortcut' => 'hello', 'returning' => false])
            ->assertJsonPath('data.0.auto', null)
            ->assertJsonPath('data.0.ai', null)
            ->assertJsonPath('data.1.author', 'customer')
            ->assertJsonPath('data.1.welcome', null);
    });
});

it('never sends a welcome after the answer: the welcome is written first, and skipped once an answer went', function (): void {
    $listeners = array_map(static fn ($l): string => is_string($l) ? $l : (is_array($l) ? (string) $l[0] : ''), Illuminate\Support\Facades\Event::getRawListeners()[App\Domain\Inbox\Events\CustomerMessageReceived::class] ?? []);
    expect(array_search(WelcomeCustomer::class, $listeners, true))
        ->toBeLessThan(array_search(App\Domain\Ai\Inbox\AutoReply\ScheduleAutoReply::class, $listeners, true));
});
