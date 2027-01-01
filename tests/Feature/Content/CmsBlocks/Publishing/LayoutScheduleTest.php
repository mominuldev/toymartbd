<?php

declare(strict_types=1);

use App\Domain\Content\Actions\SaveCmsPage;
use App\Domain\Content\Blocks\Enums\LayoutScheduleStatus;
use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\DTOs\CmsPageData;
use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Events\CmsLayoutPublished;
use App\Domain\Content\Jobs\RevalidateStorefrontTags;
use App\Domain\Content\Models\CmsPage;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Content\CmsBlocks\CmsKit;

/* Scheduled publishes — docs/api/cms-blocks-publishing.md. */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $this->travelTo(CarbonImmutable::parse('2027-01-10 06:00:00', 'UTC')); // 12:00 in Dhaka
    $this->editor = CmsKit::actAsEditor();
    $this->block = CmsKit::block('faq', ['title' => 'Scheduled']);
});

function lsRename(CmsBlock $block, string $title): void
{
    $block->update(['content' => [...$block->content, 'title' => $title]]);
}

it('reads a time without an offset as Dhaka time, stores UTC and shows the schedule', function (): void {
    $created = $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00', 'note' => ' Eid '])->assertCreated()
        ->assertJsonPath('publish_at', '2027-01-10T12:00:00Z')->assertJsonPath('note', 'Eid')
        ->assertJsonPath('created_by.id', $this->editor->id);

    $this->getJson(CmsKit::ADMIN.'/check')->assertJsonPath('schedule.id', $created->json('id'));
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('schedule.id', $created->json('id'));
    expect(CmsLayoutVersion::query()->count())->toBe(0);
});

it('refuses a time that is missing, past, in Dhaka’s past or over a year away', function (?string $at): void {
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => $at])->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'publish_at');
    expect(CmsLayoutSchedule::query()->count())->toBe(0);
})->with([null, 'soon-ish', '2027-01-10T06:00:00Z', '2027-01-10T11:59', '2028-03-01T00:00']);

it('publishes the frozen snapshot when due, not the draft as it is by then', function (): void {
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00', 'note' => 'Eid'])->assertCreated();
    lsRename($this->block, 'Edited later');
    CmsKit::home()->assertJsonPath('blocks', []); // caches "nothing published"

    $this->travelTo(CarbonImmutable::parse('2027-01-10 11:59:00', 'UTC'));
    $this->artisan('toymart:content:publish-due')->assertSuccessful();
    expect(CmsLayoutVersion::query()->count())->toBe(0);

    Queue::fake([RevalidateStorefrontTags::class]);
    config(['services.storefront.url' => 'https://shop.test', 'services.storefront.revalidate_secret' => 'secret']);
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $this->artisan('toymart:content:publish-due')->assertSuccessful();
    $this->artisan('toymart:content:publish-due')->assertSuccessful();

    $version = CmsLayoutVersion::query()->sole();
    expect($version->blocks[0]['content']['title'])->toBe('Scheduled')
        ->and($version->note)->toBe('Eid')->and($version->published_by)->toBe($this->editor->id)
        ->and($this->block->refresh()->content['title'])->toBe('Edited later');
    expect(CmsLayoutSchedule::query()->sole())
        ->status->toBe(LayoutScheduleStatus::Published)->published_version->toBe(1)->pending_placement->toBeNull();
    CmsKit::home()->assertJsonPath('blocks.0.content.title', 'Scheduled');
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('schedule', null)->assertJsonPath('has_unpublished_changes', true);
    Queue::assertPushed(RevalidateStorefrontTags::class);
});

it('replaces a waiting schedule', function (): void {
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();
    lsRename($this->block, 'Second');
    $second = $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-11T18:00'])->assertCreated()->json('id');

    expect(CmsLayoutSchedule::query()->orderBy('id')->get()->pluck('status')->all())
        ->toBe([LayoutScheduleStatus::Cancelled, LayoutScheduleStatus::Pending]);
    $this->getJson(CmsKit::ADMIN.'/check')->assertJsonPath('schedule.id', $second);

    $this->travelTo(CarbonImmutable::parse('2027-01-11 12:00:00', 'UTC'));
    $this->artisan('toymart:content:publish-due')->assertSuccessful();
    expect(CmsLayoutVersion::query()->sole()->blocks[0]['content']['title'])->toBe('Second');
});

it('cancels on request, and says whether anything was waiting', function (): void {
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();
    $this->deleteJson(CmsKit::ADMIN.'/schedule')->assertOk()->assertExactJson(['cancelled' => true]);
    $this->deleteJson(CmsKit::ADMIN.'/schedule')->assertOk()->assertExactJson(['cancelled' => false]);

    $this->travelTo(CarbonImmutable::parse('2027-01-12', 'UTC'));
    $this->artisan('toymart:content:publish-due')->assertSuccessful();
    expect(CmsLayoutVersion::query()->count())->toBe(0);
});

it('cancels a waiting schedule when something is published, by hand or by reverting', function (): void {
    $v1 = $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated()->json('id');
    lsRename($this->block, 'Later');
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();
    $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('schedule', null);

    lsRename($this->block, 'Later still');
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();
    $this->postJson(CmsKit::ADMIN.'/versions/'.$v1.'/revert', ['publish' => false])->assertOk()->assertJsonPath('schedule.publish_at', '2027-01-10T12:00:00Z');
    $this->postJson(CmsKit::ADMIN.'/versions/'.$v1.'/revert')->assertCreated();
    $this->getJson(CmsKit::ADMIN)->assertJsonPath('schedule', null);

    expect(CmsLayoutSchedule::query()->where('status', 'cancelled')->count())->toBe(2);
});

it('refuses to schedule what is already live', function (): void {
    $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertConflict();
});

it('finishes quietly when the snapshot is already live', function (): void {
    $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();
    $live = CmsLayoutVersion::query()->sole();
    CmsLayoutSchedule::query()->create([
        'placement' => 'home', 'pending_placement' => 'home', 'blocks' => $live->blocks, 'block_count' => 1,
        'content_hash' => $live->content_hash, 'publish_at' => now()->subMinute(),
    ]);

    $this->artisan('toymart:content:publish-due')->assertSuccessful();

    expect(CmsLayoutVersion::query()->count())->toBe(1)
        ->and(CmsLayoutSchedule::query()->sole())->status->toBe(LayoutScheduleStatus::Published)->published_version->toBe(1);
});

it('records a failure once, shows it in the checks and lets the other layouts publish', function (): void {
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();
    $schedule = CmsLayoutSchedule::query()->sole();
    $blocks = $schedule->blocks;
    $blocks[0]['content']['title'] = null; // as when an image it uses has been deleted since
    $schedule->update(['blocks' => $blocks]);

    $page = CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'draft']);
    CmsKit::block('faq', [], ['placement' => LayoutKey::page($page->id)]);
    $this->postJson('/api/v1/admin/content/pages/'.$page->id.'/layout/schedule', ['publish_at' => '2027-01-10T18:30'])->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 13:00:00', 'UTC'));
    $this->artisan('toymart:content:publish-due')->assertFailed();
    $this->artisan('toymart:content:publish-due')->assertSuccessful(); // not retried

    $schedule->refresh();
    expect($schedule->status)->toBe(LayoutScheduleStatus::Failed)
        ->and($schedule->failure_reason)->toStartWith('faq: ')
        ->and($schedule->pending_placement)->toBeNull()
        ->and(CmsLayoutVersion::query()->sole()->placement->value)->toBe('page:'.$page->id);

    $message = $this->getJson(CmsKit::ADMIN.'/check')->assertJsonPath('schedule', null)->json('warnings.0.message');
    expect($message)->toContain('2027-01-10 18:00')->toContain((string) $schedule->failure_reason);

    $this->travel(1)->minutes();
    $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();
    expect($this->getJson(CmsKit::ADMIN.'/check')->json('warnings'))->not->toContain(fn (array $w): bool => $w['message'] === $message);
});

/** As when Redis is down: the storefront job cannot be queued once the version is committed. */
function lsBreakAfterCommit(): void
{
    Event::listen(CmsLayoutPublished::class, static function (): void {
        DB::afterCommit(static fn () => throw new RuntimeException('queue down'));
    });
}

it('shows a committed version at once even when the storefront job cannot be queued', function (string $how): void {
    $v1 = $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated()->json('id');
    lsRename($this->block, 'Second');
    if ($how === 'revert') {
        $this->postJson(CmsKit::ADMIN.'/publish')->assertCreated();
    }
    if ($how === 'schedule') {
        $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();
    }
    CmsKit::home()->assertJsonPath('blocks.0.content.title', $how === 'revert' ? 'Second' : 'Scheduled'); // cached
    auth()->forgetGuards();
    $this->actingAs($this->editor, 'web');
    lsBreakAfterCommit();

    match ($how) {
        'publish' => $this->postJson(CmsKit::ADMIN.'/publish')->assertServerError(),
        'revert' => $this->postJson(CmsKit::ADMIN.'/versions/'.$v1.'/revert')->assertServerError(),
        'schedule' => $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC')),
    };
    if ($how === 'schedule') {
        $this->artisan('toymart:content:publish-due')->assertSuccessful();
        expect(CmsLayoutSchedule::query()->sole())
            ->status->toBe(LayoutScheduleStatus::Published)->failure_reason->toBeNull()->published_version->toBe(2);
    }

    CmsKit::home()->assertJsonPath('blocks.0.content.title', $how === 'revert' ? 'Scheduled' : 'Second');
})->with(['publish', 'revert', 'schedule']);

it('runs the remaining schedules when recording a failure breaks', function (): void {
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();
    $schedule = CmsLayoutSchedule::query()->sole();
    $blocks = $schedule->blocks;
    $blocks[0]['content']['title'] = null;
    $schedule->update(['blocks' => $blocks]);
    $page = CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'draft']);
    CmsKit::block('faq', [], ['placement' => LayoutKey::page($page->id)]);
    $this->postJson('/api/v1/admin/content/pages/'.$page->id.'/layout/schedule', ['publish_at' => '2027-01-10T18:30'])->assertCreated();
    CmsLayoutSchedule::updating(static function (CmsLayoutSchedule $s): void {
        if ($s->status === LayoutScheduleStatus::Failed) {
            throw new RuntimeException('database gone');
        }
    });

    $this->travelTo(CarbonImmutable::parse('2027-01-10 13:00:00', 'UTC'));
    $this->artisan('toymart:content:publish-due')->assertFailed();

    expect(CmsLayoutVersion::query()->sole()->placement->value)->toBe('page:'.$page->id);
});

it('cancels the schedule of a page that is archived, by either way of archiving', function (bool $delete): void {
    $page = CmsPage::query()->create(['slug' => 'about', 'title' => 'About', 'status' => 'published', 'published_at' => now()]);
    $base = '/api/v1/admin/content/pages/'.$page->id;
    CmsKit::block('faq', [], ['placement' => LayoutKey::page($page->id)]);
    $this->postJson($base.'/layout/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();
    $this->postJson(CmsKit::ADMIN.'/schedule', ['publish_at' => '2027-01-10T18:00'])->assertCreated();

    if ($delete) {
        $this->deleteJson($base)->assertOk();
    } else {
        app(SaveCmsPage::class)->handle($page, new CmsPageData(title: 'About', status: PageStatus::Archived));
    }

    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $this->artisan('toymart:content:publish-due')->assertSuccessful();
    expect(CmsLayoutSchedule::query()->where('placement', 'page:'.$page->id)->sole()->status)->toBe(LayoutScheduleStatus::Cancelled)
        ->and(CmsLayoutVersion::query()->sole()->placement->value)->toBe('home'); // only the page's own
})->with(['archive' => true, 'saved as archived' => false]);

it('runs every minute on one server', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($e): bool => str_contains((string) $e->command, 'toymart:content:publish-due'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('* * * * *')->and($event->onOneServer)->toBeTrue();
});
