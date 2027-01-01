<?php

declare(strict_types=1);

use App\Models\Enums\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Feature\Content\CmsBlocks\CmsKit;
use Tests\Feature\Content\CmsBlocks\Draft\DraftKit;

/* The advisory editing lock — docs/api/cms-blocks-draft.md. */

beforeEach(function (): void {
    $this->freezeSecond();
    $this->first = CmsKit::actAsEditor();
    $this->second = User::factory()->withRole(Role::ContentEditor)->create()->refresh();
    $this->a = (string) Str::uuid();
    $this->b = (string) Str::uuid();
    $this->lock = fn (string $token, bool $force = false) => $this->postJson(CmsKit::ADMIN.'/lock', ['token' => $token, 'force' => $force])->assertOk();
    $this->as = function (User $user): void {
        auth()->forgetGuards();
        $this->actingAs($user, 'web');
    };
});

it('gives the lock to one tab and names the holder to the others', function (): void {
    ($this->lock)($this->a)->assertExactJson(['name' => $this->first->name, 'mine' => true, 'lock_version' => 1]);
    ($this->lock)($this->b)->assertJson(['name' => $this->first->name, 'mine' => false]); // the same person's other tab

    ($this->as)($this->second);
    ($this->lock)($this->b)->assertJson(['name' => $this->first->name, 'mine' => false]);
    ($this->lock)($this->a)->assertJson(['mine' => false]); // a token is no use to someone else
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('lock', ['name' => $this->first->name, 'mine' => false]);
});

it('is taken over with force, and the old holder finds out', function (): void {
    ($this->lock)($this->a);
    ($this->as)($this->second);
    ($this->lock)($this->b, true)->assertJson(['name' => $this->second->name, 'mine' => true]);
    ($this->as)($this->first);
    ($this->lock)($this->a)->assertJson(['name' => $this->second->name, 'mine' => false]);
});

it('lapses after 90 seconds unless renewed', function (): void {
    ($this->lock)($this->a);
    $this->travel(60)->seconds();
    ($this->lock)($this->a)->assertJson(['mine' => true]);
    $this->travel(89)->seconds();
    ($this->as)($this->second);
    ($this->lock)($this->b)->assertJson(['mine' => false]);
    $this->travel(1)->seconds();
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('lock', null);
    ($this->lock)($this->b)->assertJson(['mine' => true]);
});

it('is released only by its own tab', function (): void {
    ($this->lock)($this->a);
    $this->deleteJson(CmsKit::ADMIN.'/lock', ['token' => $this->b])->assertNoContent();
    ($this->as)($this->second);
    $this->deleteJson(CmsKit::ADMIN.'/lock', ['token' => $this->a])->assertNoContent();
    ($this->lock)($this->b)->assertJson(['mine' => false]);
    ($this->as)($this->first);
    $this->deleteJson(CmsKit::ADMIN.'/lock', ['token' => $this->a])->assertNoContent();
    ($this->as)($this->second);
    ($this->lock)($this->b)->assertJson(['mine' => true]);
});

it('is advisory: a save without it goes through, and the lock reports the new version', function (): void {
    ($this->lock)($this->a);
    ($this->as)($this->second);
    DraftKit::save(1, [DraftKit::section('faq')])->assertOk();
    ($this->lock)($this->b)->assertJson(['mine' => false, 'lock_version' => 2]);
});

it('needs a uuid token', function (): void {
    $this->postJson(CmsKit::ADMIN.'/lock', ['token' => 'x'])->assertUnprocessable()->assertJsonPath('errors.0.field', 'token');
    $this->deleteJson(CmsKit::ADMIN.'/lock')->assertUnprocessable()->assertJsonPath('errors.0.field', 'token');
});
