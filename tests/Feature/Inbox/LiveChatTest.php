<?php

declare(strict_types=1);

use App\Domain\Ai\Inbox\AutoReply\AutoReplyToConversation;
use App\Domain\Ai\Services\AiDrivers;
use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Actions\SendQuickReply;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\LiveChatSession;
use App\Domain\Inbox\Services\AutoReplySettings;
use App\Domain\Inbox\Services\LiveChatSettings;
use App\Domain\Inbox\Services\ReplyWindow;
use App\Domain\Ordering\Models\Order;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use App\Models\User;
use App\Providers\ApiServiceProvider;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\Feature\Cart\CartTestKit;
use Tests\Feature\Content\Blog\BlogKit;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Live chat (owner decisions 2026-11-28/29, docs/api/live-chat.md): the storefront widget's API
 * behind the storefront token, visitor sessions with hashed tokens, optional identity (rule 30),
 * idempotent sends through IngestInboundMessage, a poll that shows the visitor only real messages
 * with the shop's display name, the AI auto-reply on live chat, rate limits, the Origin allowlist,
 * the offline leave-a-message form, and the admin's VISITOR block with rule 20 masking.
 */

const LC = '/api/v1/storefront/live-chat';

beforeEach(function (): void {
    Http::preventStrayRequests();
    InboxFixtures::configure();
    $this->token = CartTestKit::storefrontToken();
    liveChatOn();
});

/** @param  array<string, mixed>  $overrides */
function liveChatOn(array $overrides = []): void
{
    app(LiveChatSettings::class)->save(array_replace(LiveChatSettings::DEFAULTS, ['enabled' => true], $overrides), null);
}

/** @param  array<string, string>  $headers */
function lc(string $method, string $path, array $body = [], ?string $session = null, array $headers = [], string $ip = '203.0.113.20'): TestResponse
{
    $headers = ['Authorization' => 'Bearer '.test()->token, 'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile/15E148'] + $headers;
    if ($session !== null) {
        $headers['X-Chat-Session'] = $session;
    }
    auth()->forgetGuards();

    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->json($method, LC.$path, $body, $headers);
}

/** A new session; returns its token. */
function lcStart(array $body = []): string
{
    return lc('POST', '/session', $body + ['locale' => 'bn', 'path' => '/products/gym-mat?phone=01712345678', 'referrer' => 'https://www.google.com/search?q=toys'])
        ->assertCreated()->json('token');
}

/** @return array{0: string, 1: Conversation} a session token and the conversation its first message opened */
function lcThread(string $text = 'জিম ম্যাটটা কি স্টকে আছে?'): array
{
    $token = lcStart();
    lc('POST', '/messages', ['client_message_id' => (string) Str::uuid(), 'body' => $text], $token)->assertCreated();

    return [$token, Conversation::query()->where('channel', InboxChannel::LiveChat->value)->latest('id')->firstOrFail()];
}

/** @param  array<string, mixed>  $attributes */
function lcShopLine(Conversation $c, array $attributes): ConversationMessage
{
    return ConversationMessage::query()->create($attributes + [
        'conversation_id' => $c->id, 'channel' => InboxChannel::LiveChat, 'direction' => MessageDirection::Out,
        'kind' => MessageKind::Text, 'delivery_status' => DeliveryStatus::Sent, 'sent_at' => now(),
    ]);
}

function lcAdmin(Role $role = Role::SuperAdmin): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole($role)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** @return array<string, mixed> */
function lcSettingsBody(array $overrides = []): array
{
    return array_replace([
        'enabled' => true,
        'greeting' => ['bn' => 'হ্যালো! কী জানতে চান?', 'en' => 'Hi! How can we help?'],
        'team_name' => ['bn' => 'স্মার্ট জুনিয়র টিম', 'en' => 'Smart Junior team'],
        'show_staff_names' => true,
        'quick_questions' => ['order_status' => true, 'delivery_charge' => false, 'stock' => true, 'talk_to_person' => true],
        'ask_identity' => 'optional',
        'office_hours' => ['open' => '09:00', 'close' => '00:00'],
        'offline_message' => ['bn' => 'আমরা ফিরব {back_at}।', 'en' => 'Back {back_at}.'],
        'allowed_domains' => ['smartjunior.com.bd', 'www.smartjunior.com.bd'],
        'hide_on_checkout' => true,
        'ai_enabled' => true,
    ], $overrides);
}

describe('widget config', function (): void {
    it('is public to the storefront server, in one language, with no allowlist in it', function (): void {
        $this->travelTo(now('Asia/Dhaka')->setTime(14, 0)->utc());

        $json = lc('GET', '/config?locale=en')->assertOk()->json();
        expect($json)->toMatchArray(['enabled' => true, 'locale' => 'en', 'team_name' => 'Smart Junior team', 'ask_identity' => 'optional', 'online' => true, 'back_at' => null, 'offline_message' => null, 'hide_on_checkout' => true])
            ->and($json['quick_questions'])->toBe(['order_status', 'delivery_charge', 'stock', 'talk_to_person'])
            ->and($json)->not->toHaveKey('allowed_domains');

        auth()->forgetGuards();
        $this->json('GET', LC.'/config?locale=en')->assertUnauthorized();
        lc('GET', '/config?locale=en&debug=1')->assertStatus(400);
    });

    it('is offline outside 09:00 to midnight Dhaka, and says when the team is back', function (): void {
        $this->travelTo(now('Asia/Dhaka')->setTime(2, 30)->utc());

        $json = lc('GET', '/config?locale=bn')->assertOk()->json();
        expect($json['online'])->toBeFalse()
            ->and($json['offline_message'])->toContain('9:00 am')->not->toContain('{back_at}')
            ->and($json['back_at'])->not->toBeNull();
    });

    it('says the widget is off while live chat is switched off, and every visitor endpoint answers 409', function (): void {
        liveChatOn(['enabled' => false]);

        lc('GET', '/config?locale=bn')->assertOk()->assertJsonPath('enabled', false);
        lc('POST', '/session', ['locale' => 'bn'])->assertStatus(409)->assertJsonPath('type', fn (string $t): bool => str_ends_with($t, 'conflict'));
    });
});

describe('sessions', function (): void {
    it('issues an opaque token once and stores only its hash', function (): void {
        $res = lc('POST', '/session', ['locale' => 'bn', 'path' => '/products/gym-mat?phone=01712345678#reviews', 'referrer' => 'https://www.google.com/search?q=gym'])->assertCreated();
        $token = $res->json('token');

        expect($token)->toBeString()->toHaveLength(48);
        $session = LiveChatSession::query()->sole();
        expect($session->token_hash)->toBe(hash('sha256', $token))
            ->and(json_encode($session->getAttributes()))->not->toContain($token)
            ->and($session->current_path)->toBe('/products/gym-mat')
            ->and($session->source)->toBe('google')
            ->and($session->device)->toBe('mobile')
            ->and($res->json('returning'))->toBeFalse()
            ->and($res->json('conversation_started'))->toBeFalse();
        // No conversation until the visitor writes: an opened widget leaves nothing in the Inbox.
        expect(Conversation::query()->count())->toBe(0);
    });

    it('resumes with the token (no new token), counts a returning visit after 30 minutes away, and starts afresh on an unknown token', function (): void {
        $token = lcStart();

        lc('POST', '/session', ['locale' => 'en'], $token)->assertOk()->assertJsonPath('token', null)->assertJsonPath('returning', false)->assertJsonPath('locale', 'en');
        $this->travel(45)->minutes();
        lc('POST', '/session', ['locale' => 'bn', 'referrer' => 'https://l.facebook.com/l.php?u=x'], $token)->assertOk()->assertJsonPath('returning', true);
        expect(LiveChatSession::query()->sole())->visit_count->toBe(2)->source->toBe('facebook');

        lc('POST', '/session', ['locale' => 'bn'], Str::random(48))->assertCreated();
        expect(LiveChatSession::query()->count())->toBe(2);
    });

    it('needs a known session on every visitor call', function (): void {
        lc('GET', '/messages')->assertNotFound();
        lc('POST', '/messages', ['client_message_id' => (string) Str::uuid(), 'body' => 'hi'], 'not-a-real-token-but-long-enough-000000')->assertNotFound();
        $token = lcStart();
        LiveChatSession::query()->update(['expires_at' => now()->subMinute()]);
        lc('GET', '/messages', [], $token)->assertNotFound();
    });
});

describe('identity', function (): void {
    it('takes an optional name and a Bangladeshi mobile (013–019), stores E.164, and links a customer as not verified', function (): void {
        $customer = Customer::factory()->create(['phone' => '+8801712345678']);
        [$token, $c] = lcThread();

        lc('PUT', '/identity', ['name' => 'নুসরাত', 'phone' => '01712-345678'], $token)->assertOk()
            ->assertJsonPath('identity.name', 'নুসরাত')->assertJsonPath('identity.phone_masked', '017****5678');

        $s = LiveChatSession::query()->sole();
        expect($s->visitor_phone)->toBe('+8801712345678')->and($s->customer_id)->toBe($customer->id);
        expect($c->refresh())->contact_phone->toBe('+8801712345678')->customer_id->toBe($customer->id)->contact_name->toBe('নুসরাত');

        foreach (['01112345678', '01012345678', '01212345678', '06123456789', '12345'] as $bad) {
            lc('PUT', '/identity', ['phone' => $bad], $token)->assertUnprocessable();
        }
        lc('PUT', '/identity', [], $token)->assertUnprocessable();
        lc('PUT', '/identity', ['name' => 'Only a name'], $token)->assertOk();
    });

    it('refuses identity when the shop does not ask', function (): void {
        $token = lcStart();
        liveChatOn(['ask_identity' => 'off']);

        lc('PUT', '/identity', ['name' => 'Rafi'], $token)->assertStatus(409);
    });
});

describe('sending', function (): void {
    it('opens a live_chat conversation through the shared ingest: needs a human, unread, thread lc:{session}', function (): void {
        [, $c] = lcThread();

        $s = LiveChatSession::query()->sole();
        expect($c->external_thread_id)->toBe('lc:'.$s->public_id)
            ->and($s->conversation_id)->toBe($c->id)
            ->and($c->needs_human)->toBeTrue()
            ->and($c->unread_count)->toBe(1)
            ->and(app(ReplyWindow::class)->for($c)->state)->toBe(ReplyState::Open)
            ->and(app(ReplyWindow::class)->for($c)->closesAt)->toBeNull();
    });

    it('never stores a retried send twice: same client_message_id → the same message, 200', function (): void {
        $token = lcStart();
        $id = (string) Str::uuid();

        $first = lc('POST', '/messages', ['client_message_id' => $id, 'body' => 'hello'], $token)->assertCreated()->json('id');
        $again = lc('POST', '/messages', ['client_message_id' => $id, 'body' => 'hello'], $token)->assertOk()->json('id');

        expect($again)->toBe($first)->and(ConversationMessage::query()->count())->toBe(1);
        lc('POST', '/messages', ['client_message_id' => 'nope', 'body' => 'hi'], $token)->assertUnprocessable();
        lc('POST', '/messages', ['client_message_id' => (string) Str::uuid(), 'body' => str_repeat('a', 2001)], $token)->assertUnprocessable();
    });
});

describe('poll', function (): void {
    it('shows a photo, video or voice note from a saved reply as an attachment, with a text fallback in the body (F1b)', function (): void {
        Illuminate\Support\Facades\Storage::fake('public');
        [$token, $c] = lcThread();
        $file = App\Domain\Inbox\Models\InboxMediaFile::query()->create(['kind' => 'audio', 'path' => 'inbox/media/01jvoice.m4a', 'mime' => 'audio/mp4', 'filename' => 'voice-note.m4a', 'size_bytes' => 5, 'duration_ms' => 3000]);
        lcShopLine($c, ['body' => '🎤 ভয়েস নোট: https://cdn.example/inbox/media/01jvoice.m4a', 'meta' => ['author' => 'auto', 'attachment' => ['type' => 'audio', 'file_id' => $file->id]]]);

        $rows = lc('GET', '/messages?after=0', [], $token)->assertOk()->json('data');
        $shop = collect($rows)->firstWhere('from', 'shop');

        expect($shop['attachment'])->toMatchArray(['type' => 'audio', 'mime' => 'audio/mp4', 'duration_ms' => 3000])
            ->and($shop['attachment']['url'])->toContain('inbox/media/01jvoice.m4a')
            ->and($shop['body'])->toContain('https://')
            ->and($rows[0]['attachment'])->toBeNull();
    });

    it('shows only real messages, with the shop name the visitor may see — never notes, system lines, queued or failed lines, or an AI label', function (): void {
        [$token, $c] = lcThread();
        $staff = User::factory()->create(['name' => 'Rahim Uddin Chowdhury']);
        lcShopLine($c, ['body' => 'Internal: call her', 'kind' => MessageKind::Note, 'delivery_status' => null, 'sender_user_id' => $staff->id]);
        lcShopLine($c, ['kind' => MessageKind::System, 'system_event' => SystemEvent::AiHandedOver, 'meta' => ['reason' => 'asked_for_person'], 'delivery_status' => null]);
        $ai = lcShopLine($c, ['body' => 'জি, স্টকে আছে।', 'meta' => ['author' => 'ai', 'confidence' => 91, 'ai_for' => 1, 'holding' => false]]);
        $human = lcShopLine($c, ['body' => 'আমি দেখে জানাচ্ছি।', 'sender_user_id' => $staff->id]);
        lcShopLine($c, ['body' => 'failed one', 'delivery_status' => DeliveryStatus::Failed, 'sender_user_id' => $staff->id]);

        $res = lc('GET', '/messages?after=0', [], $token)->assertOk();
        $rows = $res->json('data');

        expect(array_column($rows, 'body'))->toBe(['জিম ম্যাটটা কি স্টকে আছে?', 'জি, স্টকে আছে।', 'আমি দেখে জানাচ্ছি।'])
            ->and($rows[0]['from'])->toBe('visitor')->and($rows[0]['sender_name'])->toBeNull()
            ->and($rows[1]['sender_name'])->toBe('স্মার্ট জুনিয়র টিম')
            ->and($rows[2]['sender_name'])->toBe('Rahim · স্মার্ট জুনিয়র টিম')
            ->and(array_keys($rows[1]))->toBe(['id', 'from', 'sender_name', 'body', 'card', 'attachment', 'at']);
        $raw = $res->getContent();
        expect($raw)->not->toContain('Internal')->not->toContain('confidence')->not->toContain('"ai"')->not->toContain('Chowdhury')->not->toContain('asked_for_person')->not->toContain('failed one');

        // Fetched shop lines are delivered; the cursor moved past them.
        expect($ai->refresh()->delivery_status)->toBe(DeliveryStatus::Delivered)->and($human->refresh()->delivered_at)->not->toBeNull()
            ->and($res->json('next_after'))->toBe($human->id);

        liveChatOn(['show_staff_names' => false]);
        LiveChatSession::query()->update(['locale' => 'en']);
        $rows = lc('GET', '/messages?after=0', [], $token)->json('data');
        expect($rows[2]['sender_name'])->toBe('Smart Junior team');
    });

    it('never moves the cursor past a shop reply still being sent', function (): void {
        [$token, $c] = lcThread();
        $queued = lcShopLine($c, ['body' => 'staff reply on its way', 'delivery_status' => DeliveryStatus::Queued, 'sent_at' => null, 'sender_user_id' => User::factory()->create()->id]);
        lc('POST', '/messages', ['client_message_id' => (string) Str::uuid(), 'body' => 'hello?'], $token)->assertCreated();

        $first = lc('GET', '/messages?after=0', [], $token)->json();
        expect(array_column($first['data'], 'body'))->toBe(['জিম ম্যাটটা কি স্টকে আছে?', 'hello?'])
            ->and($first['next_after'])->toBe($queued->id - 1);

        $queued->forceFill(['delivery_status' => DeliveryStatus::Sent, 'sent_at' => now()])->save();
        $next = lc('GET', '/messages?after='.$first['next_after'], [], $token)->json('data');
        expect(array_column($next, 'body'))->toContain('staff reply on its way');
    });

    it('shows a shared product as a card with only a View link built from the storefront URL', function (): void {
        [$token, $c] = lcThread();
        $product = BlogKit::stockedProduct('baby-activity-gym-mat', 4, '1250.00');
        lcAdmin();
        Queue::fake();
        app(SendQuickReply::class)->handle($c, User::query()->firstOrFail(), 'product_card', $product->id);
        ConversationMessage::query()->where('meta->card->type', 'product')->update(['delivery_status' => DeliveryStatus::Sent->value, 'sent_at' => now()]);

        $card = collect(lc('GET', '/messages', [], $token)->json('data'))->firstWhere('from', 'shop')['card'];
        expect($card)->toBe(['type' => 'product', 'name' => $card['name'], 'url' => rtrim((string) config('inbox.storefront_url'), '/').'/products/baby-activity-gym-mat'])
            ->and(array_keys($card))->toBe(['type', 'name', 'url']);
    });
});

describe('AI auto-reply on live chat', function (): void {
    beforeEach(function (): void {
        $this->fake = AiDrivers::fake();
        Setting::put('ai.key.anthropic', 'sk-ant-test-0000000000000000', SettingGroup::Ai, true);
        app(AutoReplySettings::class)->save(array_replace_recursive(AutoReplySettings::DEFAULTS, ['enabled' => true]), null);
    });

    it('answers live chat by default, shows typing through the driver, and the visitor sees the team name only', function (): void {
        Queue::fake();
        [$token, $c] = lcThread('Sylhet e delivery hoy?');
        $inbound = ConversationMessage::query()->where('direction', MessageDirection::In->value)->sole();
        Queue::assertPushed(AutoReplyToConversation::class, fn (AutoReplyToConversation $j): bool => $j->messageId === $inbound->id);

        $this->fake->respond(['reply' => 'জি, সিলেটে ডেলিভারি হয়।', 'handover' => false, 'reason' => 'none', 'confidence' => 90]);
        app()->call([new AutoReplyToConversation($c->id, $inbound->id), 'handle']);

        // The typing pause: the visitor's widget shows "typing…", never an instant answer.
        expect(LiveChatSession::query()->sole()->shopTyping())->toBeTrue();
        $poll = lc('GET', '/messages', [], $token)->json();
        expect($poll['shop_typing'])->toBeTrue()->and($poll['data'])->toHaveCount(1);
        $ai = ConversationMessage::query()->where('meta->author', 'ai')->sole();
        Queue::assertPushed(SendInboxMessage::class, fn (SendInboxMessage $j): bool => $j->messageId === $ai->id && $j->delay !== null);

        app()->call([new SendInboxMessage($ai->id), 'handle']);
        expect($ai->refresh()->delivery_status)->toBe(DeliveryStatus::Sent)->and($ai->provider_message_id)->toStartWith('lc-');

        $poll = lc('GET', '/messages', [], $token)->json();
        expect($poll['shop_typing'])->toBeFalse()
            ->and($poll['data'][1])->toMatchArray(['from' => 'shop', 'sender_name' => 'স্মার্ট জুনিয়র টিম', 'body' => 'জি, সিলেটে ডেলিভারি হয়।']);
    });

    it('stays silent on live chat when its switch is off, and the live-chat screen and the auto-reply screen share that switch', function (): void {
        $admin = lcAdmin();
        $this->putJson('/api/v1/admin/settings/live-chat', lcSettingsBody(['ai_enabled' => false, 'allowed_domains' => []]))->assertOk()
            ->assertJsonPath('ai_enabled', false)->assertJsonPath('ai_active', false);
        expect(app(AutoReplySettings::class)->all()['channels']['live_chat'])->toBeFalse();
        $this->getJson('/api/v1/admin/settings/inbox-auto-reply')->assertJsonPath('channels.live_chat', false);

        Queue::fake();
        lcThread();
        // The answer job runs (it also records unanswered questions, F4) but writes no AI reply.
        Queue::pushed(AutoReplyToConversation::class)->each(fn (AutoReplyToConversation $job) => app()->call([$job, 'handle']));
        expect(ConversationMessage::query()->where('meta->author', 'ai')->count())->toBe(0);
        auth()->forgetGuards();
        $this->actingAs($admin, 'web');

        // The auto-reply screen's PUT without live_chat keeps it; with it, sets it.
        $body = ['enabled' => true, 'channels' => ['whatsapp' => true, 'messenger' => true], 'skills' => ['orders' => true, 'delivery' => true, 'products' => true, 'returns' => true], 'tone' => 'friendly', 'language' => 'customer', 'resume_hours' => 12, 'confidence' => 75, 'order_facts' => false, 'office_hours' => null, 'custom_instructions' => ''];
        $this->putJson('/api/v1/admin/settings/inbox-auto-reply', $body)->assertOk()->assertJsonPath('channels.live_chat', false);
        $body['channels']['live_chat'] = true;
        $this->putJson('/api/v1/admin/settings/inbox-auto-reply', $body)->assertOk()->assertJsonPath('channels.live_chat', true);
        $this->getJson('/api/v1/admin/settings/live-chat')->assertJsonPath('ai_enabled', true)->assertJsonPath('ai_active', true);
    });
});

describe('guards', function (): void {
    it('checks the forwarded Origin against Allowed websites', function (): void {
        liveChatOn(['allowed_domains' => ['smartjunior.com.bd', 'localhost:3000']]);

        lc('POST', '/session', ['locale' => 'bn'])->assertForbidden();
        lc('POST', '/session', ['locale' => 'bn'], null, ['X-Visitor-Origin' => 'https://evil.example'])->assertForbidden();
        lc('POST', '/session', ['locale' => 'bn'], null, ['X-Visitor-Origin' => 'https://shop.smartjunior.com.bd'])->assertForbidden();
        lc('POST', '/session', ['locale' => 'bn'], null, ['X-Visitor-Origin' => 'https://smartjunior.com.bd'])->assertCreated();
        lc('POST', '/session', ['locale' => 'bn'], null, ['X-Visitor-Origin' => 'http://localhost:3000'])->assertCreated();
        lc('POST', '/session', ['locale' => 'bn'], null, ['X-Visitor-Origin' => 'http://localhost:4000'])->assertForbidden();
        // The config stays readable: the widget decides whether to show itself.
        lc('GET', '/config?locale=bn')->assertOk();
    });

    it('needs the storefront token', function (): void {
        auth()->forgetGuards();
        $this->postJson(LC.'/session', ['locale' => 'bn'])->assertUnauthorized();
    });

    it('limits messages per session and new sessions per IP', function (): void {
        $token = lcStart();
        for ($i = 0; $i < ApiServiceProvider::LIVE_CHAT_SEND_PER_SESSION_PER_MINUTE; $i++) {
            lc('POST', '/messages', ['client_message_id' => (string) Str::uuid(), 'body' => 'm'.$i], $token)->assertCreated();
        }
        lc('POST', '/messages', ['client_message_id' => (string) Str::uuid(), 'body' => 'one too many'], $token)->assertStatus(429)->assertHeader('Retry-After');
        // Another visitor on another IP is not affected.
        $other = lcStart();
        lc('POST', '/messages', ['client_message_id' => (string) Str::uuid(), 'body' => 'hi'], $other, [], '203.0.113.99')->assertCreated();

        for ($i = 0; $i < ApiServiceProvider::LIVE_CHAT_START_PER_IP_PER_HOUR; $i++) {
            lc('POST', '/session', ['locale' => 'bn'], null, [], '198.51.100.7');
        }
        lc('POST', '/session', ['locale' => 'bn'], null, [], '198.51.100.7')->assertStatus(429);
    });
});

it('never logs the visitor phone (rule 20)', function (): void {
    $logged = [];
    Illuminate\Support\Facades\Event::listen(Illuminate\Log\Events\MessageLogged::class, function (Illuminate\Log\Events\MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.json_encode($e->context);
    });
    [$token, $c] = lcThread();
    lc('PUT', '/identity', ['name' => 'Rafi', 'phone' => '01912345678'], $token)->assertOk();
    lc('POST', '/leave-message', ['client_message_id' => (string) Str::uuid(), 'body' => 'call me', 'phone' => '01912345678'], $token)->assertCreated();
    lcShopLine($c, ['body' => 'ok', 'delivery_status' => DeliveryStatus::Queued, 'sent_at' => null]);
    app()->call([new SendInboxMessage(ConversationMessage::query()->latest('id')->firstOrFail()->id), 'handle']);

    expect(implode("\n", $logged))->not->toContain('1912345678');
});

describe('offline leave a message', function (): void {
    it('creates the conversation with the message and the optional phone for a call back', function (): void {
        $token = lcStart();

        lc('POST', '/leave-message', ['client_message_id' => (string) Str::uuid(), 'body' => 'অর্ডার নিয়ে কথা বলতে চাই, কল দিবেন?', 'name' => 'Rafi', 'phone' => '+8801912345678'], $token)->assertCreated();

        $c = Conversation::query()->sole();
        $s = LiveChatSession::query()->sole();
        expect($c->channel)->toBe(InboxChannel::LiveChat)->and($c->contact_phone)->toBe('+8801912345678')->and($c->needs_human)->toBeTrue()
            ->and($s->left_message_at)->not->toBeNull();

        lc('POST', '/leave-message', ['client_message_id' => (string) Str::uuid(), 'body' => 'no phone this time'], $token)->assertCreated();
        lc('POST', '/leave-message', ['client_message_id' => (string) Str::uuid(), 'body' => 'bad phone', 'phone' => '01112345678'], $token)->assertUnprocessable();
        expect(ConversationMessage::query()->count())->toBe(2);
    });
});

describe('order tracking in chat', function (): void {
    it('answers only to the order number plus phone digits, and a mismatch never says which part', function (): void {
        $token = lcStart();
        $order = Order::factory()->create(['shipping_phone' => '+8801712345678']);

        $code = $order->tracking_code; // audit S-2: the last 4 digits need the order's tracking code

        lc('POST', '/orders/track', ['number' => $order->number, 'phone' => '5678', 'code' => $code], $token)->assertOk()->assertJsonPath('number', $order->number);
        $wrongPhone = lc('POST', '/orders/track', ['number' => $order->number, 'phone' => '0000', 'code' => $code], $token)->assertNotFound()->json('detail');
        $wrongNumber = lc('POST', '/orders/track', ['number' => 'TMB-26-99999', 'phone' => '5678', 'code' => $code], $token)->assertNotFound()->json('detail');
        expect($wrongPhone)->toBe($wrongNumber);
        lc('POST', '/orders/track', ['number' => $order->number], $token)->assertUnprocessable();
        lc('POST', '/orders/track', ['number' => $order->number, 'phone' => '5678'], $token)->assertUnprocessable();
        lc('POST', '/orders/track', ['number' => $order->number, 'phone' => '5678', 'code' => $code])->assertNotFound();
    });
});

describe('admin', function (): void {
    it('shows the VISITOR block: presence, page without query string, source, typing, left, returning', function (): void {
        [$token, $c] = lcThread();
        lc('POST', '/presence', ['path' => '/categories/puzzles?utm_campaign=x&phone=017', 'locale' => 'bn'], $token)->assertNoContent();
        lc('POST', '/typing', ['typing' => true], $token)->assertNoContent();
        lcAdmin();

        $v = $this->getJson("/api/v1/admin/inbox/conversations/{$c->id}")->assertOk()->json('visitor');
        expect($v)->toMatchArray(['online' => true, 'typing' => true, 'left_at' => null, 'returning' => false, 'visits' => 1, 'device' => 'mobile', 'current_page' => '/categories/puzzles', 'source' => 'google'])
            ->and($v['started_on'])->toBe(['path' => '/products/gym-mat', 'source' => 'google'])
            ->and(array_column($v['pages'], 'path'))->toBe(['/products/gym-mat', '/categories/puzzles'])
            ->and(json_encode($v))->not->toContain('phone=')->not->toContain('utm_campaign');
        $this->getJson('/api/v1/admin/inbox/conversations')->assertOk()->assertJsonPath('data.0.visitor.typing', true);

        lc('POST', '/leave', [], $token)->assertNoContent();
        auth()->forgetGuards();
        $this->actingAs(User::query()->latest('id')->firstOrFail(), 'web');
        $v = $this->getJson("/api/v1/admin/inbox/conversations/{$c->id}")->json('visitor');
        expect($v['online'])->toBeFalse()->and($v['left_at'])->not->toBeNull()->and($v['typing'])->toBeFalse();
    });

    it('masks the visitor phone without customers.view_pii and marks the matched customer unverified (rule 20)', function (): void {
        $customer = Customer::factory()->create(['phone' => '+8801841523907']);
        [$token, $c] = lcThread();
        lc('PUT', '/identity', ['phone' => '01841523907'], $token)->assertOk();

        (new RolesAndPermissionsSeeder)->run();
        $role = RoleModel::findOrCreate('live_chat_inbox_only', 'web');
        $role->syncPermissions([Permission::InboxView->value, Permission::CustomersView->value]);
        $user = User::factory()->create()->refresh();
        $user->assignRole($role);
        auth()->forgetGuards();
        $this->actingAs($user->refresh(), 'web');

        $res = $this->getJson("/api/v1/admin/inbox/conversations/{$c->id}")->assertOk();
        expect($res->json('visitor'))->toMatchArray(['phone_masked' => '018****3907', 'phone' => null, 'customer' => ['id' => $customer->id, 'verified' => false]])
            ->and($res->getContent())->not->toContain('1841523907');

        lcAdmin(Role::OrderOperator);
        $this->getJson("/api/v1/admin/inbox/conversations/{$c->id}")->assertJsonPath('visitor.phone', '+8801841523907');
    });

    it('reads and saves the live-chat settings, audited, and the hub reports the channel', function (): void {
        $owner = lcAdmin();
        $this->getJson('/api/v1/admin/settings/live-chat')->assertOk()
            ->assertJsonPath('ask_identity', 'optional')->assertJsonPath('office_hours.open', '09:00')->assertJsonPath('office_hours.close', '00:00')
            ->assertJsonPath('show_staff_names', true)->assertJsonPath('ai_enabled', true)->assertJsonPath('quick_questions.talk_to_person', true);

        $this->putJson('/api/v1/admin/settings/live-chat', lcSettingsBody(['show_staff_names' => false]))->assertOk()
            ->assertJsonPath('show_staff_names', false)->assertJsonPath('allowed_domains', ['smartjunior.com.bd', 'www.smartjunior.com.bd'])
            ->assertJsonPath('quick_questions.delivery_charge', false);

        $audit = AuditSensitive::query()->where('action', AuditAction::CredentialChanged->value)->latest('id')->firstOrFail();
        expect($audit->user_id)->toBe($owner->id)->and($audit->after['scope'])->toBe('inbox_live_chat')->and($audit->after['show_staff_names'])->toBeFalse()
            ->and($audit->before['show_staff_names'])->toBeTrue();

        $this->putJson('/api/v1/admin/settings/live-chat', lcSettingsBody(['ask_identity' => 'required']))->assertUnprocessable();
        $this->putJson('/api/v1/admin/settings/live-chat', lcSettingsBody(['allowed_domains' => ['https://smartjunior.com.bd/x']]))->assertUnprocessable();
        $this->putJson('/api/v1/admin/settings/live-chat', lcSettingsBody(['quick_questions' => ['order_status' => true, 'delivery_charge' => true, 'stock' => true, 'talk_to_person' => false]]))->assertUnprocessable();
        $this->putJson('/api/v1/admin/settings/live-chat', lcSettingsBody(['office_hours' => ['open' => '25:00', 'close' => '20:00']]))->assertUnprocessable();

        $hub = collect($this->getJson('/api/v1/admin/integrations')->assertOk()->json('data'))->firstWhere('key', 'live_chat');
        expect($hub)->toMatchArray(['status' => 'connected_live', 'enabled' => true]);
    });
});

describe('role matrix', function (): void {
    it('guards GET /settings/live-chat with settings.view', function (): void {
        RoleMatrix::assert($this, Permission::SettingsView, fn () => $this->getJson('/api/v1/admin/settings/live-chat'));
    });

    it('guards PUT /settings/live-chat with settings.manage_integrations', function (): void {
        RoleMatrix::assert($this, Permission::SettingsManageIntegrations, fn () => $this->putJson('/api/v1/admin/settings/live-chat', lcSettingsBody()));
    });
});
