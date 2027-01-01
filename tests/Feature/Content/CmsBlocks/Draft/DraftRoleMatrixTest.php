<?php

declare(strict_types=1);

use App\Domain\Content\Models\CmsPage;
use App\Models\Enums\Permission;
use Illuminate\Support\Str;
use Tests\Feature\Content\CmsBlocks\CmsKit;
use Tests\Support\RoleMatrix;

/* 403 role matrix for the whole-draft save and the editing lock (CLAUDE.md rule 21). */

dataset('layouts', [
    'home' => [fn (): string => CmsKit::ADMIN],
    'page' => [fn (): string => '/api/v1/admin/content/pages/'.CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'draft'])->id.'/layout'],
]);

it('guards PUT {layout}/draft with content.manage', function (string $base): void {
    RoleMatrix::assert($this, Permission::ContentManage, fn () => $this->putJson($base.'/draft', ['lock_version' => 1, 'blocks' => []]));
})->with('layouts');

it('guards POST {layout}/lock with content.manage', function (string $base): void {
    RoleMatrix::assert($this, Permission::ContentManage, fn () => $this->postJson($base.'/lock', ['token' => (string) Str::uuid()]));
})->with('layouts');

it('guards DELETE {layout}/lock with content.manage', function (string $base): void {
    RoleMatrix::assert($this, Permission::ContentManage, fn () => $this->deleteJson($base.'/lock', ['token' => (string) Str::uuid()]), 204);
})->with('layouts');
