<?php

declare(strict_types=1);

use App\Domain\Content\Blocks\Actions\PublishLayout;
use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\Models\CmsPage;
use App\Support\PreviewToken;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Content\CmsBlocks\CmsKit;

/* Unfinished and switched-off sections in the storefront preview — docs/api/cms-blocks-draft.md. */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $this->token = PreviewToken::issue('home_draft', 1, 600);
});

it('lists unfinished and switched-off sections in place only for the editor', function (): void {
    $done = CmsKit::block('faq');
    $half = CmsKit::block('faq', ['items' => [['question' => 'Why?']]]);
    $off = CmsKit::block('chat_band', ['title' => null], ['is_enabled' => false]);
    $last = CmsKit::block('usp_band');

    CmsKit::preview($this->token)->assertOk()->assertJsonPath('blocks.*.id', [$done->uuid, $last->uuid]);

    $response = CmsKit::preview($this->token, 'en', ['editor' => '1'])->assertOk()
        ->assertJsonPath('blocks.*.id', [$done->uuid, $half->uuid, $off->uuid, $last->uuid]);
    expect($response->json('blocks.1'))->toBe(['id' => $half->uuid, 'type' => 'faq', 'incomplete' => true])
        ->and($response->json('blocks.2'))->toBe(['id' => $off->uuid, 'type' => 'chat_band', 'hidden' => true]);
});

it('sends a switched-off section in full to the editor, flagged hidden, whatever its schedule', function (): void {
    $off = CmsKit::block('faq', [], ['is_enabled' => false, 'ends_at' => now()->subDay()]);
    $empty = CmsKit::block('testimonials', [], ['is_enabled' => false]);

    CmsKit::preview($this->token)->assertOk()->assertJsonPath('blocks', []);

    $response = CmsKit::preview($this->token, 'en', ['editor' => '1'])->assertOk()
        ->assertJsonPath('blocks.0.id', $off->uuid)
        ->assertJsonPath('blocks.0.hidden', true)
        ->assertJsonPath('blocks.1', ['id' => $empty->uuid, 'type' => 'testimonials', 'hidden' => true]);
    expect($response->json('blocks.0.content.items'))->not->toBeEmpty();

    $off->update(['is_enabled' => true, 'ends_at' => null]);
    CmsKit::preview($this->token, 'en', ['editor' => '1'])->assertOk()->assertJsonMissingPath('blocks.0.hidden');
});

it('still applies the language and the schedule to the editor preview', function (): void {
    CmsKit::block('faq', ['items' => []], ['show_bn' => false]);
    CmsKit::block('faq', [], ['ends_at' => now()->subDay()]);
    CmsKit::preview($this->token, 'bn', ['editor' => '1'])->assertOk()->assertJsonPath('blocks', []);
});

it('works the same for a page', function (): void {
    $page = CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'draft']);
    $half = CmsKit::block('faq', ['items' => []], ['placement' => LayoutKey::page($page->id)]);
    $get = fn (string $query) => $this->withToken(CmsKit::storefrontToken())
        ->getJson('/api/v1/storefront/content/pages/preview?locale=en'.$query, ['X-Preview-Token' => PreviewToken::issue('page_draft', $page->id, 600)])->assertOk();

    $get('')->assertJsonPath('blocks', []);
    $get('&editor=1')->assertJsonPath('blocks', [['id' => $half->uuid, 'type' => 'faq', 'incomplete' => true]]);
});

it('never lists them live, and accepts editor=1 on the preview only', function (): void {
    CmsKit::block('faq');
    CmsKit::block('chat_band', [], ['is_enabled' => false]);
    app(PublishLayout::class)->handle(LayoutKey::home(), null);
    CmsBlock::query()->update(['is_enabled' => false]);

    CmsKit::home()->assertOk()->assertJsonCount(1, 'blocks')->assertJsonMissingPath('blocks.0.hidden');
    CmsKit::home('en', ['editor' => '1'])->assertStatus(400);
    CmsKit::preview($this->token, 'en', ['editor' => 'yes'])->assertStatus(400);
});

it('shows no proof row while it has nothing to say', function (): void {
    $hero = CmsKit::block('hero');
    $hero->update(['content' => [...$hero->content, 'proof' => ['label' => null, 'label_bn' => null, 'rating' => null, 'media_ids' => []]]]);
    CmsKit::preview($this->token)->assertOk()->assertJsonPath('blocks.0.content.proof', null);
});
