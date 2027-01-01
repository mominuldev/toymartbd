<?php

declare(strict_types=1);

use App\Domain\Content\Blocks\Actions\PublishLayout;
use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\Models\CmsPage;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Content\CmsBlocks\CmsKit;

/* GET check, GET compare and the checks POST publish enforces — docs/api/cms-blocks-publishing.md. */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    CmsKit::actAsEditor();
});

/** A section the lenient draft save accepts and the schema does not: no title. */
function lkBroken(array $attributes = []): CmsBlock
{
    return CmsKit::block('faq', ['title' => null], $attributes);
}

function lkPublish(): CmsLayoutVersion
{
    return app(PublishLayout::class)->handle(LayoutKey::home(), null);
}

it('passes a first publication of complete sections, with no changes to compare', function (): void {
    CmsKit::block('faq');
    CmsKit::block('hero');

    $this->getJson(CmsKit::ADMIN.'/check')->assertOk()
        ->assertJsonPath('errors', [])->assertJsonPath('changes', null)->assertJsonPath('schedule', null)
        ->assertJsonPath('lock_version', 1)->assertJsonPath('next_version', 1);
    $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated()->assertJsonPath('version', 1);
});

it('stops a new section that is not complete, naming the field', function (): void {
    CmsKit::block('faq');
    $broken = lkBroken(['label' => 'Questions']);

    $check = $this->getJson(CmsKit::ADMIN.'/check')->assertOk()->assertJsonCount(1, 'errors');
    expect($check->json('errors.0'))->toMatchArray(['uuid' => $broken->uuid, 'type' => 'faq', 'label' => 'Questions', 'path' => 'title'])
        ->and($check->json('errors.0.message'))->toBeString()->not->toBe('');

    $this->postJson(CmsKit::ADMIN.'/publish')->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'blocks.1.content.title');
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => now()->addDay()->toIso8601String()])->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'blocks.1.content.title');
    expect(CmsLayoutVersion::query()->count())->toBe(0);
});

it('only warns about the same failure in a section that is live and untouched, even moved', function (): void {
    $broken = lkBroken();
    $other = CmsKit::block('faq');
    lkPublish();
    $broken->update(['position' => 5]);
    $other->update(['content' => [...$other->content, 'title' => 'Changed']]);

    $check = $this->getJson(CmsKit::ADMIN.'/check')->assertOk()->assertJsonPath('errors', []);
    expect(collect($check->json('warnings'))->where('uuid', $broken->uuid)->pluck('path')->all())->toContain('title');
    $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();

    $broken->update(['label' => 'Touched']);
    $this->getJson(CmsKit::ADMIN.'/check')->assertJsonPath('errors.0.uuid', $broken->uuid);
    $this->postJson(CmsKit::ADMIN.'/publish')->assertUnprocessable();
});

it('ignores a switched-off section', function (): void {
    CmsKit::block('faq');
    lkBroken(['is_enabled' => false]);

    $this->getJson(CmsKit::ADMIN.'/check')->assertJsonPath('errors', []);
    $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();
});

it('warns about missing Bangla, images without alt text and sections nobody will see', function (): void {
    $media = App\Domain\Catalog\Media\Models\Media::factory()->create(['alt_text' => null]);
    $faq = CmsKit::block('faq', ['title_bn' => null]);
    $image = CmsKit::block('image', ['media_id' => $media->id]);
    $empty = CmsKit::block('image');
    $over = CmsKit::block('faq', [], ['ends_at' => now()->subHour()]);
    $hidden = CmsKit::block('faq', [], ['show_en' => false, 'show_bn' => false]);

    $check = $this->getJson(CmsKit::ADMIN.'/check')->assertJsonPath('errors', []);
    $found = collect($check->json('warnings'))->map(fn (array $w): array => [$w['uuid'], $w['path']])->all();

    expect($found)->toBe([
        [$faq->uuid, 'title_bn'],
        [$image->uuid, 'alt'],
        [$empty->uuid, 'media_id'],
        [$over->uuid, 'ends_at'],
        [$hidden->uuid, 'show_en'],
    ]);

    $media->update(['alt_text' => 'A red car']);
    expect(collect($this->getJson(CmsKit::ADMIN.'/check')->json('warnings'))->pluck('uuid'))->not->toContain($image->uuid);
});

it('warns about an empty page and a page with everything off, in the editor’s language', function (): void {
    $this->getJson(CmsKit::ADMIN.'/check')->assertJsonPath('warnings.0.uuid', null)
        ->assertJsonPath('warnings.0.message', __('cms_layout.check.empty', locale: 'en'));
    CmsKit::block('faq', [], ['is_enabled' => false]);
    $this->getJson(CmsKit::ADMIN.'/check?locale=bn')->assertJsonPath('warnings.0.message', __('cms_layout.check.nothing_enabled', locale: 'bn'));
});

it('shows what would change on the live page', function (): void {
    $faq = CmsKit::block('faq', ['title' => 'Old']);
    lkPublish();
    $faq->update(['content' => [...$faq->content, 'title' => 'New']]);

    $this->getJson(CmsKit::ADMIN.'/check')->assertJsonPath('next_version', 2)
        ->assertJsonPath('changes.changed.0.changes', [['path' => 'content.title', 'from' => 'Old', 'to' => 'New']]);
});

it('refuses to publish or schedule from a stale draft', function (): void {
    CmsKit::block('faq');
    CmsLayoutDraft::query()->create(['placement' => LayoutKey::home(), 'lock_version' => 4]);

    foreach (['/publish' => [], '/schedule' => ['publish_at' => now()->addDay()->toIso8601String()]] as $path => $body) {
        $this->postJson(CmsKit::ADMIN.$path, [...$body, 'lock_version' => 3])->assertConflict()
            ->assertJsonPath('draft.lock_version', 4)
            ->assertJsonPath('type', fn (string $type): bool => str_ends_with($type, 'draft-conflict'));
    }
    $this->postJson(CmsKit::ADMIN.'/publish', ['lock_version' => 4])->assertCreated();
});

it('compares versions, live and the draft, and only within one layout', function (): void {
    $faq = CmsKit::block('faq', ['title' => 'One']);
    $v1 = lkPublish();
    $faq->update(['content' => [...$faq->content, 'title' => 'Two']]);
    lkPublish();
    $faq->update(['content' => [...$faq->content, 'title' => 'Three']]);

    $changes = fn (string $from, string $to) => $this->getJson(CmsKit::ADMIN."/compare?from={$from}&to={$to}")->assertOk()->json('changed.0.changes.0');
    expect($changes((string) $v1->id, 'live'))->toMatchArray(['from' => 'One', 'to' => 'Two'])
        ->and($changes('live', 'draft'))->toMatchArray(['from' => 'Two', 'to' => 'Three'])
        ->and($changes('draft', (string) $v1->id))->toMatchArray(['from' => 'Three', 'to' => 'One']);

    $page = CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'draft']);
    $base = '/api/v1/admin/content/pages/'.$page->id.'/layout/compare';
    $this->getJson($base.'?from='.$v1->id.'&to=draft')->assertNotFound();
    $this->getJson($base.'?from=live&to=draft')->assertOk()->assertExactJson(['added' => [], 'removed' => [], 'moved' => [], 'changed' => []]);
    $this->getJson($base.'?from=live')->assertUnprocessable()->assertJsonPath('errors.0.field', 'to');
    $this->getJson($base.'?from=newest&to=draft')->assertUnprocessable();
});
