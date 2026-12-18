<?php

declare(strict_types=1);

use App\Domain\Inbox\Drivers\InstagramCommentsDriver;
use App\Domain\Inbox\Enums\CommentOperation;
use App\Domain\Inbox\Enums\CommentPlatform;
use App\Domain\Inbox\Enums\CommentStatus;
use App\Domain\Inbox\Jobs\RunCommentOperation;
use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Models\InboxPost;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Services\CommentRulesSettings;
use App\Domain\Inbox\Services\CommentsDrivers;
use App\Domain\Inbox\Support\InstagramCommentParser;
use App\Domain\Inbox\Support\MetaSignature;
use App\Domain\Inbox\Support\ReplyText;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Inbox\InboxFixtures;

/*
 * Instagram comments in the Comments inbox (owner decision 2026-12-18): the Instagram `comments` webhook
 * (signature first, rule 19), the Instagram comments driver on the Facebook Login path (Page token,
 * graph.facebook.com) and the platform filter. Hand-authored fixtures from Meta's published examples —
 * no Instagram account, Page or Meta app exists (UNVERIFIED).
 */

const IGC_COMMENTS = '/api/v1/admin/inbox/comments';
const IGC_ACCOUNT = '17841400000000001';
const IGC_PAGE = '151784545352643';
const IGC_TOKEN = 'EAAG-igc-page-token-TEST-0010-long-enough';
const IGC_GRAPH = 'https://graph.facebook.com/v27.0/';
const IGC_MEDIA = '18030000000000001';

beforeEach(function (): void {
    Http::preventStrayRequests();
    InboxFixtures::configure();
    Carbon::setTestNow('2026-12-18 10:00:00');
    config([
        'inbox.graph_base_url' => 'https://graph.facebook.com',
        'inbox.graph_version' => 'v27.0',
        'inbox.instagram.driver' => 'log',
        'inbox.instagram.account_id' => IGC_ACCOUNT,
    ]);
    $this->graph = [];
    $this->refuse = false;
    Http::fake(function (HttpRequest $request) {
        $this->graph[] = $request;
        if ($this->refuse) {
            return Http::response(['error' => ['code' => 10, 'message' => 'refused']], 400);
        }

        return match (true) {
            str_contains($request->url(), IGC_MEDIA.'?') => Http::response(['caption' => 'নতুন এসেছে! LEGO 🧱', 'permalink' => 'https://www.instagram.com/p/TEST123/', 'id' => IGC_MEDIA]),
            str_ends_with($request->url(), '/replies') => Http::response(['id' => '17900000000000099']),
            str_ends_with($request->url(), '/messages') => Http::response(['recipient_id' => '9988', 'message_id' => 'aWdfZAG1-test']),
            default => Http::response(['success' => true]),
        };
    });
});

/** The Page connected and the Instagram channel on: Instagram comments go to Graph. */
function igcConnect(): void
{
    config([
        'inbox.messenger.driver' => 'messenger',
        'inbox.messenger.page_id' => IGC_PAGE,
        'inbox.messenger.page_access_token' => IGC_TOKEN,
        'inbox.instagram.driver' => 'instagram',
    ]);
}

function igcRules(array $overrides = []): void
{
    app(CommentRulesSettings::class)->save([
        'thank_praise' => true, 'hide_phone' => true, 'blocked_words' => [], 'blocked_action' => 'hide', 'complaints' => 'hide', 'like_comments' => false,
        ...$overrides,
    ], null);
}

function igcBody(string $message, string $comment = '1', string $from = '9988776655'): string
{
    return InboxFixtures::body('instagram-comment', [
        '__MESSAGE__' => substr((string) json_encode($message, JSON_UNESCAPED_UNICODE), 1, -1),
        '__COMMENT__' => $comment,
        '__FROM_ID__' => $from,
        '__TIME__' => (string) now()->getTimestamp(),
    ]);
}

function igcWebhook(string $message, string $comment = '1', string $from = '9988776655', ?string $signature = 'valid', string $channel = 'instagram'): Illuminate\Testing\TestResponse
{
    $body = igcBody($message, $comment, $from);
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    if ($signature === 'valid') {
        $headers['HTTP_X_HUB_SIGNATURE_256'] = MetaSignature::sign($body, InboxFixtures::FB_SECRET);
    } elseif ($signature !== null) {
        $headers['HTTP_X_HUB_SIGNATURE_256'] = $signature;
    }

    return test()->call('POST', '/api/v1/webhooks/inbox/'.$channel, [], [], [], $headers, $body);
}

function igcComment(string $comment = '1'): InboxComment
{
    return InboxComment::query()->with('post')->where('external_id', '1801'.$comment)->firstOrFail();
}

function igcStaff(): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** @param  list<string>  $exact */
function igcReply(string $shortcut, string $body, array $exact, string $public): SavedReply
{
    $reply = SavedReply::query()->create(['name' => ucfirst($shortcut), 'shortcut' => $shortcut, 'comment_enabled' => true, 'comment_public_text' => $public, 'comment_variants' => []]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $body]);
    foreach ($exact as $line) {
        SavedReplyTrigger::query()->create(['saved_reply_id' => $reply->id, 'kind' => 'exact', 'raw' => $line, 'normalized' => ReplyText::key($line)]);
    }

    return $reply->refresh();
}

/** @return list<string> "METHOD path" of every Graph call but the media read. */
function igcCalls(array $graph): array
{
    return array_values(array_filter(array_map(
        static fn (HttpRequest $r): string => $r->method().' '.str_replace(IGC_GRAPH, '', explode('?', $r->url())[0]),
        $graph,
    ), static fn (string $c): bool => $c !== 'GET '.IGC_MEDIA));
}

describe('webhook', function (): void {
    it('parses Meta’s comments shape, the Instagram Login `id` form, and ignores everything else', function (): void {
        $changes = InstagramCommentParser::parse(igcBody('Dam koto?', '7', '55'), IGC_ACCOUNT);
        expect($changes)->toHaveCount(1)
            ->and($changes[0]->platform)->toBe(CommentPlatform::Instagram)
            ->and($changes[0]->verb)->toBe('add')
            ->and($changes[0]->commentId)->toBe('18017')
            ->and($changes[0]->postId)->toBe(IGC_MEDIA)
            ->and($changes[0]->parentId)->toBeNull()
            ->and($changes[0]->fromName)->toBe('nusrat.jahan')
            ->and($changes[0]->message)->toBe('Dam koto?')
            ->and($changes[0]->createdAt->toIso8601String())->toBe('2026-12-18T10:00:00+00:00')
            ->and($changes[0]->fromPage)->toBeFalse();

        $idForm = str_replace('"comment_id": "18017"', '"id": "18017", "parent_id": "18010"', igcBody('x', '7'));
        expect(InstagramCommentParser::parse($idForm)[0]->commentId)->toBe('18017')
            ->and(InstagramCommentParser::parse($idForm)[0]->parentId)->toBe('18010')
            ->and(InstagramCommentParser::parse(str_replace('"field": "comments"', '"field": "live_comments"', igcBody('x'))))->toBe([])
            ->and(InstagramCommentParser::parse(str_replace('"object": "instagram"', '"object": "page"', igcBody('x'))))->toBe([])
            ->and(InstagramCommentParser::parse(InboxFixtures::body('instagram-text')))->toBe([]);
    });

    it('stores a signed Instagram comment as an Instagram post and comment', function (): void {
        igcRules();
        igcWebhook('Eta ki 3 bochorer baccha khelte parbe?')->assertOk();

        $c = igcComment();
        expect($c->post->platform)->toBe(CommentPlatform::Instagram)
            ->and($c->post->external_id)->toBe(IGC_MEDIA)
            ->and($c->commenter_name)->toBe('nusrat.jahan')
            ->and($c->commenter_id)->toBe('9988776655')
            ->and($c->status)->toBe(CommentStatus::NeedsYou);
        // Not connected (log driver): nothing went to Graph.
        expect($this->graph)->toBe([]);
    });

    it('takes an `object: instagram` body sent to the Messenger URL as Instagram’s', function (): void {
        igcRules();
        igcWebhook('Dam koto?', channel: 'messenger')->assertOk();

        expect(igcComment()->post->platform)->toBe(CommentPlatform::Instagram);
    });

    it('refuses a bad or missing signature with 401 and writes nothing', function (): void {
        igcWebhook('Dam koto?', signature: 'sha256='.str_repeat('0', 64))->assertStatus(401);
        igcWebhook('Dam koto?', signature: null)->assertStatus(401);

        expect(InboxComment::query()->count())->toBe(0)->and(InboxPost::query()->count())->toBe(0);
    });

    it('ignores the account’s own comment', function (): void {
        igcWebhook('ধন্যবাদ ❤️', from: IGC_ACCOUNT)->assertOk();

        expect(InboxComment::query()->count())->toBe(0)->and(InboxPost::query()->count())->toBe(0);
    });

    it('is idempotent on a re-delivered comment', function (): void {
        igcRules();
        igcWebhook('Dam koto?')->assertOk();
        igcWebhook('Dam koto?')->assertOk();   // byte-identical
        igcWebhook('Dam koto? ')->assertOk();  // different bytes, same comment id

        expect(InboxComment::query()->count())->toBe(1)->and(InboxPost::query()->count())->toBe(1);
    });
});

describe('driver', function (): void {
    it('answers in public and privately, hides and deletes through the documented Graph calls', function (): void {
        igcConnect();
        igcRules();
        igcReply('delivery', 'Dhakar bhetore delivery 1-2 din.', ['delivery charge koto'], 'ইনবক্সে বিস্তারিত পাঠিয়েছি');
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged): void {
            $logged[] = $e->message.' '.json_encode($e->context);
        });

        igcWebhook('Delivery charge koto?')->assertOk();

        $c = igcComment();
        expect($c->post->permalink)->toBe('https://www.instagram.com/p/TEST123/')
            ->and($c->post->fetched_at)->not->toBeNull()
            ->and($c->status)->toBe(CommentStatus::Answered)
            ->and($c->public_reply_id)->toBe('17900000000000099')
            ->and($c->private_reply_id)->toBe('aWdfZAG1-test');
        expect(igcCalls($this->graph))->toBe(['POST 18011/replies', 'POST '.IGC_ACCOUNT.'/messages']);
        expect($this->graph[0]->url())->toBe(IGC_GRAPH.IGC_MEDIA.'?fields=caption%2Cpermalink')
            ->and($this->graph[1]['message'])->toBe('ইনবক্সে বিস্তারিত পাঠিয়েছি')
            ->and($this->graph[2]['recipient'])->toBe(['comment_id' => '18011']);
        expect($this->graph[2]['message']['text'])->toStartWith('Dhakar bhetore delivery 1-2 din.');
        foreach ($this->graph as $request) {
            expect($request->header('Authorization'))->toBe(['Bearer '.IGC_TOKEN])
                ->and($request->url())->not->toContain(IGC_TOKEN);
        }

        igcStaff();
        $this->postJson(IGC_COMMENTS."/{$c->id}/hide")->assertOk()->assertJsonPath('status', 'hidden');
        $this->postJson(IGC_COMMENTS."/{$c->id}/unhide")->assertOk();
        $this->refuse = true;
        $this->deleteJson(IGC_COMMENTS."/{$c->id}")->assertOk();
        expect(array_slice(igcCalls($this->graph), 2))->toBe(['POST 18011', 'POST 18011', 'DELETE 18011'])
            ->and($this->graph[3]->data())->toBe(['hide' => true])
            ->and($this->graph[4]->data())->toBe(['hide' => false])
            ->and(igcComment()->last_error)->toBe('provider_error:10')
            ->and(igcComment()->removed_at)->toBeNull();

        expect(implode("\n", $logged))->toContain('inbox.comments.refused')->not->toContain(IGC_TOKEN)->not->toContain('Delivery charge');
    });

    it('never queues a like on Instagram, even with “like every comment” on', function (): void {
        igcConnect();
        igcRules(['like_comments' => true]);
        igcWebhook('Eta ki 3 bochorer baccha khelte parbe?')->assertOk();

        expect(igcComment()->liked_at)->toBeNull()->and(igcCalls($this->graph))->toBe([]);

        // A like that somehow reaches the driver sends nothing and is refused.
        (new RunCommentOperation(igcComment()->id, CommentOperation::Like))->handle(app(CommentsDrivers::class));
        expect(igcCalls($this->graph))->toBe([])->and(igcComment()->last_error)->toBe('unsupported_on_instagram');
    });

    it('uses the log driver unless the Page is connected and Instagram is on with an account id', function (): void {
        $drivers = app(CommentsDrivers::class);
        expect($drivers->for(CommentPlatform::Instagram)->name())->toBe('log');

        igcConnect();
        expect($drivers->for(CommentPlatform::Instagram))->toBeInstanceOf(InstagramCommentsDriver::class)
            ->and($drivers->for(CommentPlatform::Facebook)->name())->toBe('messenger');

        config(['inbox.instagram.driver' => 'log']);
        expect($drivers->for(CommentPlatform::Instagram)->name())->toBe('log');

        config(['inbox.instagram.driver' => 'instagram', 'inbox.instagram.account_id' => null]);
        expect($drivers->for(CommentPlatform::Instagram)->name())->toBe('log');

        config(['inbox.instagram.account_id' => IGC_ACCOUNT, 'inbox.messenger.driver' => 'log']);
        expect($drivers->for(CommentPlatform::Instagram)->name())->toBe('log')
            ->and($drivers->for(CommentPlatform::Facebook)->name())->toBe('log');
    });
});

describe('Comments screen', function (): void {
    it('filters by platform with counts per platform, and refuses an unknown platform', function (): void {
        igcRules();
        igcWebhook('Dam koto?', comment: '1', from: '1');
        igcWebhook('Kemon dam?', comment: '2', from: '2');
        $fb = InboxPost::query()->create(['external_id' => '104729358812001_771203394556', 'platform' => CommentPlatform::Facebook]);
        InboxComment::query()->insert([
            'external_id' => '771203394556_9', 'post_id' => $fb->id, 'commenter_id' => '7', 'commenter_name' => 'Nusrat Jahan',
            'message' => 'Kemon dam?', 'commented_at' => now(), 'kind' => 'question', 'status' => 'needs_you',
            'is_hidden' => false, 'phone_hidden' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        igcStaff();

        $ig = $this->getJson(IGC_COMMENTS.'?filter[platform]=instagram')->assertOk();
        expect($ig->json('meta.counts.all'))->toBe(2)
            ->and(collect($ig->json('data'))->pluck('platform')->unique()->values()->all())->toBe(['instagram']);
        expect($this->getJson(IGC_COMMENTS.'?filter[platform]=facebook')->json('meta.counts.all'))->toBe(1)
            ->and($this->getJson(IGC_COMMENTS)->json('meta.counts.all'))->toBe(3);
        $this->getJson(IGC_COMMENTS.'?filter[platform]=tiktok')->assertStatus(400);
        $this->getJson(IGC_COMMENTS.'?filter[platform][]=instagram')->assertStatus(400);
    });
});
