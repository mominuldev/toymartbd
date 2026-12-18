<?php

declare(strict_types=1);

use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Actions\SendWelcome;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\ConversationStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Queries\ConversationsNeedingAttention;
use App\Domain\Inbox\Services\WelcomeSettings;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Inbox views, keyboard and "Not a customer", F5 (docs/_design/10-inbox-free-replies.md): the
 * Waiting / Unread / Mine / Open / Done tabs with their sorts and counts, the v1 aliases, Mark
 * unread, and Not a customer — out of Waiting and the nav badge, no welcome — plus the 403 role
 * matrix for the new routes (rule 21).
 */

const INBOX_VIEWS = '/api/v1/admin/inbox/conversations';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    InboxFixtures::configure();
});

function viewsStaff(): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** @return list<int> */
function viewsIds(string $view): array
{
    return array_column(test()->getJson(INBOX_VIEWS.'?filter[view]='.$view)->assertOk()->json('data'), 'id');
}

describe('role matrix', function (): void {
    it('guards Mark unread and Not a customer', function (): void {
        $c = InboxFixtures::conversation();
        $base = INBOX_VIEWS.'/'.$c->id;

        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->postJson($base.'/unread'));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson($base.'/not-customer'));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->deleteJson($base.'/not-customer'));
    });
});

describe('views', function (): void {
    beforeEach(function (): void {
        $this->me = viewsStaff();
        // Waiting: open, needs a reply. Oldest message first.
        $this->recent = InboxFixtures::conversation(['last_inbound_at' => now()->subMinutes(12), 'last_message_at' => now()->subMinutes(12)]);
        $this->oldest = InboxFixtures::conversation(['last_inbound_at' => now()->subDay(), 'last_message_at' => now()->subMinute(), 'unread_count' => 0]);
        $this->middle = InboxFixtures::conversation(['last_inbound_at' => now()->subHours(2), 'last_message_at' => now()->subHours(2), 'assigned_to' => $this->me->id]);
        // Open, answered.
        $this->answered = InboxFixtures::conversation(['needs_human' => false, 'unread_count' => 0, 'last_message_at' => now()->subMinutes(30)]);
        // Open, waiting, but not a customer.
        $this->supplier = InboxFixtures::conversation(['not_customer_at' => now(), 'last_inbound_at' => now()->subDays(3), 'last_message_at' => now()->subMinutes(5)]);
        // Done, one of them still unread.
        $this->doneOld = InboxFixtures::conversation(['status' => ConversationStatus::Resolved, 'needs_human' => false, 'unread_count' => 0, 'last_message_at' => now()->subDays(2)]);
        $this->doneNew = InboxFixtures::conversation(['status' => ConversationStatus::Resolved, 'needs_human' => false, 'unread_count' => 2, 'last_message_at' => now()->subHours(3)]);
    });

    it('lists Waiting longest wait first, without a chat that is not a customer', function (): void {
        expect(viewsIds('waiting'))->toBe([$this->oldest->id, $this->middle->id, $this->recent->id])
            // needs_human is the v1 alias of waiting.
            ->and(viewsIds('needs_human'))->toBe([$this->oldest->id, $this->middle->id, $this->recent->id]);
    });

    it('lists Unread (open or done), Mine, Open and Done newest first', function (): void {
        expect(viewsIds('unread'))->toBe([$this->supplier->id, $this->recent->id, $this->middle->id, $this->doneNew->id])
            ->and(viewsIds('mine'))->toBe([$this->middle->id])
            ->and(viewsIds('open'))->toBe([$this->oldest->id, $this->supplier->id, $this->recent->id, $this->answered->id, $this->middle->id])
            ->and(viewsIds('done'))->toBe([$this->doneNew->id, $this->doneOld->id])
            ->and(viewsIds('all'))->toHaveCount(7);
    });

    it('defaults to all, newest first', function (): void {
        expect(array_column($this->getJson(INBOX_VIEWS)->assertOk()->json('data'), 'id'))->toHaveCount(7)
            ->and($this->getJson(INBOX_VIEWS)->json('data.0.id'))->toBe($this->oldest->id);
    });

    it('counts every view, the old keys too, under the other filters', function (): void {
        expect($this->getJson(INBOX_VIEWS.'?filter[view]=done')->assertOk()->json('meta.counts'))->toBe([
            'waiting' => 3, 'unread' => 4, 'mine' => 1, 'open' => 5, 'done' => 2, 'all' => 7, 'needs_human' => 3,
        ]);
        expect($this->getJson(INBOX_VIEWS.'?filter[channel]=messenger')->assertOk()->json('meta.counts'))->toBe([
            'waiting' => 0, 'unread' => 0, 'mine' => 0, 'open' => 0, 'done' => 0, 'all' => 0, 'needs_human' => 0,
        ]);
    });

    it('pages Waiting by its own order', function (): void {
        $first = $this->getJson(INBOX_VIEWS.'?filter[view]=waiting')->assertOk();
        expect($first->json('meta.next_cursor'))->toBeNull()
            ->and($first->json('data.0.not_customer'))->toBeFalse()
            ->and($first->json('data.0.last_inbound_at'))->toBe($this->oldest->last_inbound_at?->toIso8601String());
    });

    it('refuses an unknown view with 400', function (string $view): void {
        $this->getJson(INBOX_VIEWS.'?filter[view]='.$view)
            ->assertStatus(400)
            ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/bad-request');
    })->with(['ai', 'snoozed', 'WAITING']);
});

describe('mark unread', function (): void {
    it('makes the unread count at least 1, keeping a higher one', function (): void {
        viewsStaff();
        $read = InboxFixtures::conversation(['unread_count' => 0]);
        $three = InboxFixtures::conversation(['unread_count' => 3]);

        $this->postJson(INBOX_VIEWS.'/'.$read->id.'/unread')->assertOk()->assertJsonPath('unread_count', 1);
        $this->postJson(INBOX_VIEWS.'/'.$three->id.'/unread')->assertOk()->assertJsonPath('unread_count', 3);

        expect($read->refresh()->unread_count)->toBe(1)->and($three->refresh()->unread_count)->toBe(3);
        // Read again clears it.
        $this->postJson(INBOX_VIEWS.'/'.$read->id.'/read')->assertOk()->assertJsonPath('unread_count', 0);
    });
});

describe('not a customer', function (): void {
    it('marks and unmarks a chat with a timeline line each way, idempotently', function (): void {
        $me = viewsStaff();
        $c = InboxFixtures::conversation();

        $this->postJson(INBOX_VIEWS.'/'.$c->id.'/not-customer')->assertOk()->assertJsonPath('not_customer', true)->assertJsonPath('needs_human', true);
        $this->postJson(INBOX_VIEWS.'/'.$c->id.'/not-customer')->assertOk()->assertJsonPath('not_customer', true);
        $c->refresh();
        expect($c->isNotCustomer())->toBeTrue()->and($c->not_customer_by)->toBe($me->id);

        $this->deleteJson(INBOX_VIEWS.'/'.$c->id.'/not-customer')->assertOk()->assertJsonPath('not_customer', false);
        $this->deleteJson(INBOX_VIEWS.'/'.$c->id.'/not-customer')->assertOk()->assertJsonPath('not_customer', false);
        $c->refresh();
        expect($c->isNotCustomer())->toBeFalse()->and($c->not_customer_by)->toBeNull();

        $lines = ConversationMessage::query()->where('conversation_id', $c->id)->where('kind', 'system')->orderBy('id')->get();
        expect($lines->map(fn (ConversationMessage $m) => $m->system_event)->all())->toBe([SystemEvent::NotCustomer, SystemEvent::CustomerAgain])
            ->and($lines->first()?->meta)->toBe(['by' => $me->name]);

        $messages = $this->getJson(INBOX_VIEWS.'/'.$c->id.'/messages')->assertOk()->json('data');
        expect(array_column($messages, 'system_event'))->toContain('not_customer', 'customer_again');
    });

    it('leaves the chat out of Waiting and the nav badge, but in Open and Unread', function (): void {
        viewsStaff();
        $c = InboxFixtures::conversation();
        $badge = app(ConversationsNeedingAttention::class);
        expect($badge->count())->toBe(1)->and(viewsIds('waiting'))->toBe([$c->id]);

        $this->postJson(INBOX_VIEWS.'/'.$c->id.'/not-customer')->assertOk();

        expect($badge->count())->toBe(0)
            ->and(viewsIds('waiting'))->toBe([])
            ->and(viewsIds('open'))->toBe([$c->id])
            ->and(viewsIds('unread'))->toBe([$c->id])
            ->and($this->getJson('/api/v1/admin/inbox/unread-count')->assertOk()->json('count'))->toBe(0);

        $this->deleteJson(INBOX_VIEWS.'/'.$c->id.'/not-customer')->assertOk();
        expect($badge->count())->toBe(1)->and(viewsIds('waiting'))->toBe([$c->id]);
    });

    it('gets no welcome message', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        $hello = SavedReply::query()->create(['name' => 'Hello', 'shortcut' => 'hello']);
        $hello->messages()->create(['position' => 0, 'kind' => 'text', 'body' => 'আসসালামু আলাইকুম! Smart Junior-এ স্বাগতম।']);
        app(WelcomeSettings::class)->save(array_replace_recursive(WelcomeSettings::DEFAULTS, ['enabled' => true, 'new_reply_id' => $hello->id]), null);

        $write = function (): ConversationMessage {
            $message = app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(
                threadId: '8801'.random_int(100_000_000, 999_999_999),
                providerMessageId: 'wamid.'.bin2hex(random_bytes(6)),
                body: 'hi',
                sentAt: now(),
                contactName: 'Rahim Supplier',
            ));
            assert($message instanceof ConversationMessage);

            return $message;
        };
        $welcome = fn (ConversationMessage $m): bool => app(SendWelcome::class)->handle(Conversation::query()->findOrFail($m->conversation_id), $m);
        $welcomed = fn (ConversationMessage $m): int => ConversationMessage::query()->where('conversation_id', $m->conversation_id)->where('meta->author', 'welcome')->count();

        $supplier = $write();
        Conversation::query()->whereKey($supplier->conversation_id)->update(['not_customer_at' => now()]);
        expect($welcome($supplier))->toBeFalse()->and($welcomed($supplier))->toBe(0);

        // A customer's first message still gets one.
        $customer = $write();
        expect($welcome($customer))->toBeTrue()->and($welcomed($customer))->toBe(1);
    });
});
