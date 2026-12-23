<?php

declare(strict_types=1);

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Services\StorefrontCache;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LogicException;
use RuntimeException;

/**
 * Tells the Next.js storefront to drop cached pages by tag — the sender side of
 * docs/api/revalidation.md.
 *
 * - Queued and released only after the surrounding transaction commits (rule 4).
 * - Signs `"<timestamp>.<raw body>"` with HMAC-SHA256 under STOREFRONT_REVALIDATE_SECRET.
 * - Network errors and 5xx are retried with backoff; a 4xx is a bug on one side of
 *   the contract and is logged, not retried.
 * - No-op (debug log) when the storefront URL or secret is not configured.
 * - Every tag must be in the shared vocabulary (`resources/contract/revalidation-tags.json`,
 *   audit FU-W1). An unlisted tag is a contract bug: the test suite refuses to dispatch it
 *   (LogicException); in production it is logged and still sent.
 */
final class RevalidateStorefrontTags implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const string PATH = '/api/revalidate';

    /** Receiver rule 3: `^[a-z0-9:_-]{1,100}$`, 1–50 tags. */
    public const string TAG_PATTERN = '/^[a-z0-9:_-]{1,100}$/';

    public const int MAX_TAGS = 50;

    /** The tag vocabulary shared with the storefront (copied to its shared/contract/ by sync:storefront). */
    public const string VOCABULARY = 'resources/contract/revalidation-tags.json';

    /** @var list<string>|null One regex per vocabulary entry the API sends (`sent: true`), read once per process. */
    private static ?array $patterns = null;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var list<string> */
    public readonly array $tags;

    /**
     * @param  list<string>  $tags
     */
    public function __construct(array $tags)
    {
        $this->tags = array_values(array_unique($tags));
        $unlisted = self::unlisted($this->tags);
        if ($unlisted !== []) {
            if (app()->runningUnitTests()) {
                throw new LogicException('Storefront tags outside '.self::VOCABULARY.': '.implode(', ', $unlisted));
            }
            Log::warning('Storefront revalidation sends tags outside the shared vocabulary.', ['unlisted' => $unlisted]);
        }
        $this->afterCommit();
        $this->onQueue('realtime');
    }

    /**
     * The tags that match no vocabulary entry. A tag outside the receiver's shape is not checked:
     * {@see handle()} drops it anyway.
     *
     * @param  list<string>  $tags
     * @return list<string>
     */
    public static function unlisted(array $tags): array
    {
        $patterns = self::patterns();
        if ($patterns === []) {
            return [];
        }

        return array_values(array_filter($tags, static function (string $tag) use ($patterns): bool {
            if (preg_match(self::TAG_PATTERN, $tag) !== 1) {
                return false;
            }
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $tag) === 1) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Every vocabulary entry: `tag` (with `{slug}` / `{id}` placeholders) and `sent`.
     *
     * @return list<array{tag: string, sent: bool}>
     */
    public static function vocabulary(): array
    {
        $path = base_path(self::VOCABULARY);
        $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $entries = is_array($json) && is_array($json['tags'] ?? null) ? $json['tags'] : [];
        $out = [];
        foreach ($entries as $entry) {
            if (is_array($entry) && is_string($entry['tag'] ?? null)) {
                $out[] = ['tag' => $entry['tag'], 'sent' => ($entry['sent'] ?? false) === true];
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function patterns(): array
    {
        return self::$patterns ??= array_map(
            static fn (array $e): string => '/^'.strtr(preg_quote($e['tag'], '/'), ['\{slug\}' => '[a-z0-9_-]+', '\{id\}' => '[1-9][0-9]*']).'$/D',
            array_values(array_filter(self::vocabulary(), static fn (array $e): bool => $e['sent'])),
        );
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(): void
    {
        $url = config('services.storefront.url');
        $secret = config('services.storefront.revalidate_secret');

        if (! is_string($url) || $url === '' || ! is_string($secret) || $secret === '') {
            Log::debug('Storefront revalidation skipped: STOREFRONT_URL or STOREFRONT_REVALIDATE_SECRET is empty.', ['tags' => $this->tags]);

            return;
        }

        $tags = array_values(array_filter($this->tags, static fn (string $tag): bool => preg_match(self::TAG_PATTERN, $tag) === 1));

        if (count($tags) !== count($this->tags)) {
            Log::warning('Storefront revalidation dropped tags outside the contract vocabulary.', [
                'dropped' => array_values(array_diff($this->tags, $tags)),
            ]);
        }

        foreach (array_chunk($tags, self::MAX_TAGS) as $chunk) {
            $this->send(rtrim($url, '/').self::PATH, $secret, $chunk);
        }
    }

    /**
     * The signed request itself (docs/api/revalidation.md), shared with the admin's
     * "Clear cache" ({@see StorefrontCache}), which needs the answer at once.
     *
     * @param  list<string>  $tags
     *
     * @throws ConnectionException
     */
    public static function post(string $endpoint, string $secret, array $tags): Response
    {
        $body = json_encode(['tags' => $tags], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();

        return Http::timeout(10)
            ->withHeaders([
                'X-Revalidate-Timestamp' => $timestamp,
                'X-Revalidate-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
            ])
            ->withBody($body, 'application/json')
            ->post($endpoint);
    }

    /**
     * @param  list<string>  $tags
     */
    private function send(string $endpoint, string $secret, array $tags): void
    {
        try {
            $response = self::post($endpoint, $secret, $tags);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Storefront revalidation could not connect; will retry.', previous: $e);
        }

        if ($response->serverError()) {
            throw new RuntimeException("Storefront revalidation failed with HTTP {$response->status()}; will retry.");
        }

        if ($response->clientError()) {
            // A 4xx means the two sides disagree on the contract (signature, clock, tag shape).
            // Retrying cannot fix that, so log loudly and stop.
            Log::error('Storefront revalidation rejected; not retrying.', ['status' => $response->status(), 'tags' => $tags]);
            $this->fail(new RuntimeException("Storefront revalidation rejected with HTTP {$response->status()}."));
        }
    }
}
