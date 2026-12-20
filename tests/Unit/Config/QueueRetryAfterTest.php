<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;
use Symfony\Component\Finder\Finder;

/*
 * AUDIT A-1. Redis hands a popped job to another worker once the popping connection's
 * retry_after has passed. A job that may still be running then runs twice at once, and a
 * one-try job (product import) hits max attempts and calls failed() mid-run. So every
 * worker's timeout, and every job's own $timeout, must stay below the retry_after of the
 * connection its Horizon supervisor pops through.
 */

/** @return array<string, array{connection: string, timeout: int}> queue => supervisor */
function horizonSupervisorsByQueue(): array
{
    /** @var array<string, array{connection: string, queue: list<string>, timeout: int}> $supervisors */
    $supervisors = config('horizon.environments.production');
    $byQueue = [];

    foreach ($supervisors as $supervisor) {
        foreach ($supervisor['queue'] as $queue) {
            $byQueue[$queue] = ['connection' => $supervisor['connection'], 'timeout' => $supervisor['timeout']];
        }
    }

    return $byQueue;
}

function retryAfter(string $connection): int
{
    $value = config("queue.connections.{$connection}.retry_after");
    expect($value)->toBeInt();

    return (int) $value;
}

/**
 * Every queued class under app/ that declares its own $timeout, with the queue its
 * constructor names (the literal in onQueue(), or the fallback literal when the queue
 * comes from config). A class that names no queue goes to `default`.
 *
 * @return list<array{class: string, timeout: int, queue: string}>
 */
function queuedJobsWithTimeouts(): array
{
    $jobs = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        $source = $file->getContents();

        if (! preg_match('/public int \$timeout = (\d+);/', $source, $timeout)) {
            continue;
        }

        preg_match('/^namespace ([^;]+);/m', $source, $namespace);
        $class = $namespace[1].'\\'.$file->getBasename('.php');

        if (! is_subclass_of($class, ShouldQueue::class)) {
            continue;
        }

        $queue = 'default';
        if (preg_match("/onQueue\\(\\s*'([a-z-]+)'/", $source, $literal)) {
            $queue = $literal[1];
        } elseif (preg_match("/is_string\\(\\\$queue\\) \\? \\\$queue : '([a-z-]+)'/", $source, $fallback)) {
            $queue = $fallback[1];
        }

        $jobs[] = ['class' => $class, 'timeout' => (int) $timeout[1], 'queue' => $queue];
    }

    return $jobs;
}

it('keeps every supervisor timeout below its connection retry_after', function (): void {
    foreach (horizonSupervisorsByQueue() as $queue => $supervisor) {
        expect($supervisor['timeout'])->toBeLessThan(
            retryAfter($supervisor['connection']),
            "supervisor for `{$queue}` on `{$supervisor['connection']}`",
        );
    }
});

it('keeps every job timeout below the retry_after of the connection that pops it', function (): void {
    $supervisors = horizonSupervisorsByQueue();
    $jobs = queuedJobsWithTimeouts();

    // The scan must actually find the long jobs, or this test proves nothing.
    expect(array_column($jobs, 'class'))->toContain(
        App\Domain\Catalog\Import\Jobs\ProcessProductImport::class,
        App\Domain\Fulfilment\Jobs\SyncCourierLocations::class,
    );

    foreach ($jobs as $job) {
        expect($supervisors)->toHaveKey($job['queue'], message: "{$job['class']} is queued on `{$job['queue']}`, which no supervisor works");

        $connection = $supervisors[$job['queue']]['connection'];
        expect($job['timeout'])->toBeLessThan(
            retryAfter($connection),
            "{$job['class']} ({$job['timeout']} s) on `{$job['queue']}` via `{$connection}`",
        );
    }
});

it('pops the long queue from the same Redis keys the default connection pushes to', function (): void {
    expect(config('queue.connections.redis-long.driver'))->toBe('redis')
        ->and(config('queue.connections.redis-long.connection'))->toBe(config('queue.connections.redis.connection'));
});
