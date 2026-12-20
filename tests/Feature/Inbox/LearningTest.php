<?php

declare(strict_types=1);

use App\Domain\Ai\Services\AiDrivers;
use App\Domain\Inbox\Actions\AnswerWithSavedReply;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Actions\RecordUnansweredQuestions;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\UnansweredQuestion;
use App\Domain\Inbox\Support\ReplyText;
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
 * The free learning loop, F4 (docs/_design/10-inbox-free-replies.md §10; Figma B · 48 / B · 49):
 * the questions no saved reply answered for free, taught to a reply in one click; the composer's
 * suggested replies by word overlap and its "answer this by itself next time?" banner. No AI.
 */

const LEARN = '/api/v1/admin/inbox/unanswered-questions';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    InboxFixtures::configure();
    $this->ai = AiDrivers::fake();
});

function learnStaff(Role $role = Role::SuperAdmin): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole($role)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** A saved reply (shared unless an owner is given) with exact lines. */
function learnReply(string $shortcut, string $body, array $exact = [], array $attributes = []): SavedReply
{
    $reply = SavedReply::query()->create(['name' => ucfirst($shortcut), 'shortcut' => $shortcut, ...$attributes]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $body]);
    foreach ($exact as $line) {
        $reply->triggers()->create(['kind' => SavedReplyTriggerKind::Exact, 'raw' => $line, 'normalized' => ReplyText::key($line)]);
    }

    return $reply->refresh();
}

/** @return array{0: Conversation, 1: ConversationMessage} */
function learnWrites(array $texts, ?string $thread = null, InboxChannel $channel = InboxChannel::WhatsApp): array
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

function learnAnswer(Conversation $c, ConversationMessage $m): bool
{
    return app(AnswerWithSavedReply::class)->handle($c->refresh(), $m);
}

function learnQuestion(string $text, int $count = 1, array $attributes = []): UnansweredQuestion
{
    return UnansweredQuestion::query()->create([
        'normalized' => ReplyText::key($text), 'sample' => $text, 'count' => $count,
        'first_seen_at' => now()->subDays(2), 'last_seen_at' => now()->subHour(), ...$attributes,
    ]);
}

/** Our reply in the thread (a staff message), so the next customer messages start a new burst. */
function learnWeReply(Conversation $c, string $body = 'Ji, bolun.'): void
{
    ConversationMessage::query()->create(['conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => MessageDirection::Out, 'kind' => 'text', 'body' => $body, 'delivery_status' => 'sent']);
}

describe('recording questions nobody answered', function (): void {
    beforeEach(function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    });

    it('records an unmatched burst, ignoring filler and long messages, and counts each message once', function (): void {
        learnReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', ['delivery charge koto'], ['auto_send' => true]);
        [$c, $m] = learnWrites(['Assalamualaikum', 'Lego classic ache?', 'ami gotokal ekta order korechilam kintu ekhono pai nai ar delivery man phone o dhorche na keno']);

        expect(learnAnswer($c, $m))->toBeFalse();
        learnAnswer($c, $m); // a retried job does not count it twice

        $rows = UnansweredQuestion::query()->get();
        expect($rows)->toHaveCount(1)
            ->and($rows[0]->normalized)->toBe(ReplyText::key('lego classic ache'))
            ->and($rows[0]->sample)->toBe('Lego classic ache?')
            ->and($rows[0]->count)->toBe(1)
            ->and($rows[0]->last_conversation_id)->toBe($c->id)
            ->and($this->ai->sent)->toBe([]);
    });

    it('records the question of a half-matched burst, Bangla included, and counts again on a new ask', function (): void {
        learnReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', ['delivery charge koto'], ['auto_send' => true]);
        [$c, $m] = learnWrites(['delivery charge koto?', 'রিমোট কন্ট্রোল গাড়ি আছে?']);
        learnAnswer($c, $m);

        // The customer adds a line to the same burst: the earlier message is not counted again.
        [, $m2] = learnWrites(['রিমোট কন্ট্রোল গাড়ি আছে??'], $c->external_thread_id);
        learnAnswer($c, $m2);

        $row = UnansweredQuestion::query()->sole();
        expect($row->count)->toBe(2)
            ->and($row->sample)->toBe('রিমোট কন্ট্রোল গাড়ি আছে??')
            ->and(UnansweredQuestion::query()->where('normalized', ReplyText::key('delivery charge koto'))->exists())->toBeFalse();
    });

    it('records nothing when the burst was answered or skipped for the gate, the window or an attachment', function (): void {
        learnReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', ['delivery charge koto'], ['auto_send' => true]);
        [$c, $m] = learnWrites(['delivery charge koto']);
        expect(learnAnswer($c, $m))->toBeTrue();

        foreach ([['ai_mode' => AiMode::Off], ['ai_handed_over_at' => now()], ['ai_paused_until' => now()->addHours(3)], ['last_inbound_at' => now()->subDays(2)]] as $attributes) {
            [$c, $m] = learnWrites(['lego ache?']);
            $c->forceFill($attributes)->save();
            expect(learnAnswer($c, $m))->toBeFalse();
        }

        [$c, $m] = learnWrites(['lego ache?']);
        $m->forceFill(['body' => null])->save(); // a photo: no text
        learnAnswer($c, $m);

        expect(UnansweredQuestion::query()->count())->toBe(0);
    });

    it('never throws into the answer path', function (): void {
        [$c] = learnWrites(['lego ache?']);
        Illuminate\Support\Facades\Schema::drop('inbox_unanswered_questions');

        app(RecordUnansweredQuestions::class)->handle($c, [999 => 'lego ache?']);

        expect(true)->toBeTrue();
    });

    it('brings a dismissed question back after three more asks', function (): void {
        [$c] = learnWrites(['hi']);
        $record = app(RecordUnansweredQuestions::class);
        $q = learnQuestion('lego ache', 5, ['dismissed_at' => now(), 'count_at_dismiss' => 5, 'last_message_id' => null]);

        // Real inbound messages: last_message_id references inbox_messages.
        $asked = static fn (string $body): int => ConversationMessage::query()->create(['conversation_id' => $c->id, 'channel' => $c->channel, 'direction' => MessageDirection::In, 'kind' => 'text', 'body' => $body])->id;
        $record->handle($c, [$asked('lego ache?') => 'lego ache?']);
        $record->handle($c, [$asked('Lego ache') => 'Lego ache']);
        expect($q->refresh()->dismissed_at)->not->toBeNull()->and($q->count)->toBe(7);

        $record->handle($c, [$asked('LEGO ACHE???') => 'LEGO ACHE???']);
        expect($q->refresh()->dismissed_at)->toBeNull()->and($q->count)->toBe(8);
    });
});

describe('the list', function (): void {
    it('lists the most asked first, or the most recent, without dismissed, old or now-answered questions', function (): void {
        learnStaff();
        learnQuestion('lego ache', 3, ['last_seen_at' => now()->subDays(3)]);
        learnQuestion('রিমোট গাড়ি আছে', 9, ['last_seen_at' => now()->subDays(5)]);
        learnQuestion('cash on delivery hobe', 4, ['last_seen_at' => now()->subMinutes(5)]);
        learnQuestion('puzzle ache', 20, ['dismissed_at' => now(), 'count_at_dismiss' => 20]);
        learnQuestion('doll ache', 30, ['last_seen_at' => now()->subDays(31)]);
        learnQuestion('payment kivabe', 12);
        learnReply('pay', 'bKash or COD.', ['payment kivabe'], ['auto_send' => true]);

        $this->getJson(LEARN)->assertOk()
            ->assertJsonPath('data.*.text', ['রিমোট গাড়ি আছে', 'cash on delivery hobe', 'lego ache'])
            ->assertJsonPath('data.0.count', 9)
            ->assertJsonPath('meta.can_manage', true);
        $this->getJson(LEARN.'?sort=recent')->assertOk()->assertJsonPath('data.0.text', 'cash on delivery hobe');
        $this->getJson(LEARN.'?filter[search]=lego')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(LEARN.'?sort=oldest')->assertStatus(400);
        $this->getJson(LEARN.'?filter[channel]=whatsapp')->assertStatus(400);
    });

    it('dismisses a question', function (): void {
        learnStaff();
        $q = learnQuestion('lego ache', 4);

        $this->postJson(LEARN.'/'.$q->id.'/dismiss')->assertNoContent();

        expect($q->refresh()->dismissed_at)->not->toBeNull()->and($q->count_at_dismiss)->toBe(4);
        $this->getJson(LEARN)->assertJsonCount(0, 'data');
    });
});

describe('teaching a reply', function (): void {
    it('adds a question as a line of a shared reply and takes it off the list', function (): void {
        $me = learnStaff();
        $reply = learnReply('lego', 'Ji ache!', ['lego classic ache'], ['auto_send' => true]);
        $q = learnQuestion('Lego duplo ache?', 6);

        $this->postJson(LEARN.'/'.$q->id.'/add-to-reply', ['saved_reply_id' => $reply->id])->assertOk()
            ->assertJsonPath('triggers.exact', ['lego classic ache', 'Lego duplo ache?'])
            ->assertJsonPath('auto_send', true);

        expect($q->refresh()->dismissed_at)->not->toBeNull()
            ->and($reply->refresh()->updated_by)->toBe($me->id);
    });

    it('refuses a private or archived reply, a greeting-only line and a line another reply answers', function (): void {
        $me = learnStaff();
        learnReply('delivery', 'x', ['delivery charge koto']);
        $target = learnReply('lego', 'Ji ache!');
        $private = learnReply('mine', 'x', [], ['owner_user_id' => $me->id]);
        $archived = learnReply('old', 'x', [], ['archived_at' => now()]);

        $taken = learnQuestion('Delivery charge koto?');
        $this->postJson(LEARN.'/'.$taken->id.'/add-to-reply', ['saved_reply_id' => $target->id])->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'saved_reply_id')->assertJsonPath('errors.0.message', __('inbox.saved_replies.trigger_taken', ['shortcut' => '/delivery']));

        $q = learnQuestion('lego ache');
        $this->postJson(LEARN.'/'.$q->id.'/add-to-reply', ['saved_reply_id' => $private->id])->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'saved_reply_id')->assertJsonPath('errors.0.message', __('inbox_learning.not_shared'));
        $this->postJson(LEARN.'/'.$q->id.'/add-to-reply', ['saved_reply_id' => $archived->id])->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'saved_reply_id')->assertJsonPath('errors.0.message', __('inbox_learning.archived'));
        $this->postJson(LEARN.'/'.$q->id.'/add-to-reply', [])->assertStatus(422);

        $this->postJson('/api/v1/admin/inbox/saved-replies/'.$target->id.'/triggers', ['text' => 'Assalamualaikum 🙏'])->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'text')->assertJsonPath('errors.0.message', __('inbox.saved_replies.trigger_empty'));
        $this->postJson('/api/v1/admin/inbox/saved-replies/'.$target->id.'/triggers', ['text' => 'DELIVERY charge koto'])->assertStatus(422);

        expect($q->refresh()->dismissed_at)->toBeNull()->and($target->triggers()->count())->toBe(0);
    });

    it('adds one line to a shared reply from the composer, once', function (): void {
        learnStaff();
        $reply = learnReply('lego', 'Ji ache!');

        $this->postJson('/api/v1/admin/inbox/saved-replies/'.$reply->id.'/triggers', ['text' => 'লেগো আছে?'])->assertOk()
            ->assertJsonPath('triggers.exact', ['লেগো আছে?']);
        $this->postJson('/api/v1/admin/inbox/saved-replies/'.$reply->id.'/triggers', ['text' => 'লেগো আছে'])->assertOk()
            ->assertJsonPath('triggers.exact', ['লেগো আছে?']);
    });

    it('offers to teach the reply after a saved-reply send, only when the line is new', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        learnStaff();
        $reply = learnReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.', ['delivery charge koto']);
        [$c] = learnWrites(['Dhakar baire charge koto?']);

        $this->postJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/'.$reply->id.'/send', [])->assertStatus(202)
            ->assertJsonPath('meta.teach', ['saved_reply_id' => $reply->id, 'shortcut' => 'delivery', 'text' => 'Dhakar baire charge koto?', 'auto_send' => false]);

        [$c2] = learnWrites(['Delivery charge koto?']);
        $this->postJson('/api/v1/admin/inbox/conversations/'.$c2->id.'/saved-replies/'.$reply->id.'/send', [])->assertStatus(202)
            ->assertJsonPath('meta.teach', null);
    });

    it('does not offer to teach without the shared-reply right', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        $role = collect(Role::cases())->first(fn (Role $r): bool => in_array(Permission::InboxReply, $r->permissions(), true) && ! in_array(Permission::InboxManageSavedReplies, $r->permissions(), true));
        assert($role instanceof Role);
        learnStaff($role);
        $reply = learnReply('delivery', 'Inside Dhaka {delivery_inside_dhaka}.');
        [$c] = learnWrites(['Dhakar baire charge koto?']);

        $this->postJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/'.$reply->id.'/send', [])->assertStatus(202)
            ->assertJsonPath('meta.teach', null);
    });
});

describe('composer suggestions', function (): void {
    beforeEach(function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    });

    it('ranks replies by the words they share with the latest burst, Bangla suffixes included', function (): void {
        $me = learnStaff();
        $delivery = learnReply('delivery', 'ঢাকার ভিতরে ডেলিভারি চার্জ {delivery_inside_dhaka}।', ['delivery charge koto']);
        $delivery->forceFill(['name' => 'Delivery charge'])->save();
        learnReply('payment', 'bKash or cash on delivery.');
        learnReply('lego', 'LEGO Classic is in stock.');
        learnReply('mine', 'My own: ডেলিভারি চার্জ লাগবে।', [], ['owner_user_id' => $me->id]);
        learnReply('theirs', 'ডেলিভারি চার্জ — private of someone else.', [], ['owner_user_id' => User::factory()->create()->id]);
        learnReply('gone', 'ডেলিভারি চার্জ archived.', [], ['archived_at' => now()]);

        [$c] = learnWrites(['old question about lego']);
        learnWeReply($c);
        learnWrites(['Assalamualaikum', 'ঢাকার বাইরে ডেলিভারি চার্জটা কত?'], $c->external_thread_id);

        $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-reply-suggestions')->assertOk()
            ->assertJsonPath('data.*.shortcut', ['delivery', 'mine'])
            ->assertJsonPath('data.0.text', 'ঢাকার ভিতরে ডেলিভারি চার্জ ৳70।')
            ->assertJsonPath('data.0.ready', true);
    });

    it('breaks a tie with the most used reply, offers at most three, and nothing for a burst sharing no word', function (): void {
        learnStaff();
        foreach (['a', 'b', 'c', 'd'] as $i => $s) {
            learnReply('price-'.$s, 'The price list.')->forceFill(['use_count' => $i])->save();
        }
        [$c] = learnWrites(['price list?']);

        $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-reply-suggestions')->assertOk()
            ->assertJsonPath('data.*.shortcut', ['price-d', 'price-c', 'price-b']);

        [$c2] = learnWrites(['ok 👍']);
        $this->getJson('/api/v1/admin/inbox/conversations/'.$c2->id.'/saved-reply-suggestions')->assertOk()->assertJsonCount(0, 'data');
    });
});

describe('rebuilding', function (): void {
    it('rebuilds the list from the last 30 days and keeps dismissals', function (): void {
        learnReply('delivery', 'x', ['delivery charge koto'], ['auto_send' => true]);
        [$c] = learnWrites(['lego ache?', 'Lego ache', 'delivery charge koto', 'hi', 'রিমোট গাড়ি আছে?']);
        [$old] = learnWrites(['doll ache?']);
        ConversationMessage::query()->where('conversation_id', $old->id)->update(['created_at' => now()->subDays(40)]);
        learnQuestion('রিমোট গাড়ি আছে', 50, ['dismissed_at' => now(), 'count_at_dismiss' => 50]);
        learnQuestion('stale', 9);

        $this->artisan('inbox:rebuild-unanswered')->assertSuccessful();

        $rows = UnansweredQuestion::query()->orderBy('normalized')->get()->keyBy('normalized');
        expect($rows->keys()->all())->toEqualCanonicalizing([ReplyText::key('lego ache'), ReplyText::key('রিমোট গাড়ি আছে')])
            ->and($rows[ReplyText::key('lego ache')]->count)->toBe(2)
            ->and($rows[ReplyText::key('lego ache')]->sample)->toBe('Lego ache')
            ->and($rows[ReplyText::key('lego ache')]->last_conversation_id)->toBe($c->id)
            ->and($rows[ReplyText::key('রিমোট গাড়ি আছে')]->count)->toBe(1)
            ->and($rows[ReplyText::key('রিমোট গাড়ি আছে')]->dismissed_at)->not->toBeNull()
            ->and($rows[ReplyText::key('রিমোট গাড়ি আছে')]->count_at_dismiss)->toBe(1);
    });
});

describe('role matrix', function (): void {
    it('guards every learning route', function (): void {
        $this->seed([GeographySeeder::class, DeliverySeeder::class]);
        $c = InboxFixtures::conversation();
        $reply = learnReply('lego', 'Ji ache!');
        $n = 0;

        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(LEARN));
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, function () {
            return $this->postJson(LEARN.'/'.learnQuestion('lego ache '.bin2hex(random_bytes(3)))->id.'/dismiss');
        }, 204);
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, function () use ($reply) {
            return $this->postJson(LEARN.'/'.learnQuestion('lego model '.bin2hex(random_bytes(3)))->id.'/add-to-reply', ['saved_reply_id' => $reply->id]);
        });
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, function () use ($reply, &$n) {
            return $this->postJson('/api/v1/admin/inbox/saved-replies/'.$reply->id.'/triggers', ['text' => 'lego set '.++$n.' ache']);
        });
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-reply-suggestions'));
    });
});
