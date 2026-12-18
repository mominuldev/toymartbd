<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Contracts\CommentsDriver;
use App\Domain\Inbox\DTOs\CommentPostData;
use App\Domain\Inbox\DTOs\CommentSendResult;
use App\Domain\Inbox\Enums\CommentOperation;
use App\Domain\Inbox\Jobs\RunCommentOperation;
use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Models\InboxPost;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Services\CommentRulesSettings;
use App\Domain\Inbox\Support\CommentLexicon;
use App\Domain\Inbox\Support\FeedCommentParser;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * Facebook Page comments, F6 (docs/_design/10-inbox-free-replies.md §13): the Page `feed` webhook (signature
 * first, rule 19), the free rules (saved reply public + private, thank-you, phone, blocked words, complaints,
 * like) and the Comments screen. Hand-authored fixtures only — no Facebook Page exists. Never any AI.
 */

const COMMENTS = '/api/v1/admin/inbox/comments';
const PAGE_ID = '104729358812001';

/** A recording CommentsDriver: what the Graph calls would have been. */
final class FakeCommentsDriver implements CommentsDriver
{
    /** @var list<array{0: string, 1: string, 2?: string|bool}> */
    public array $calls = [];

    public function __construct(public ?string $caption = null, public bool $connected = true, public bool $refuse = false) {}

    public function name(): string
    {
        return 'fake';
    }

    public function isVerified(): bool
    {
        return false;
    }

    public function post(string $postId): ?CommentPostData
    {
        $this->calls[] = ['post', $postId];

        return $this->connected ? new CommentPostData($this->caption, 'https://www.facebook.com/smartjuniorbd/posts/1') : null;
    }

    public function replyPublic(string $commentId, string $text): CommentSendResult
    {
        return $this->record(['reply_public', $commentId, $text], 'c_'.count($this->calls));
    }

    public function replyPrivate(string $commentId, string $text): CommentSendResult
    {
        return $this->record(['reply_private', $commentId, $text], 'm_'.count($this->calls));
    }

    public function setHidden(string $commentId, bool $hidden): CommentSendResult
    {
        return $this->record([$hidden ? 'hide' : 'unhide', $commentId]);
    }

    public function delete(string $commentId): CommentSendResult
    {
        return $this->record(['delete', $commentId]);
    }

    public function like(string $commentId): CommentSendResult
    {
        return $this->record(['like', $commentId]);
    }

    /** @return list<string> */
    public function ops(): array
    {
        return array_values(array_filter(array_map(static fn (array $c): string => $c[0], $this->calls), static fn (string $o): bool => $o !== 'post'));
    }

    /** @param  array{0: string, 1: string, 2?: string}  $call */
    private function record(array $call, ?string $id = null): CommentSendResult
    {
        if (! $this->connected) {
            return CommentSendResult::notConnected();
        }
        $this->calls[] = $call;

        return $this->refuse ? CommentSendResult::rejected('provider_error:10') : CommentSendResult::ok($id);
    }
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    InboxFixtures::configure();
    Carbon::setTestNow('2026-11-29 10:00:00');
    $this->driver = new FakeCommentsDriver;
    app()->instance(CommentsDriver::class, $this->driver);
});

function cmStaff(): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** Posts one hand-authored feed fixture, signed, and returns the response. */
function cmWebhook(string $message, string $comment = '9001', string $fixture = 'facebook-comment-add', string $from = '7712000001', ?string $signature = 'valid', ?Carbon $at = null): Illuminate\Testing\TestResponse
{
    $body = InboxFixtures::body($fixture, [
        '__MESSAGE__' => substr((string) json_encode($message, JSON_UNESCAPED_UNICODE), 1, -1),
        '__COMMENT__' => $comment,
        '__FROM_ID__' => $from,
        '__TIME__' => (string) ($at ?? now())->getTimestamp(),
    ]);

    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    if ($signature === 'valid') {
        $headers['HTTP_X_HUB_SIGNATURE_256'] = App\Domain\Inbox\Support\MetaSignature::sign($body, InboxFixtures::FB_SECRET);
    } elseif ($signature !== null) {
        $headers['HTTP_X_HUB_SIGNATURE_256'] = $signature;
    }

    return test()->call('POST', '/api/v1/webhooks/inbox/messenger', [], [], [], $headers, $body);
}

function cmComment(string $comment = '9001'): InboxComment
{
    return InboxComment::query()->where('external_id', '771203394556_'.$comment)->firstOrFail();
}

/** A shared saved reply that answers comments. */
function cmReply(string $shortcut, string $body, array $exact, ?string $public, array $variants = [], array $words = [], array $attributes = []): SavedReply
{
    $reply = SavedReply::query()->create(['name' => ucfirst($shortcut), 'shortcut' => $shortcut, 'comment_enabled' => true, 'comment_public_text' => $public, 'comment_variants' => $variants, ...$attributes]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $body]);
    foreach ($exact as $line) {
        SavedReplyTrigger::query()->create(['saved_reply_id' => $reply->id, 'kind' => 'exact', 'raw' => $line, 'normalized' => App\Domain\Inbox\Support\ReplyText::key($line)]);
    }
    foreach ($words as $rule) {
        SavedReplyTrigger::query()->create(['saved_reply_id' => $reply->id, 'kind' => 'words', 'raw' => $rule, 'normalized' => implode('+', App\Domain\Inbox\Support\ReplyText::ruleWords($rule) ?? [])]);
    }

    return $reply->refresh();
}

function cmRules(array $overrides = []): void
{
    app(CommentRulesSettings::class)->save([
        'thank_praise' => true, 'hide_phone' => true, 'blocked_words' => [], 'blocked_action' => 'hide', 'complaints' => 'hide', 'like_comments' => false,
        ...$overrides,
    ], null);
}

function cmLegoProduct(): Product
{
    $product = Product::factory()->create(['name' => 'LEGO Classic 11005', 'name_bn' => 'লেগো ক্লাসিক 11005', 'slug' => 'lego-classic-11005']);
    ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'SJ-LEGO-11005']);

    return $product;
}

describe('webhook', function (): void {
    it('parses add, edited and remove changes and ignores everything else', function (): void {
        $body = InboxFixtures::body('facebook-comment-add', ['__MESSAGE__' => 'hi', '__COMMENT__' => '1', '__FROM_ID__' => '5', '__TIME__' => '1764410400']);
        $changes = FeedCommentParser::parse($body);
        expect($changes)->toHaveCount(1)
            ->and($changes[0]->verb)->toBe('add')
            ->and($changes[0]->postId)->toBe('104729358812001_771203394556')
            ->and($changes[0]->parentId)->toBeNull()
            ->and($changes[0]->fromName)->toBe('Nusrat Jahan')
            ->and($changes[0]->createdAt->toIso8601String())->toBe('2025-11-29T10:00:00+00:00')
            ->and($changes[0]->fromPage)->toBeFalse();
        expect(FeedCommentParser::parse(str_replace('"item": "comment"', '"item": "reaction"', $body)))->toBe([])
            ->and(FeedCommentParser::parse(InboxFixtures::body('messenger-text')))->toBe([]);
    });

    it('refuses a bad signature with 401 and writes nothing', function (): void {
        cmWebhook('delivery charge koto?', signature: 'sha256='.str_repeat('0', 64))->assertStatus(401);
        cmWebhook('delivery charge koto?', signature: null)->assertStatus(401);

        expect(InboxComment::query()->count())->toBe(0)->and(InboxPost::query()->count())->toBe(0)->and($this->driver->calls)->toBe([]);
    });

    it('ignores a comment written by the Page itself', function (): void {
        cmWebhook('ধন্যবাদ ❤️', from: PAGE_ID)->assertOk();

        expect(InboxComment::query()->count())->toBe(0)->and($this->driver->ops())->toBe([]);
    });

    it('is idempotent per comment id, keeps an edit and marks a removal', function (): void {
        cmRules();
        cmWebhook('Kemon dam?')->assertOk();
        cmWebhook('Kemon dam? ')->assertOk(); // different bytes, same comment
        expect(InboxComment::query()->count())->toBe(1)->and(InboxPost::query()->count())->toBe(1)
            ->and(cmComment()->status->value)->toBe('needs_you');

        // An edit that adds a phone number is still caught: nothing was done with the comment yet.
        cmWebhook('Kemon dam? 01712-345678', fixture: 'facebook-comment-edited')->assertOk();
        $c = cmComment();
        expect($c->message)->toBe('Kemon dam? 01712-345678')->and($c->phone)->toBe('+8801712345678')->and($c->status->value)->toBe('hidden');

        cmWebhook('', fixture: 'facebook-comment-remove')->assertOk();
        expect(cmComment()->status->value)->toBe('deleted')->and(cmComment()->removed_at)->not->toBeNull();
    });
});

describe('free rules', function (): void {
    it('answers a matching comment in public and privately, with the post’s product', function (): void {
        cmRules();
        $product = cmLegoProduct();
        $this->driver->caption = 'নতুন এসেছে! LEGO Classic — কোড SJ-LEGO-11005 🧱';
        $reply = cmReply('delivery', 'আসসালামু আলাইকুম {customer_name}, ঢাকার ভেতরে ডেলিভারি 1-2 দিন।', ['delivery charge koto'], '{customer_name}, ইনবক্সে বিস্তারিত পাঠিয়েছি — {post_product}: {post_link}');

        cmWebhook('Delivery charge koto?')->assertOk();

        $c = cmComment();
        expect($c->post->product_id)->toBe($product->id)->and($c->post->product_source)->toBe('caption')
            ->and($c->kind->value)->toBe('question')->and($c->action->value)->toBe('answer')
            ->and($c->status->value)->toBe('answered')->and($c->saved_reply_id)->toBe($reply->id)
            ->and($c->private_replied_at)->not->toBeNull();
        [$public, $private] = array_values(array_filter($this->driver->calls, static fn (array $x): bool => str_starts_with($x[0], 'reply')));
        expect($public[0])->toBe('reply_public')->and($public[1])->toBe('771203394556_9001')
            ->and($public[2])->toBe('Nusrat, ইনবক্সে বিস্তারিত পাঠিয়েছি — লেগো ক্লাসিক 11005: '.rtrim((string) config('inbox.storefront_url'), '/').'/products/lego-classic-11005')
            ->and($private[0])->toBe('reply_private')
            ->and($private[2])->toStartWith('আসসালামু আলাইকুম Nusrat, ঢাকার ভেতরে ডেলিভারি 1-2 দিন।')
            ->and($private[2])->toContain('/products/lego-classic-11005')->not->toContain('৳');
        expect($reply->refresh()->comment_use_count)->toBe(1);
    });

    it('rotates the public wordings so Facebook does not see one sentence again and again', function (): void {
        cmRules();
        cmReply('dam', 'Inbox e janiyechi.', ['dam koto'], 'ইনবক্স চেক করুন 🙏', ['মেসেজ পাঠিয়েছি, দেখে নিন', 'ইনবক্সে উত্তর দিয়েছি']);

        foreach (['1', '2', '3', '4'] as $id) {
            cmWebhook('Dam koto?', comment: $id, from: '77'.$id);
        }

        $publics = array_values(array_map(static fn (array $x): string => $x[2], array_filter($this->driver->calls, static fn (array $x): bool => $x[0] === 'reply_public')));
        expect($publics)->toBe(['ইনবক্স চেক করুন 🙏', 'মেসেজ পাঠিয়েছি, দেখে নিন', 'ইনবক্সে উত্তর দিয়েছি', 'ইনবক্স চেক করুন 🙏']);
    });

    it('sends nothing when a blank cannot be filled — Needs you', function (): void {
        cmRules();
        cmReply('price', 'Inbox e janiyechi.', ['eta koto'], '{post_product} এর দাম ইনবক্সে দিয়েছি'); // no product on the post

        cmWebhook('Eta koto?');

        expect(cmComment()->status->value)->toBe('needs_you')->and($this->driver->ops())->toBe([]);
    });

    it('thanks a blessing or praise in public only, rotating, and can be switched off', function (): void {
        cmRules();
        cmWebhook('Mashallah ❤️', comment: '1', from: '1');
        cmWebhook('খুব সুন্দর', comment: '2', from: '2');
        cmWebhook('😍😍', comment: '3', from: '3');

        expect(cmComment('1')->action->value)->toBe('thanks')->and(cmComment('1')->kind->value)->toBe('praise')->and(cmComment('1')->status->value)->toBe('answered');
        $publics = array_values(array_map(static fn (array $x): string => $x[2], array_filter($this->driver->calls, static fn (array $x): bool => $x[0] === 'reply_public')));
        expect($publics[0])->toBeIn(CommentLexicon::BLESSING_THANKS)->and($publics[1])->toBeIn(CommentLexicon::THANKS)->and($publics[1])->not->toBe($publics[2])
            ->and($this->driver->ops())->not->toContain('reply_private');

        cmRules(['thank_praise' => false]);
        cmWebhook('Wow nice', comment: '4', from: '4');
        expect(cmComment('4')->status->value)->toBe('needs_you')->and(count($this->driver->ops()))->toBe(3);
    });

    it('hides a phone number, keeps it masked, links a customer and still answers privately', function (): void {
        cmRules();
        $customer = Customer::factory()->create(['phone' => '+8801812345678']);
        cmReply('order', 'Dhonnobad {customer_name}! Amra call korbo.', ['order korbo'], 'ইনবক্সে দেখুন', [], ['order + korbo']);

        cmWebhook('order korbo ০১৮১২-৩৪৫৬৭৮');

        $c = cmComment();
        expect($c->phone)->toBe('+8801812345678')->and($c->phone_hidden)->toBeTrue()->and($c->customer_id)->toBe($customer->id)
            ->and($c->action->value)->toBe('hide_phone')->and($c->status->value)->toBe('hidden')->and($c->is_hidden)->toBeTrue()
            ->and($this->driver->ops())->toBe(['reply_private', 'hide']);

        cmStaff();
        $row = $this->getJson(COMMENTS.'?filter[tab]=removed')->assertOk()->json('data.0');
        expect($row['phone_masked'])->toBe('018****5678')->and($row['outcome'])->toBe('hidden_phone')
            ->and(json_encode($row))->not->toContain('01812345678')->not->toContain('8801812345678');
    });

    it('does not treat an invalid prefix (011) as a phone number', function (): void {
        cmRules();
        cmWebhook('amar number 01112345678');
        expect(cmComment()->phone)->toBeNull()->and(cmComment()->status->value)->toBe('needs_you');
    });

    it('hides or deletes a blocked word, case-insensitively', function (): void {
        cmRules(['blocked_words' => ['Spam Link', 'জুয়া']]);
        cmWebhook('Visit my SPAM LINK now', comment: '1', from: '1');
        expect(cmComment('1')->action->value)->toBe('hide_blocked')->and(cmComment('1')->status->value)->toBe('hidden');

        cmRules(['blocked_words' => ['জুয়া'], 'blocked_action' => 'delete']);
        cmWebhook('অনলাইন জুয়া খেলুন', comment: '2', from: '2');
        expect(cmComment('2')->action->value)->toBe('delete_blocked')->and(cmComment('2')->status->value)->toBe('deleted')
            ->and($this->driver->ops())->toBe(['hide', 'delete']);
    });

    it('hides a complaint for the team and never answers it, or flags it', function (): void {
        cmRules(['like_comments' => true]);
        cmReply('delivery', 'Delivery 1-2 din.', ['delivery charge koto'], 'ইনবক্সে দেখুন');
        cmWebhook('Fake page, batpar', comment: '1', from: '1');
        expect(cmComment('1')->kind->value)->toBe('complaint')->and(cmComment('1')->action->value)->toBe('hide_complaint')
            ->and(cmComment('1')->status->value)->toBe('hidden')->and($this->driver->ops())->toBe(['hide']);

        cmRules(['complaints' => 'flag']);
        cmWebhook('প্রোডাক্ট ভাঙা এসেছে, ফালতু', comment: '2', from: '2');
        expect(cmComment('2')->status->value)->toBe('needs_you')->and(cmComment('2')->is_hidden)->toBeFalse()->and($this->driver->ops())->toBe(['hide']);
    });

    it('likes every normal comment when switched on, and leaves the rest to Needs you', function (): void {
        cmRules(['like_comments' => true]);
        cmWebhook('Eta ki 3 bochorer baccha khelte parbe?');

        expect(cmComment()->kind->value)->toBe('question')->and(cmComment()->status->value)->toBe('needs_you')
            ->and(cmComment()->liked_at)->not->toBeNull()->and($this->driver->ops())->toBe(['like']);
    });

    it('sends nothing and keeps “to check” when the Page is not connected', function (): void {
        cmRules();
        $this->driver->connected = false;
        cmReply('delivery', 'Delivery 1-2 din.', ['delivery charge koto'], 'ইনবক্সে দেখুন');

        cmWebhook('Delivery charge koto?');

        $c = cmComment();
        expect($c->status->value)->toBe('to_check')->and($c->action->value)->toBe('answer')->and($c->public_reply_id)->toBeNull()->and($this->driver->ops())->toBe([]);
    });

    it('moves a refused call to Needs you, and never repeats a confirmed one', function (): void {
        cmRules();
        $this->driver->refuse = true;
        cmWebhook('Mashallah');
        expect(cmComment()->status->value)->toBe('needs_you')->and(cmComment()->last_error)->toBe('provider_error:10');

        $this->driver->refuse = false;
        cmWebhook('Masha Allah', comment: '2', from: '2');
        $count = count($this->driver->ops());
        (new RunCommentOperation(cmComment('2')->id, CommentOperation::ReplyPublic))->handle(app(App\Domain\Inbox\Services\CommentsDrivers::class));
        expect(count($this->driver->ops()))->toBe($count);
    });

    it('keeps Meta’s private-reply limits: 7 days, one per person', function (): void {
        cmRules();
        cmReply('delivery', 'Delivery 1-2 din.', ['delivery charge koto'], 'ইনবক্সে দেখুন');

        cmWebhook('Delivery charge koto?', comment: '1', from: '1', at: now()->subDays(8));
        expect($this->driver->ops())->toBe(['reply_public'])->and(cmComment('1')->last_error)->toBe('private_reply_window');

        cmWebhook('Delivery charge koto?', comment: '2', from: '2');
        cmWebhook('delivery charge koto', comment: '3', from: '2');
        expect(array_count_values($this->driver->ops())['reply_private'])->toBe(1)->and(cmComment('3')->last_error)->toBe('private_reply_person');
    });

    it('never calls an AI', function (): void {
        cmRules();
        cmWebhook('কি অবস্থা?');
        expect(App\Domain\Ai\Models\AiRequest::query()->count())->toBe(0);
    })->skip(! class_exists(App\Domain\Ai\Models\AiRequest::class), 'no ai_requests model');
});

describe('Comments screen', function (): void {
    it('lists tabs with counts and acts on a comment', function (): void {
        cmRules();
        cmWebhook('Kemon dam?', comment: '1', from: '1');
        cmWebhook('Fake', comment: '2', from: '2');
        cmWebhook('Nice ❤️', comment: '3', from: '3');
        $user = cmStaff();

        $res = $this->getJson(COMMENTS)->assertOk();
        expect($res->json('meta.counts'))->toBe(['to_check' => 3, 'needs_you' => 1, 'complaints' => 1, 'removed' => 1, 'all' => 3])
            ->and(collect($res->json('data'))->pluck('outcome')->all())->toBe(['thanked', 'hidden_complaint', 'needs_you']);

        $id = cmComment('1')->id;
        $this->postJson(COMMENTS."/{$id}/reply", ['text' => 'Inbox e janiyechi 🙏'])->assertOk()->assertJsonPath('outcome', 'answered_by_staff')->assertJsonPath('public_reply.by', $user->name);
        expect(end($this->driver->calls))->toBe(['reply_public', '771203394556_1', 'Inbox e janiyechi 🙏']);

        $this->postJson(COMMENTS."/{$id}/hide")->assertOk()->assertJsonPath('status', 'hidden');
        $this->postJson(COMMENTS."/{$id}/unhide")->assertOk()->assertJsonPath('status', 'answered');
        $this->postJson(COMMENTS.'/'.cmComment('3')->id.'/done')->assertOk()->assertJsonPath('status', 'done');
        $this->deleteJson(COMMENTS."/{$id}")->assertOk()->assertJsonPath('status', 'deleted');
        $this->postJson(COMMENTS."/{$id}/reply", ['text' => 'again'])->assertUnprocessable();

        expect($this->getJson(COMMENTS)->json('meta.counts.to_check'))->toBe(1);
        $this->getJson(COMMENTS.'?filter[tab]=nope')->assertStatus(400);
        $this->getJson(COMMENTS.'?filter[status]=x')->assertStatus(400);
        $this->getJson(COMMENTS.'?sort=id')->assertStatus(400);
    });

    it('fixes a post’s product, which then wins over the caption', function (): void {
        cmRules();
        cmWebhook('Kemon dam?');
        cmStaff();
        $product = cmLegoProduct();
        $post = cmComment()->post;

        $this->putJson("/api/v1/admin/inbox/comment-posts/{$post->id}/product", ['product_id' => $product->id])->assertOk()
            ->assertJsonPath('product.id', $product->id)->assertJsonPath('product_source', 'staff');
        $this->putJson("/api/v1/admin/inbox/comment-posts/{$post->id}/product", ['product_id' => 999999])->assertUnprocessable();
    });

    it('validates and saves the comment rules', function (): void {
        cmStaff();
        $this->getJson(COMMENTS.'/settings')->assertOk()->assertJsonPath('thank_praise', true)->assertJsonPath('complaints', 'hide')->assertJsonPath('can_update', true);

        $payload = ['thank_praise' => false, 'hide_phone' => true, 'blocked_words' => [' Spam ', 'spam', '', 'জুয়া'], 'blocked_action' => 'delete', 'complaints' => 'flag', 'like_comments' => true];
        $this->putJson(COMMENTS.'/settings', $payload)->assertOk()->assertJsonPath('blocked_words', ['Spam', 'জুয়া'])->assertJsonPath('blocked_action', 'delete');

        $this->putJson(COMMENTS.'/settings', [...$payload, 'blocked_words' => array_fill(0, 51, 'x')])->assertUnprocessable()->assertJsonPath('errors.0.field', 'blocked_words');
        $this->putJson(COMMENTS.'/settings', [...$payload, 'blocked_words' => [str_repeat('x', 41)]])->assertUnprocessable();
        $this->putJson(COMMENTS.'/settings', [...$payload, 'complaints' => 'answer'])->assertUnprocessable();
    });

    it('saves a saved reply’s comment answer, shared only, with only the three blanks', function (): void {
        cmStaff();
        $base = ['name' => 'Delivery', 'shortcut' => 'delivery', 'folder' => null, 'shared' => true, 'messages' => [['kind' => 'text', 'body' => 'Delivery 1-2 din.']], 'triggers' => ['exact' => ['delivery charge koto'], 'words' => []]];

        $this->postJson('/api/v1/admin/inbox/saved-replies', [...$base, 'comment_enabled' => true, 'comment_public_text' => '{post_product} এর দাম {price}'])
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'comment_public_text');
        $this->postJson('/api/v1/admin/inbox/saved-replies', [...$base, 'comment_enabled' => true, 'comment_public_text' => ''])->assertUnprocessable();
        $this->postJson('/api/v1/admin/inbox/saved-replies', [...$base, 'shared' => false, 'comment_enabled' => true, 'comment_public_text' => 'ok'])->assertUnprocessable();

        $res = $this->postJson('/api/v1/admin/inbox/saved-replies', [...$base, 'comment_enabled' => true, 'comment_public_text' => '{customer_name}, ইনবক্স দেখুন', 'comment_variants' => ['মেসেজ দিয়েছি', '', 'মেসেজ দিয়েছি']])
            ->assertCreated()->assertJsonPath('comment_enabled', true)->assertJsonPath('comment_variants', ['মেসেজ দিয়েছি']);
        $id = $res->json('id');

        // A save without the comment fields keeps them.
        $this->putJson("/api/v1/admin/inbox/saved-replies/{$id}", $base)->assertOk()->assertJsonPath('comment_enabled', true)->assertJsonPath('comment_public_text', '{customer_name}, ইনবক্স দেখুন');
    });

    it('guards every endpoint by role', function (): void {
        cmRules();
        cmWebhook('Kemon dam?');
        $id = cmComment()->id;
        $post = cmComment()->post_id;
        $rules = ['thank_praise' => true, 'hide_phone' => true, 'blocked_words' => [], 'blocked_action' => 'hide', 'complaints' => 'hide', 'like_comments' => false];

        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(COMMENTS));
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->getJson(COMMENTS.'/settings'));
        RoleMatrix::assert($this, Permission::InboxManageSavedReplies, fn () => $this->putJson(COMMENTS.'/settings', $rules));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson(COMMENTS."/{$id}/done"));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson(COMMENTS."/{$id}/reply", ['text' => 'ok']));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson(COMMENTS."/{$id}/hide"));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->postJson(COMMENTS."/{$id}/unhide"));
        RoleMatrix::assert($this, Permission::InboxReply, fn () => $this->putJson("/api/v1/admin/inbox/comment-posts/{$post}/product", ['product_id' => null]));
        $n = 100;
        RoleMatrix::assert($this, Permission::InboxReply, function () use (&$n) {
            $n++;
            cmWebhook('Kemon dam?', comment: (string) $n, from: (string) $n);

            return $this->deleteJson(COMMENTS.'/'.cmComment((string) $n)->id);
        });
    });
});
