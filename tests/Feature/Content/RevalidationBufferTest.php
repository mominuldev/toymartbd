<?php

declare(strict_types=1);

use App\Domain\Content\Jobs\FlushStorefrontRevalidation;
use App\Domain\Content\Jobs\RevalidateStorefrontTags;
use App\Domain\Content\Services\RevalidationBuffer;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

/*
 * Product and stock purges merged over a short window into one revalidation (audit A-3).
 * The rest of the suite runs with a window of 0 (phpunit.xml), which sends each at once.
 */

it('merges every purge in the window into one delayed flush, then one request', function (): void {
    config(['services.storefront.revalidate_window' => 10]);
    Queue::fake();

    RevalidationBuffer::add(['product:a']);
    RevalidationBuffer::add(['products', 'product:b']);
    RevalidationBuffer::add(['product:a']);

    Queue::assertPushed(FlushStorefrontRevalidation::class, 1);
    Queue::assertPushedOn('realtime', FlushStorefrontRevalidation::class, fn (FlushStorefrontRevalidation $job): bool => $job->delay === 10);
    Queue::assertNotPushed(RevalidateStorefrontTags::class);

    (new FlushStorefrontRevalidation)->handle();

    Queue::assertPushed(RevalidateStorefrontTags::class, 1);
    Queue::assertPushed(RevalidateStorefrontTags::class, fn (RevalidateStorefrontTags $job): bool => $job->tags === ['product:a', 'products', 'product:b']);
    expect(Cache::get(RevalidationBuffer::KEY))->toBeNull();
});

it('sends a purge added after a flush took the set with the next flush', function (): void {
    config(['services.storefront.revalidate_window' => 10, 'queue.default' => 'sync']);
    Bus::fake([RevalidateStorefrontTags::class]);

    // The sync queue runs each flush at once, as a worker does when its delay is up: the
    // uniqueness lock is released when the flush starts, so the next add queues another.
    RevalidationBuffer::add(['product:a']);
    RevalidationBuffer::add(['product:b']);

    Bus::assertDispatched(RevalidateStorefrontTags::class, 2);
    Bus::assertDispatched(RevalidateStorefrontTags::class, fn (RevalidateStorefrontTags $job): bool => $job->tags === ['product:a']);
    Bus::assertDispatched(RevalidateStorefrontTags::class, fn (RevalidateStorefrontTags $job): bool => $job->tags === ['product:b']);
});

it('sends at once with a window of 0', function (): void {
    config(['services.storefront.revalidate_window' => 0]);
    Queue::fake();

    RevalidationBuffer::add(['products', 'product:a']);

    Queue::assertPushed(RevalidateStorefrontTags::class, fn (RevalidateStorefrontTags $job): bool => $job->tags === ['products', 'product:a']);
    Queue::assertNotPushed(FlushStorefrontRevalidation::class);
});

it('does nothing when the flush finds the set empty', function (): void {
    Queue::fake();

    (new FlushStorefrontRevalidation)->handle();

    Queue::assertNothingPushed();
});
