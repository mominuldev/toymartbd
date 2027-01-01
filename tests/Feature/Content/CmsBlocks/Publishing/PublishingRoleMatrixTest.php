<?php

declare(strict_types=1);

use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\Models\CmsPage;
use App\Models\Enums\Permission;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Content\CmsBlocks\CmsKit;
use Tests\Support\RoleMatrix;

/* 403 role matrix for the publishing endpoints of both builders (CLAUDE.md rule 21). */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $page = CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'draft']);
    CmsKit::block('faq');
    CmsKit::block('faq', [], ['placement' => LayoutKey::page($page->id)]);
    $this->bases = [CmsKit::ADMIN, '/api/v1/admin/content/pages/'.$page->id.'/layout'];
});

it('guards GET check and compare with content.view', function (): void {
    foreach ($this->bases as $base) {
        RoleMatrix::assert($this, Permission::ContentView, fn () => $this->getJson($base.'/check'));
        RoleMatrix::assert($this, Permission::ContentView, fn () => $this->getJson($base.'/compare?from=live&to=draft'));
    }
});

it('guards POST and DELETE schedule with content.manage', function (): void {
    foreach ($this->bases as $base) {
        RoleMatrix::assert($this, Permission::ContentManage, fn () => $this->postJson($base.'/schedule', ['publish_at' => now()->addDay()->toIso8601String()]), 201);
        RoleMatrix::assert($this, Permission::ContentManage, fn () => $this->deleteJson($base.'/schedule'));
    }
});
