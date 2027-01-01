<?php

declare(strict_types=1);

use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Content\Blocks\Enums\BlockType;
use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\Services\StrictBlockValidator;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\Jobs\FetchVideoLength;
use App\Domain\Content\Models\CmsPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Content\CmsBlocks\CmsKit;
use Tests\Feature\Content\CmsBlocks\Draft\DraftKit;

/* `PUT {layout}/draft` — docs/api/cms-blocks-draft.md. */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake([FetchVideoLength::class]);
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $this->user = CmsKit::actAsEditor();
});

it('starts at version 1 with nobody having saved or locked it', function (): void {
    $this->getJson(CmsKit::ADMIN)->assertOk()
        ->assertJson(['lock_version' => 1, 'saved_at' => null, 'saved_by' => null, 'lock' => null, 'schedule' => null, 'schedule_failure' => null]);
    expect(CmsLayoutDraft::query()->count())->toBe(0);
});

it('adds, edits, moves and removes sections in one save', function (): void {
    $keep = DraftKit::section('faq');
    $gone = DraftKit::section('usp_band');
    $move = DraftKit::section('rich_text');
    DraftKit::save(1, [$keep, $gone, $move])->assertOk()->assertJsonPath('lock_version', 2);
    $ids = CmsBlock::query()->pluck('id', 'uuid');

    $keep['content']['title'] = 'Changed';
    $keep['label'] = 'Main FAQ';
    $new = DraftKit::section('chat_band', [], ['starts_at' => '2027-06-15T00:00']);

    $response = DraftKit::save(2, [$move, $new, $keep])->assertOk()
        ->assertJsonPath('lock_version', 3)
        ->assertJsonPath('saved_by', ['id' => $this->user->id, 'name' => $this->user->name])
        ->assertJsonPath('blocks.*.uuid', [$move['uuid'], $new['uuid'], $keep['uuid']])
        ->assertJsonPath('blocks.*.position', [0, 1, 2])
        ->assertJsonPath('blocks.1.starts_at', '2027-06-14T18:00:00Z') // Dhaka wall time
        ->assertJsonPath('blocks.2.content.title', 'Changed')
        ->assertJsonPath('blocks.2.label', 'Main FAQ');

    expect($response->json('saved_at'))->not->toBeNull()
        ->and($response->json('blocks.0.id'))->toBe($ids[$move['uuid']])
        ->and($response->json('blocks.2.id'))->toBe($ids[$keep['uuid']])
        ->and(CmsBlock::query()->count())->toBe(3);

    // Undo of the removal: the same uuid comes back.
    DraftKit::save(3, [$move, $new, $keep, $gone])->assertOk()->assertJsonPath('blocks.3.uuid', $gone['uuid']);
});

it('brings a removed section back under the same uuid, content intact', function (bool $published): void {
    $stays = DraftKit::section('chat_band');
    $undone = DraftKit::section('faq', ['title' => 'Kept as it was'], ['label' => 'Main FAQ', 'show_bn' => false]);
    $before = DraftKit::document(DraftKit::save(1, [$undone, $stays])->assertOk());
    if ($published) {
        $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();
    }

    DraftKit::save(2, [$stays])->assertOk()->assertJsonCount(1, 'blocks');
    $after = DraftKit::save(3, $before)->assertOk()->assertJsonPath('lock_version', 4);

    expect(DraftKit::document($after))->toBe($before)
        ->and($after->json('has_unpublished_changes'))->toBe(! $published); // the same as live again
})->with(['never published' => false, 'in a published version' => true]);

it('reports a failed scheduled publish until something is published or scheduled', function (string $next): void {
    DraftKit::save(1, [DraftKit::section('faq')])->assertOk();
    $at = now()->addDay()->startOfMinute();
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => $at->toIso8601ZuluString()])->assertCreated();
    $schedule = CmsLayoutSchedule::query()->sole();
    $blocks = $schedule->blocks;
    $blocks[0]['content']['title'] = null;
    $schedule->update(['blocks' => $blocks]);
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('schedule.id', $schedule->id)->assertJsonPath('schedule_failure', null);

    $this->travelTo($at->copy()->addMinute());
    $this->artisan('toymart:content:publish-due')->assertFailed();
    $this->getJson(CmsKit::ADMIN)->assertOk()->assertJsonPath('schedule', null)
        ->assertJsonPath('schedule_failure', ['publish_at' => $at->toIso8601ZuluString(), 'reason' => $schedule->refresh()->failure_reason]);

    $this->travel(1)->minutes();
    $this->postJson(CmsKit::ADMIN.'/'.$next, $next === 'schedule' ? ['publish_at' => now()->addDay()->toIso8601ZuluString()] : [])->assertCreated();
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('schedule_failure', null);
})->with(['publish', 'schedule']);

it('keeps the version when nothing changed, for every type', function (): void {
    $blocks = array_map(static fn (string $type): array => DraftKit::section($type), BlockType::values());
    $first = DraftKit::save(1, $blocks)->assertOk()->assertJsonPath('lock_version', 2);

    DraftKit::save(2, $blocks)->assertOk()->assertJsonPath('lock_version', 2);

    // The stored form, its keys in another order as MySQL returns them.
    $echo = array_map(static fn (array $b): array => [...$b, 'content' => array_reverse($b['content'], true)], DraftKit::document($first));
    DraftKit::save(2, $echo)->assertOk()->assertJsonPath('lock_version', 2)->assertJsonPath('saved_at', $first->json('saved_at'));
});

it('accepts an empty draft', function (): void {
    CmsKit::block('faq');
    DraftKit::save(1, [])->assertOk()->assertJsonPath('blocks', [])->assertJsonPath('lock_version', 2);
});

it('refuses a stale save and hands back the current draft', function (): void {
    $mine = DraftKit::section('faq');
    DraftKit::save(1, [$mine])->assertOk();

    DraftKit::save(1, [DraftKit::section('chat_band')])
        ->assertStatus(409)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/draft-conflict')
        ->assertJsonPath('draft.lock_version', 2)
        ->assertJsonPath('draft.placement', 'home')
        ->assertJsonPath('draft.blocks.*.uuid', [$mine['uuid']])
        ->assertJsonPath('draft.saved_by.id', $this->user->id);
    expect(CmsBlock::query()->pluck('uuid')->all())->toBe([$mine['uuid']]);
});

it('refuses a section of another layout, a repeated uuid and a changed type', function (): void {
    $page = CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'draft']);
    $foreign = CmsKit::block('faq', [], ['placement' => LayoutKey::page($page->id)]);
    $own = CmsKit::block('faq');

    DraftKit::save(1, [DraftKit::section('faq', [], ['uuid' => $own->uuid]), DraftKit::section('faq', [], ['uuid' => strtoupper($foreign->uuid)])])
        ->assertUnprocessable()->assertJsonPath('errors.*.field', ['blocks.1.uuid']);
    DraftKit::save(1, [DraftKit::section('chat_band', [], ['uuid' => $own->uuid])])
        ->assertUnprocessable()->assertJsonPath('errors.*.field', ['blocks.0.type']);

    $twice = DraftKit::section('faq');
    DraftKit::save(1, [$twice, $twice])->assertUnprocessable()->assertJsonPath('errors.0.field', 'blocks.0.uuid');

    expect(CmsBlock::query()->count())->toBe(2)->and(CmsLayoutDraft::current(LayoutKey::home())->lock_version)->toBe(1);
});

it('saves the homepage and a page apart', function (): void {
    $page = CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'draft']);
    DraftKit::save(1, [DraftKit::section('faq')])->assertOk();
    DraftKit::save(1, [DraftKit::section('chat_band')], '/api/v1/admin/content/pages/'.$page->id.'/layout')
        ->assertOk()->assertJsonPath('placement', 'page:'.$page->id)->assertJsonPath('lock_version', 2);
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('blocks.*.type', ['faq'])->assertJsonPath('lock_version', 2);
});

it('saves every type with nothing filled in', function (): void {
    $blocks = array_map(static fn (string $type): array => [...DraftKit::section($type), 'content' => []], BlockType::values());
    $response = DraftKit::save(1, $blocks)->assertOk();
    DraftKit::save(2, DraftKit::document($response))->assertOk()->assertJsonPath('lock_version', 2);
});

it('keeps unfinished values as typed', function (): void {
    $media = Media::factory()->create();
    $blocks = [
        DraftKit::section('hero', ['slides' => [['headline' => null, 'cta_label' => 'Shop', 'cta_href' => null], []], 'proof' => ['label' => null, 'rating' => null, 'media_ids' => [$media->id]]]),
        DraftKit::section('hero', ['slides' => [], 'proof' => ['rating' => 45]]),
        DraftKit::section('why_band', ['stats' => [['value' => null, 'label' => 'Families'], ['value' => null]]]),
        DraftKit::section('product_rail', ['rule' => 'category', 'category_id' => null, 'limit' => 1, 'min_items' => 20]),
        DraftKit::section('flash_sale', ['limit' => null]),
        DraftKit::section('faq', ['items' => [['question' => 'Why?', 'answer' => null]]]),
    ];
    $response = DraftKit::save(1, $blocks)->assertOk();

    expect($response->json('blocks.0.content.slides'))->toHaveCount(2)
        ->and($response->json('blocks.0.content.proof.media_ids'))->toBe([$media->id])
        ->and($response->json('blocks.1.content.proof.rating'))->toBe(45)
        ->and($response->json('blocks.2.content.stats'))->toHaveCount(2)
        ->and($response->json('blocks.2.content.stats.0.label'))->toBe('Families')
        ->and($response->json('blocks.3.content'))->toMatchArray(['category_id' => null, 'limit' => 1, 'min_items' => 20])
        ->and($response->json('blocks.4.content.limit'))->toBeNull()
        ->and($response->json('blocks.5.content.items.0.question'))->toBe('Why?');

    $errors = CmsBlock::query()->orderBy('position')->get()->map(static fn (CmsBlock $b): array => array_keys(StrictBlockValidator::errors($b)))->all();
    expect($errors[0])->toEqualCanonicalizing(['slides.0.headline', 'slides.0.cta_href', 'slides.1.headline'])
        ->and($errors[1])->toEqualCanonicalizing(['slides', 'proof.rating'])
        ->and($errors[2])->toContain('stats.0.value', 'stats.1.value', 'stats.1.label')
        ->and($errors[3])->toEqualCanonicalizing(['category_id', 'limit', 'min_items'])
        ->and($errors[4])->toBe(['limit'])
        ->and($errors[5])->toBe(['items.0.answer']);

    DraftKit::save(2, DraftKit::document($response))->assertOk()->assertJsonPath('lock_version', 2);
});

it('still refuses wrong types, overlong text, bad links and unknown choices', function (string $type, array $content, string $path): void {
    $response = DraftKit::save(1, [DraftKit::section('chat_band'), DraftKit::section($type, $content)])->assertUnprocessable();
    expect(array_column($response->json('errors'), 'field'))->toContain('blocks.1.content.'.$path)
        ->and(CmsBlock::query()->count())->toBe(0);
})->with([
    'overlong' => ['hero', ['slides' => [['headline' => str_repeat('a', 121)]]], 'slides.0.headline'],
    'not text' => ['hero', ['slides' => [['headline' => ['x']]]], 'slides.0.headline'],
    'bad link' => ['hero', ['slides' => [['cta_href' => 'javascript:alert(1)']]], 'slides.0.cta_href'],
    'not an id' => ['hero', ['slides' => [['media_id' => 'abc']]], 'slides.0.media_id'],
    'not an id in a list' => ['product_rail', ['rule' => 'manual', 'product_ids' => ['abc']], 'product_ids.0'],
    'too many' => ['promo_banners', ['items' => [[], [], []]], 'items'],
    'unknown choice' => ['product_rail', ['rule' => 'nope'], 'rule'],
    'unplayable video' => ['video_reel', ['items' => [['video_url' => 'https://example.com/page']]], 'items.0.video_url'],
]);

it('names the field, not its path, in messages', function (): void {
    $response = DraftKit::save(1, [DraftKit::section('hero', ['slides' => [['headline_bn' => str_repeat('a', 121)]]])])->assertUnprocessable();
    expect($response->json('errors.0.message'))->toContain('headline (Bangla)')->not->toContain('blocks.0');
});

it('refuses a window that ends before it starts', function (): void {
    DraftKit::save(1, [DraftKit::section('faq', [], ['starts_at' => '2027-06-15T00:00:00Z', 'ends_at' => '2027-06-14T00:00:00Z'])])
        ->assertUnprocessable()->assertJsonPath('errors.*.field', ['blocks.0.ends_at']);
});

it('saves sections naming a record deleted since, which the full rules still report', function (string $type, array $content, string $path): void {
    DraftKit::save(1, [DraftKit::section($type, $content)])->assertOk();
    $block = CmsBlock::query()->sole();

    expect(data_get($block->content, $path))->toBe(999999)
        ->and(array_keys(StrictBlockValidator::errors($block)))->toBe([$path]);
    $this->postJson(CmsKit::ADMIN.'/publish')->assertUnprocessable()->assertJsonPath('errors.*.field', ['blocks.0.content.'.$path]);
})->with([
    'image' => ['promo_split', ['media_id' => 999999], 'media_id'],
    'image in a list' => ['story_hero', ['media_ids' => [999999]], 'media_ids.0'],
    'product' => ['product_rail', ['rule' => 'manual', 'product_ids' => [999999]], 'product_ids.0'],
    'category' => ['category_tiles', ['source' => 'manual', 'category_ids' => [999999]], 'category_ids.0'],
    'brand' => ['product_rail', ['rule' => 'brand', 'brand_id' => 999999], 'brand_id'],
]);

it('refuses to restore a version over a draft changed since', function (bool $publish): void {
    DraftKit::save(1, [DraftKit::section('faq')])->assertOk();
    $version = $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated()->json('id');
    $theirs = DraftKit::section('chat_band');
    DraftKit::save(2, [$theirs])->assertOk();
    $revert = fn (array $body) => $this->postJson(CmsKit::ADMIN.'/versions/'.$version.'/revert', ['publish' => $publish, ...$body]);

    $revert(['lock_version' => 2])->assertStatus(409)
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/draft-conflict')
        ->assertJsonPath('draft.lock_version', 3);
    expect(CmsBlock::query()->pluck('uuid')->all())->toBe([$theirs['uuid']])
        ->and(CmsLayoutVersion::query()->count())->toBe(1);

    $revert(['lock_version' => 3])->assertSuccessful();
    $revert([])->assertSuccessful(); // not checked
})->with(['and publish' => true, 'to the draft' => false]);

it('sanitises rich text', function (): void {
    $html = DraftKit::save(1, [DraftKit::section('rich_text', ['html' => '<p>Hi</p><script>alert(1)</script>'])])->assertOk()->json('blocks.0.content.html');
    expect($html)->toContain('<p>Hi</p>')->not->toContain('script');
});

it('rewrites the media usages and queues the lengths of new reel links', function (): void {
    $media = Media::factory()->create();
    $reel = DraftKit::section('video_reel', ['items' => [['title' => 'A', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'media_id' => $media->id]]]);
    DraftKit::save(1, [$reel])->assertOk();

    expect(DB::table('cms_block_media')->where('layer', 'draft')->pluck('block_uuid')->all())->toBe([$reel['uuid']]);
    Queue::assertPushed(FetchVideoLength::class, 1);

    DraftKit::save(2, [DraftKit::section('faq')])->assertOk();
    expect(DB::table('cms_block_media')->count())->toBe(0);
});

it('bumps the version on every older block endpoint', function (): void {
    $version = fn (): int => $this->getJson(CmsKit::ADMIN)->json('lock_version');
    $id = $this->postJson(CmsKit::ADMIN.'/blocks', ['type' => 'faq'])->assertCreated()->json('id');
    expect($version())->toBe(2);
    $this->patchJson(CmsKit::ADMIN.'/blocks/'.$id, ['label' => 'x'])->assertOk();
    expect($version())->toBe(3);
    $copy = $this->postJson(CmsKit::ADMIN.'/blocks/'.$id.'/duplicate')->assertCreated()->json('id');
    expect($version())->toBe(4);
    $this->putJson(CmsKit::ADMIN.'/order', ['ids' => [$copy, $id]])->assertOk()->assertJsonPath('lock_version', 5);
    $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();
    expect($version())->toBe(5); // publishing does not change the draft
    $this->deleteJson(CmsKit::ADMIN.'/blocks/'.$copy)->assertNoContent();
    expect($version())->toBe(6);
    $live = $this->getJson(CmsKit::ADMIN.'/versions')->json('data.0.id');
    $uuids = $this->postJson(CmsKit::ADMIN.'/versions/'.$live.'/revert', ['publish' => false])->assertOk()
        ->assertJsonPath('lock_version', 7)->assertJsonCount(2, 'blocks')->assertJsonPath('has_unpublished_changes', false);

    // A reverted draft (rows recreated under the same uuids) saves like any other.
    DraftKit::save(7, array_reverse(DraftKit::document($uuids)))->assertOk()->assertJsonPath('lock_version', 8);
});

it('needs a version, a list and known fields', function (): void {
    $this->putJson(CmsKit::ADMIN.'/draft', [])->assertUnprocessable()->assertJsonPath('errors.*.field', ['lock_version', 'blocks']);
    $this->putJson(CmsKit::ADMIN.'/draft', ['lock_version' => 1, 'blocks' => [['uuid' => 'x', 'type' => 'nope']]])
        ->assertUnprocessable()->assertJsonPath('errors.*.field', ['blocks.0.uuid', 'blocks.0.type', 'blocks.0.content']);
    $this->putJson(CmsKit::ADMIN.'/draft', ['lock_version' => 1, 'blocks' => ['a', ['uuid' => (string) Str::uuid(), 'type' => 'faq', 'content' => 'text']]])
        ->assertUnprocessable();
    $this->putJson(CmsKit::ADMIN.'/draft', ['lock_version' => 1, 'blocks' => ['x' => DraftKit::section('faq')]])
        ->assertUnprocessable()->assertJsonPath('errors.0.field', 'blocks');
});
