<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Vite as FoundationVite;
use Illuminate\Support\Facades\Http;
use Tests\Support\CorrectnessInvariants;
use Tests\Support\ThrowawayDatabase;

abstract class TestCase extends BaseTestCase
{
    use CorrectnessInvariants;

    /**
     * Lazy loads that are known and accepted, as "Model::relation". Phase 9 (docs/audits/PERFORMANCE.md):
     * every N+1 found by the suite was fixed with eager loading, so this list should stay empty —
     * add an entry only with a reason, and only for a path that can never iterate a collection.
     *
     * @var list<string>
     */
    private const LAZY_LOADING_ALLOWLIST = [];

    /**
     * Checked here, before setUp() runs RefreshDatabase: a test must never reach a real
     * database (ThrowawayDatabase).
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = (string) $app['config']->get('database.default');
        ThrowawayDatabase::assert(
            (string) $app['config']->get("database.connections.{$connection}.driver"),
            (string) $app['config']->get("database.connections.{$connection}.database"),
            $app->configurationIsCached(),
        );

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach a real courier, gateway, Meta or AI endpoint (AUDIT F-15). A test
        // that sends a request nothing faked fails here instead of calling out, credentials
        // permitting. Fake what you call with Http::fake([...]).
        Http::preventStrayRequests();

        $this->ignoreViteDevServer();

        // N+1 guard: Laravel flags a lazy load only on a model hydrated as part of a multi-row result,
        // which is exactly the N+1 shape. Every test runs with it on; a violation fails the test.
        Model::preventLazyLoading();
        Model::handleLazyLoadingViolationUsing(static function (Model $model, string $relation): void {
            $key = $model::class.'::'.$relation;
            if (in_array($key, self::LAZY_LOADING_ALLOWLIST, true)) {
                return;
            }
            $log = getenv('LAZY_LOADING_LOG');
            if (is_string($log) && $log !== '') {
                // Survey mode (Phase 9): record every violation with its first app frame instead of failing.
                $frame = collect(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))
                    ->first(static fn (array $f): bool => isset($f['file']) && str_contains($f['file'], '/app/') && ! str_contains($f['file'], '/vendor/'));
                file_put_contents($log, $key.' @ '.($frame['file'] ?? '?').':'.($frame['line'] ?? '?').PHP_EOL, FILE_APPEND);

                return;
            }

            throw new LazyLoadingViolationException($model, $relation);
        });
    }

    /** withoutVite() swaps in a fresh Vite instance, so the dev-server guard is re-applied to it. */
    protected function withoutVite(): static
    {
        parent::withoutVite();
        $this->ignoreViteDevServer();

        return $this;
    }

    /**
     * A developer's running `npm run dev` writes public/hot, which changes the admin shell and
     * its CSP. Point Vite at a hot file that never exists, so the suite gives the same answer
     * with or without a dev server (AUDIT F-6).
     */
    private function ignoreViteDevServer(): void
    {
        // Set the property directly: withoutVite()'s fake overrides useHotFile() as a no-op,
        // but still inherits isRunningHot() and hotFile(), which read it.
        $vite = $this->app->make(FoundationVite::class);
        (fn () => $this->hotFile = storage_path('framework/testing/vite.hot.never'))->call($vite);
    }
}
