<?php

declare(strict_types=1);

namespace App\Support;

use App\Support\Logging\ExceptionContext;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Run a queued job on the sync connection — inline, in the same request — and never let
 * its failure reach the caller.
 *
 * The hosting account runs no persistent queue worker (and no scheduler cron), so a job
 * dispatched to the `database` queue is never processed: image uploads stayed `processing`
 * and their preview URLs stayed null. Dispatching the rendition jobs synchronously makes a
 * newly uploaded image reach `ready` (or `failed`) before the upload response leaves, with
 * no worker required.
 *
 * By the time the sync queue re-throws, the job's own `failed()` hook has already recorded
 * the failure (a media/image row is flipped to `failed`), so swallowing the re-thrown
 * exception keeps the upload response at its normal 201 — the record ends up `failed`, the
 * same end state as the async design, only sooner. Revert each call site to `::dispatch()`
 * once a persistent `queue:work` process (and the every-minute `schedule:run` cron) is in
 * place.
 */
final class RunJobSync
{
    public static function for(ShouldQueue $job): void
    {
        try {
            app(Bus::class)->dispatchSync($job);
        } catch (Throwable $e) {
            Log::warning('A synchronously dispatched job failed; its failed() hook has already recorded the state.', [
                'job' => $job::class,
                ...ExceptionContext::of($e),
            ]);
        }
    }
}
