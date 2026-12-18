<?php

declare(strict_types=1);

use App\Domain\Ai\Inbox\AutoReply\AutoReplyToConversation;
use App\Domain\Ai\Services\AiDrivers;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Actions\SendWelcome;
use App\Domain\Inbox\Drivers\InstagramDriver;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\DTOs\OutboundMessage;
use App\Domain\Inbox\Enums\ConversationStatus;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxWebhookReceipt;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\AutoReplySettings;
use App\Domain\Inbox\Services\FollowUpSettings;
use App\Domain\Inbox\Services\InboxChannels;
use App\Domain\Inbox\Services\InboxChannelSettings;
use App\Domain\Inbox\Services\ReplyWindow;
use App\Domain\Inbox\Services\TypingIndicator;
use App\Domain\Inbox\Services\WelcomeSettings;
use App\Domain\Inbox\Support\MetaSignature;
use App\Domain\Inbox\Support\ReplyText;
use App\Models\AuditSensitive;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Instagram Direct as an inbox channel, F7 (docs/_design/10-inbox-free-replies.md §13). Reached
 * through the connected Facebook Page: Messenger's Page token, app secret and verify token.
 * Every Meta answer here is hand-authored from Meta's published docs — no Instagram account,
 * Page or Meta app exists (UNVERIFIED).
 */

const IG_SETTINGS = '/api/v1/admin/settings/inbox-channels';
const IG_PAGE_ID = '151784545352643';
const IG_ACCOUNT_ID = '17841400000000001';
const IG_PAGE_TOKEN = 'EAAG-ig-page-token-TEST-0009-long-enough-to-hint';
const IG_GRAPH = 'https://graph.facebook.com/v27.0/';
const IG_THREAD = '1234567890123456';

beforeEach(function (): void {
    Http::preventStrayRequests();
    InboxFixtures::configure();
    config([
        'app.url' => 'https://admin.toymart.test',
        'inbox.graph_base_url' => 'https://graph.facebook.com',
        'inbox.graph_version' => 'v27.0',
        'inbox.instagram.driver' => 'log',
        'inbox.instagram.account_id' => null,
        'inbox.messenger.human_agent' => false,
        'inbox.messenger.app_id' => '987654321012345',
        'inbox.messenger.login_config_id' => null,
    ]);
});

function igAdmin(): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** The Page connected and its Instagram account saved, sending on. */
function igConnected(string $driver = 'instagram'): void
{
    config([
        'inbox.messenger.page_id' => IG_PAGE_ID,
        'inbox.messenger.page_access_token' => IG_PAGE_TOKEN,
        'inbox.instagram.account_id' => IG_ACCOUNT_ID,
        'inbox.instagram.driver' => $driver,
    ]);
}

function igConversation(array $attributes = []): Conversation
{
    return InboxFixtures::conversation([
        'channel' => InboxChannel::Instagram,
        'external_thread_id' => IG_THREAD,
        'contact_name' => null,
        'contact_phone' => null,
        ...$attributes,
    ]);
}

function igWrites(string $text, ?string $thread = null): ConversationMessage
{
    $message = app(IngestInboundMessage::class)->handle(InboxChannel::Instagram, new InboundMessage(
        threadId: $thread ?? (string) random_int(1_000_000_000_000_000, 9_999_999_999_999_999),
        providerMessageId: 'aWdf'.bin2hex(random_bytes(8)),
        body: $text,
        sentAt: now(),
    ));
    assert($message instanceof ConversationMessage);

    return $message;
}

function igReply(string $shortcut, string $body, array $exact = [], array $attributes = []): SavedReply
{
    $reply = SavedReply::query()->create(['name' => ucfirst($shortcut), 'shortcut' => $shortcut, ...$attributes]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $body]);
    foreach ($exact as $line) {
        $reply->triggers()->create(['kind' => SavedReplyTriggerKind::Exact, 'raw' => $line, 'normalized' => ReplyText::key($line)]);
    }

    return $reply->refresh();
}

describe('webhook', function (): void {
    it('creates an Instagram conversation by IGSID from a signed text message', function (): void {
        InboxFixtures::post($this, 'instagram', InboxFixtures::body('instagram-text'))->assertOk();

        $conversation = Conversation::query()->sole();
        expect($conversation->channel)->toBe(InboxChannel::Instagram)
            ->and($conversation->external_thread_id)->toBe(IG_THREAD)
            ->and($conversation->contact_phone)->toBeNull()
            ->and($conversation->customer_id)->toBeNull()
            ->and($conversation->last_inbound_at?->equalTo(Carbon::createFromTimestampMsUTC(1763190720000)))->toBeTrue();
        $message = ConversationMessage::query()->sole();
        expect($message->channel)->toBe(InboxChannel::Instagram)
            ->and($message->body)->toBe('Apu, ei lego set er dam koto?')
            ->and(InboxWebhookReceipt::query()->sole()->channel)->toBe(InboxChannel::Instagram);
    });

    it('takes an `object: instagram` body posted to the Messenger URL as Instagram', function (): void {
        InboxFixtures::post($this, 'messenger', InboxFixtures::body('instagram-text'))->assertOk();

        expect(Conversation::query()->sole()->channel)->toBe(InboxChannel::Instagram)
            ->and(InboxWebhookReceipt::query()->sole()->channel)->toBe(InboxChannel::Instagram);
    });

    it('refuses a missing or wrong signature with 401 and writes nothing', function (?string $signature): void {
        $body = InboxFixtures::body('instagram-text');

        InboxFixtures::post($this, 'instagram', $body, $signature)->assertStatus(401);

        expect(InboxWebhookReceipt::query()->count())->toBe(0)
            ->and(Conversation::query()->count())->toBe(0)
            ->and(ConversationMessage::query()->count())->toBe(0);
    })->with([
        'missing' => [null],
        'WhatsApp secret' => [MetaSignature::sign(InboxFixtures::body('instagram-text'), InboxFixtures::WA_SECRET)],
        'another secret' => [MetaSignature::sign(InboxFixtures::body('instagram-text'), 'another-secret')],
    ]);

    it('answers the subscription handshake with the Messenger verify token only', function (): void {
        $this->get('/api/v1/webhooks/inbox/instagram?hub.mode=subscribe&hub.verify_token='.InboxFixtures::FB_VERIFY.'&hub.challenge=4242')
            ->assertOk()->assertSeeText('4242');
        $this->getJson('/api/v1/webhooks/inbox/instagram?hub.mode=subscribe&hub.verify_token='.InboxFixtures::WA_VERIFY.'&hub.challenge=1')->assertStatus(403);
    });

    it('ignores echoes and marks what we sent as read on a seen receipt', function (): void {
        InboxFixtures::post($this, 'instagram', InboxFixtures::body('instagram-text'))->assertOk();
        $conversation = Conversation::query()->sole();
        $sent = ConversationMessage::query()->create([
            'conversation_id' => $conversation->id, 'channel' => InboxChannel::Instagram, 'direction' => MessageDirection::Out,
            'kind' => MessageKind::Text, 'body' => '৳2,450, apu.', 'delivery_status' => DeliveryStatus::Sent,
            'provider_message_id' => 'aWdfZAG1faXRlbToxOklHTWVzc2FnZAUlEOjE3ODQxNDAwMDAwMDAwMDAy', 'sent_at' => Carbon::createFromTimestampMsUTC(1763190800000),
        ]);

        InboxFixtures::post($this, 'instagram', InboxFixtures::body('instagram-echo-read'))->assertOk();

        expect(ConversationMessage::query()->where('direction', MessageDirection::In->value)->count())->toBe(1)
            ->and($sent->refresh()->delivery_status)->toBe(DeliveryStatus::Read);
    });

    it('records attachments and unsupported media as unsupported, and ignores an unsent message', function (): void {
        InboxFixtures::post($this, 'instagram', InboxFixtures::body('instagram-attachment'))->assertOk();

        $messages = ConversationMessage::query()->orderBy('id')->get();
        expect($messages)->toHaveCount(2)
            ->and($messages[0]->body)->toBeNull()
            ->and($messages[0]->meta)->toBe(['type' => 'image'])
            ->and($messages[1]->meta)->toBe(['type' => 'unsupported'])
            ->and(Conversation::query()->sole()->last_message_preview)->toBe('[unsupported]');
    });

    it('parses nothing from a Page body or garbage', function (): void {
        $driver = new InstagramDriver(app(InboxChannelSettings::class));

        expect($driver->parse(InboxFixtures::body('messenger-text')))->toBe([])
            ->and($driver->parse('not json'))->toBe([]);
    });
});

describe('reply window', function (): void {
    it('is open for 24 hours, then closed — or Human Agent for 7 days with the switch on', function (): void {
        $window = app(ReplyWindow::class);

        expect($window->for(igConversation(['last_inbound_at' => now()->subHours(2)]))->state)->toBe(ReplyState::Open)
            ->and($window->for(igConversation(['external_thread_id' => 'x2', 'last_inbound_at' => now()->subHours(25)]))->state)->toBe(ReplyState::Closed);

        Setting::put(ReplyWindow::HUMAN_AGENT_SETTING, true, SettingGroup::Notification);
        expect($window->for(igConversation(['external_thread_id' => 'x3', 'last_inbound_at' => now()->subDays(3)]))->state)->toBe(ReplyState::HumanAgent)
            ->and($window->for(igConversation(['external_thread_id' => 'x4', 'last_inbound_at' => now()->subDays(8)]))->state)->toBe(ReplyState::Closed);
    });
});

describe('sending', function (): void {
    it('sends nothing with the default log driver', function (): void {
        config(['inbox.messenger.page_id' => IG_PAGE_ID, 'inbox.messenger.page_access_token' => IG_PAGE_TOKEN, 'inbox.instagram.account_id' => IG_ACCOUNT_ID]);
        Http::fake();

        expect(app(InboxChannels::class)->sender(InboxChannel::Instagram)->name())->toBe('log');
        $c = igConversation();
        $m = ConversationMessage::query()->create(['conversation_id' => $c->id, 'channel' => InboxChannel::Instagram, 'direction' => MessageDirection::Out, 'kind' => MessageKind::Text, 'body' => 'Hi', 'delivery_status' => DeliveryStatus::Queued]);
        SendInboxMessage::dispatchSync($m->id);

        Http::assertNothingSent();
        expect(app(InboxChannels::class)->sender(InboxChannel::Instagram)->isVerified())->toBeFalse();
    });

    it('posts the documented Send API shape to the Page with the Page token, outside any transaction', function (): void {
        igConnected();
        $c = igConversation();
        Http::fake([IG_GRAPH.'*' => Http::response(['recipient_id' => IG_THREAD, 'message_id' => 'aWdf_SENT_0001'])]);
        $m = ConversationMessage::query()->create(['conversation_id' => $c->id, 'channel' => InboxChannel::Instagram, 'direction' => MessageDirection::Out, 'kind' => MessageKind::Text, 'body' => 'দাম ৳2,450। Delivery 2 din.', 'delivery_status' => DeliveryStatus::Queued]);

        SendInboxMessage::dispatchSync($m->id);

        Http::assertSent(fn (HttpRequest $r): bool => $r->url() === IG_GRAPH.IG_PAGE_ID.'/messages'
            && $r->hasHeader('Authorization', 'Bearer '.IG_PAGE_TOKEN)
            && ! str_contains($r->url(), 'access_token')
            && $r['recipient'] === ['id' => IG_THREAD]
            && $r['messaging_type'] === 'RESPONSE' && ! isset($r['tag'])
            && $r['message'] === ['text' => 'দাম ৳2,450। Delivery 2 din.']);
        expect($m->refresh()->delivery_status)->toBe(DeliveryStatus::Sent)->and($m->provider_message_id)->toBe('aWdf_SENT_0001');
    });

    it('tags a late human reply HUMAN_AGENT and a proactive follow-up UPDATE', function (): void {
        igConnected();
        Setting::put(ReplyWindow::HUMAN_AGENT_SETTING, true, SettingGroup::Notification);
        Http::fake([IG_GRAPH.'*' => Http::response(['recipient_id' => IG_THREAD, 'message_id' => 'aWdf_SENT_0002'])]);
        $late = igConversation(['last_inbound_at' => now()->subDays(2)]);
        $m = ConversationMessage::query()->create(['conversation_id' => $late->id, 'channel' => InboxChannel::Instagram, 'direction' => MessageDirection::Out, 'kind' => MessageKind::Text, 'body' => 'Sorry for the wait.', 'delivery_status' => DeliveryStatus::Queued, 'sender_user_id' => igAdmin()->id]);

        SendInboxMessage::dispatchSync($m->id);
        Http::assertSent(fn (HttpRequest $r): bool => $r['messaging_type'] === 'MESSAGE_TAG' && $r['tag'] === 'HUMAN_AGENT');

        $driver = new InstagramDriver(app(InboxChannelSettings::class));
        $driver->send(new OutboundMessage(InboxChannel::Instagram, 1, IG_THREAD, 'Still want it?', messagingType: 'UPDATE'));
        Http::assertSent(fn (HttpRequest $r): bool => $r['messaging_type'] === 'UPDATE' && $r['message'] === ['text' => 'Still want it?']);
    });

    it('splits text over 1,000 bytes on whitespace, never inside a Bangla character', function (): void {
        igConnected();
        Http::fake([IG_GRAPH.'*' => Http::sequence()->push(['message_id' => 'aWdf_1'])->push(['message_id' => 'aWdf_2'])]);
        $text = trim(str_repeat('খেলনাটা খুব ভালো। ', 40)); // ~1,800 bytes

        $result = (new InstagramDriver(app(InboxChannelSettings::class)))->send(new OutboundMessage(InboxChannel::Instagram, 7, IG_THREAD, $text));

        expect($result->accepted)->toBeTrue()->and($result->providerMessageId)->toBe('aWdf_1');
        $sent = [];
        Http::assertSent(function (HttpRequest $r) use (&$sent): bool {
            $sent[] = $r['message']['text'];

            return true;
        });
        expect($sent)->toHaveCount(2)
            ->and(implode(' ', $sent))->toBe($text);
        foreach ($sent as $part) {
            expect(strlen($part))->toBeLessThanOrEqual(1000)->and(mb_check_encoding($part, 'UTF-8'))->toBeTrue();
        }
        foreach (InstagramDriver::chunks(str_repeat('ক', 700), 1000) as $part) {
            expect(mb_check_encoding($part, 'UTF-8'))->toBeTrue()->and(strlen($part))->toBeLessThanOrEqual(1000);
        }
    });

    it('rejects a Meta refusal and retries a 5xx', function (): void {
        igConnected();
        Http::fake([IG_GRAPH.'*' => Http::sequence()
            ->push(['error' => ['code' => 10, 'message' => 'This message is sent outside of allowed window.']], 400)
            ->push(['error' => ['code' => 2, 'message' => 'Service temporarily unavailable']], 503)]);
        $driver = new InstagramDriver(app(InboxChannelSettings::class));

        $result = $driver->send(new OutboundMessage(InboxChannel::Instagram, 1, IG_THREAD, 'x'));
        expect($result->accepted)->toBeFalse()->and($result->code)->toBe('provider_error:10');
        expect(fn () => $driver->send(new OutboundMessage(InboxChannel::Instagram, 2, IG_THREAD, 'y')))->toThrow(RuntimeException::class);
    });

    it('shows seen and typing with one sender action per request', function (): void {
        igConnected();
        Http::fake([IG_GRAPH.'*' => Http::response(['recipient_id' => IG_THREAD])]);

        app(TypingIndicator::class)->show(igConversation(), null);

        Http::assertSentInOrder([
            fn (HttpRequest $r): bool => $r->data() === ['recipient' => ['id' => IG_THREAD], 'sender_action' => 'mark_seen'],
            fn (HttpRequest $r): bool => $r->data() === ['recipient' => ['id' => IG_THREAD], 'sender_action' => 'typing_on'],
        ]);
    });
});

describe('free replies on Instagram', function (): void {
    beforeEach(function (): void {
        Queue::fake();
        $this->ai = AiDrivers::fake();
    });

    it('answers a matching message for free, with no AI call', function (): void {
        igReply('price', 'Dam ৳2,450, apu. Order korte link e click korun.', ['dam koto'], ['auto_send' => true]);
        $m = igWrites('Apu, dam koto?');

        app()->call([new AutoReplyToConversation($m->conversation_id, $m->id), 'handle']);

        $answer = ConversationMessage::query()->where('conversation_id', $m->conversation_id)->where('meta->author', 'auto')->sole();
        expect($answer->channel)->toBe(InboxChannel::Instagram)->and($this->ai->sent)->toBe([]);
        Queue::assertPushed(SendInboxMessage::class, fn (SendInboxMessage $job): bool => $job->messageId === $answer->id);
    });

    it('welcomes on Instagram only when its switch is on (off by default)', function (): void {
        $hello = igReply('hello', 'আসসালামু আলাইকুম! Smart Junior-এ স্বাগতম।');
        app(WelcomeSettings::class)->save(array_replace_recursive(WelcomeSettings::DEFAULTS, ['enabled' => true, 'new_reply_id' => $hello->id]), null);
        expect(app(WelcomeSettings::class)->enabledFor(InboxChannel::Instagram))->toBeFalse();

        $first = igWrites('hi');
        expect(app(SendWelcome::class)->handle(Conversation::query()->findOrFail($first->conversation_id), $first))->toBeFalse();

        app(WelcomeSettings::class)->save(array_replace_recursive(WelcomeSettings::DEFAULTS, ['enabled' => true, 'new_reply_id' => $hello->id, 'channels' => ['instagram' => true]]), null);
        $second = igWrites('hello');
        expect(app(SendWelcome::class)->handle(Conversation::query()->findOrFail($second->conversation_id), $second))->toBeTrue()
            ->and(ConversationMessage::query()->where('conversation_id', $second->conversation_id)->where('meta->author', 'welcome')->sole()->channel)->toBe(InboxChannel::Instagram);
    });

    it('keeps the AI and follow-ups off on Instagram until switched on', function (): void {
        app(AutoReplySettings::class)->save(array_replace_recursive(AutoReplySettings::DEFAULTS, ['enabled' => true]), null);
        app(FollowUpSettings::class)->save(array_replace_recursive(FollowUpSettings::DEFAULTS, ['enabled' => true]), null);
        expect(app(AutoReplySettings::class)->enabledFor(InboxChannel::Instagram))->toBeFalse()
            ->and(app(FollowUpSettings::class)->channelOn(InboxChannel::Instagram))->toBeFalse()
            ->and(app(FollowUpSettings::class)->watchedChannels())->not->toContain(InboxChannel::Instagram);

        app(AutoReplySettings::class)->save(array_replace_recursive(AutoReplySettings::DEFAULTS, ['enabled' => true, 'channels' => ['instagram' => true]]), null);
        app(FollowUpSettings::class)->save(array_replace_recursive(FollowUpSettings::DEFAULTS, ['enabled' => true, 'channels' => ['instagram' => true]]), null);
        expect(app(AutoReplySettings::class)->enabledFor(InboxChannel::Instagram))->toBeTrue()
            ->and(app(FollowUpSettings::class)->watchedChannels())->toContain(InboxChannel::Instagram);
    });

    it('saves the Instagram switches through the settings endpoints, keeping them when a client leaves them out', function (): void {
        igAdmin();
        $hello = igReply('hello', 'Hi!');

        $this->putJson('/api/v1/admin/inbox/welcome', [
            'enabled' => true, 'new_reply_id' => $hello->id, 'returning_reply_id' => null, 'quiet_hours' => 168,
            'channels' => ['whatsapp' => true, 'messenger' => true, 'instagram' => true],
        ])->assertOk()->assertJsonPath('channels.instagram', true);
        // An older client without the key keeps the saved switch (additive, rule 13).
        $this->putJson('/api/v1/admin/inbox/welcome', [
            'enabled' => true, 'new_reply_id' => $hello->id, 'returning_reply_id' => null, 'quiet_hours' => 168,
            'channels' => ['whatsapp' => true, 'messenger' => false],
        ])->assertOk()->assertJsonPath('channels.instagram', true)->assertJsonPath('channels.messenger', false);

        $this->getJson('/api/v1/admin/inbox/follow-ups/settings')->assertOk()->assertJsonPath('channels.instagram', false);
        $this->getJson('/api/v1/admin/settings/inbox-auto-reply')->assertOk()->assertJsonPath('channels.instagram', false);
    });
});

describe('connection', function (): void {
    it('asks for the Instagram permissions only when the box is ticked', function (): void {
        igAdmin();
        $query = function (array $body): array {
            parse_str((string) parse_url((string) $this->postJson(IG_SETTINGS.'/messenger/login', $body)->assertOk()->json('url'), PHP_URL_QUERY), $q);

            return $q;
        };

        // F6 added the comment permissions; pages_read_engagement is asked once.
        expect($query([])['scope'])->toBe('pages_show_list,pages_manage_metadata,pages_messaging,pages_read_engagement,pages_read_user_content,pages_manage_engagement')
            ->and($query(['instagram' => true])['scope'])->toBe('pages_show_list,pages_manage_metadata,pages_messaging,pages_read_engagement,pages_read_user_content,pages_manage_engagement,instagram_basic,instagram_manage_messages,instagram_manage_comments');
    });

    it('saves the Page’s Instagram account at connect when asked, without turning replies on', function (): void {
        $admin = igAdmin();
        Http::fake([
            IG_GRAPH.'oauth/access_token*' => Http::sequence()->push(['access_token' => 'short'])->push(['access_token' => 'long']),
            IG_GRAPH.'me/accounts*' => Http::response(['data' => [['id' => IG_PAGE_ID, 'name' => 'Smart Junior', 'access_token' => IG_PAGE_TOKEN, 'tasks' => ['MESSAGING', 'MANAGE']]]]),
            IG_GRAPH.IG_PAGE_ID.'/subscribed_apps*' => Http::response(['success' => true]),
            IG_GRAPH.IG_PAGE_ID.'?*' => Http::response(['instagram_business_account' => ['id' => IG_ACCOUNT_ID, 'username' => 'smartjunior.bd'], 'id' => IG_PAGE_ID]),
        ]);
        parse_str((string) parse_url((string) $this->postJson(IG_SETTINGS.'/messenger/login', ['instagram' => true])->json('url'), PHP_URL_QUERY), $q);
        $session = $this->postJson(IG_SETTINGS.'/messenger/login/finish', ['code' => 'c', 'state' => $q['state']])->assertOk()->json('session');

        $this->postJson(IG_SETTINGS.'/messenger/connect', ['session' => $session, 'page_id' => IG_PAGE_ID])->assertOk()
            ->assertJsonPath('instagram.state', 'connected')
            ->assertJsonPath('instagram.account_id', IG_ACCOUNT_ID)
            ->assertJsonPath('instagram.username', 'smartjunior.bd')
            ->assertJsonPath('instagram.enabled', false)
            ->assertJsonPath('instagram.driver', 'log')
            ->assertJsonPath('instagram.verified', false)
            ->assertJsonPath('instagram.webhook_url', 'https://admin.toymart.test/api/v1/webhooks/inbox/instagram');

        Http::assertSent(fn (HttpRequest $r): bool => str_starts_with($r->url(), IG_GRAPH.IG_PAGE_ID.'?') && $r['fields'] === 'instagram_business_account{id,username}'
            && $r->hasHeader('Authorization', 'Bearer '.IG_PAGE_TOKEN));
        expect(AuditSensitive::query()->latest('id')->firstOrFail()->after)->toMatchArray(['instagram_account_id' => IG_ACCOUNT_ID])
            ->and($admin->id)->toBeInt();
    });

    it('says what is missing: Facebook first, then the account', function (): void {
        igAdmin();
        $this->getJson(IG_SETTINGS)->assertOk()->assertJsonPath('instagram.state', 'needs_facebook');
        $this->putJson(IG_SETTINGS.'/instagram', ['enabled' => true])->assertStatus(409)->assertJsonPath('type', 'https://smartjunior.com.bd/problems/conflict');

        config(['inbox.messenger.page_id' => IG_PAGE_ID, 'inbox.messenger.page_access_token' => IG_PAGE_TOKEN]);
        $this->getJson(IG_SETTINGS)->assertJsonPath('instagram.state', 'not_connected');
        $this->putJson(IG_SETTINGS.'/instagram', ['enabled' => true])->assertStatus(409);
        $this->putJson(IG_SETTINGS.'/instagram', ['enabled' => 'yes'])->assertUnprocessable();
    });

    it('switches Instagram replies on and off, audited, never verified', function (): void {
        $admin = igAdmin();
        igConnected('log');

        $this->putJson(IG_SETTINGS.'/instagram', ['enabled' => true])->assertOk()
            ->assertJsonPath('instagram.enabled', true)->assertJsonPath('instagram.driver', 'instagram')->assertJsonPath('instagram.verified', false);
        expect(app(InboxChannels::class)->sender(InboxChannel::Instagram))->toBeInstanceOf(InstagramDriver::class);
        $audit = AuditSensitive::query()->latest('id')->firstOrFail();
        expect($audit->user_id)->toBe($admin->id)->and($audit->after)->toBe(['scope' => 'inbox_instagram', 'driver' => 'instagram', 'via' => 'switch']);

        $this->putJson(IG_SETTINGS.'/instagram', ['enabled' => false])->assertOk()->assertJsonPath('instagram.enabled', false);
        $count = AuditSensitive::query()->count();
        $this->putJson(IG_SETTINGS.'/instagram', ['enabled' => false])->assertOk();
        expect(AuditSensitive::query()->count())->toBe($count);
    });

    it('tests the connection against the Page’s linked account', function (): void {
        igAdmin();
        igConnected();
        Http::fake([IG_GRAPH.IG_PAGE_ID.'*' => Http::sequence()
            ->push(['instagram_business_account' => ['id' => IG_ACCOUNT_ID, 'username' => 'smartjunior.bd']])
            ->push(['instagram_business_account' => ['id' => '17841499999999999', 'username' => 'someone.else']])
            ->push(['id' => IG_PAGE_ID])]);

        $this->postJson(IG_SETTINGS.'/instagram/test')->assertOk()
            ->assertJsonPath('channel', 'instagram')->assertJsonPath('ok', true)->assertJsonPath('display_name', '@smartjunior.bd');
        $this->getJson(IG_SETTINGS)->assertJsonPath('instagram.last_check.ok', true);
        $this->postJson(IG_SETTINGS.'/instagram/test')->assertOk()->assertJsonPath('ok', false)->assertJsonPath('error_code', 'account_changed');
        $this->postJson(IG_SETTINGS.'/instagram/test')->assertOk()->assertJsonPath('ok', false)->assertJsonPath('error_code', 'no_instagram_account');
        expect(json_encode(AuditSensitive::query()->get()->toArray()))->not->toContain(IG_PAGE_TOKEN);
    });

    it('removes the Instagram account when the Page is disconnected, and has no disconnect of its own', function (): void {
        igAdmin();
        Http::fake();
        foreach (['page_id' => IG_PAGE_ID, 'page_access_token' => IG_PAGE_TOKEN] as $name => $value) {
            Setting::put(InboxChannelSettings::key(InboxChannel::Messenger, $name), $value, SettingGroup::Notification, $name === 'page_access_token');
        }
        Setting::put('inbox.instagram.account_id', IG_ACCOUNT_ID, SettingGroup::Notification);
        Setting::put('inbox.instagram.username', 'smartjunior.bd', SettingGroup::Notification);
        Setting::put('inbox.instagram.driver', 'instagram', SettingGroup::Notification);

        $this->postJson(IG_SETTINGS.'/instagram/disconnect')->assertNotFound();
        $this->postJson(IG_SETTINGS.'/messenger/disconnect')->assertOk()
            ->assertJsonPath('instagram.state', 'needs_facebook')
            ->assertJsonPath('instagram.account_id', null)
            ->assertJsonPath('instagram.enabled', false);
    });

    it('lists Instagram in the channel summary, never ready without the Page', function (): void {
        $row = collect(app(InboxChannels::class)->summary())->firstWhere('channel', 'instagram');
        expect($row)->toMatchArray(['driver' => 'log', 'verified' => false, 'webhook_ready' => true, 'send_ready' => false]);

        igConnected();
        expect(collect(app(InboxChannels::class)->summary())->firstWhere('channel', 'instagram'))->toMatchArray(['driver' => 'instagram', 'send_ready' => true]);
    });

    it('guards the Instagram switch with settings.manage_integrations', function (Role $role, bool $allowed): void {
        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->putJson(IG_SETTINGS.'/instagram', ['enabled' => false]));
    })->with(RoleMatrix::dataset(Permission::SettingsManageIntegrations));
});

describe('list', function (): void {
    it('filters the inbox by the Instagram channel', function (): void {
        igAdmin();
        igConversation();
        InboxFixtures::conversation();

        $this->getJson('/api/v1/admin/inbox/conversations?filter[channel]=instagram')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.channel', 'instagram');
        expect(ConversationStatus::Open)->toBeInstanceOf(ConversationStatus::class);
    });
});
