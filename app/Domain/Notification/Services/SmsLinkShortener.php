<?php

declare(strict_types=1);

namespace App\Domain\Notification\Services;

use App\Domain\Notification\Enums\ShortLinkPurpose;
use App\Domain\Notification\Models\ShortLink;
use App\Domain\Notification\Support\ShortLinkBase;
use App\Domain\Notification\Support\SmsSegments;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

/**
 * Swaps every first-party storefront URL in a rendered SMS body for a short link,
 * `{base}/{code}` — rule 39: a Bangla SMS is UCS-2, 70 characters a segment, so a
 * 70-character product URL is a whole extra segment. Does nothing until the owner sets a
 * working base ({@see ShortLinkBase}): a dead link is worse than an extra segment.
 *
 * Runs on the SMS send path only ({@see \App\Domain\Notification\Jobs\SendNotification},
 * {@see \App\Domain\Notification\Jobs\SendCartRecoveryMessage}): WhatsApp is billed per
 * message, not per character, and email shows the full link. The admin's segment counter uses
 * {@see self::preview()}, which writes nothing, so a template is measured at the length a
 * customer will receive.
 *
 * Only URLs on the storefront's own hosts are shortened ({@see self::allowedHosts()}): the
 * redirect is never an open redirect. A retried send reuses the links it minted the first time
 * (same notification log, same target), so a retry does not mint a second code.
 */
final class SmsLinkShortener
{
    /** RFC 3986 characters after an http(s) scheme. Trailing sentence punctuation is given back. */
    private const string URL = '~https?://[A-Za-z0-9\-._\~:/?#\[\]@!$&\'()*+,;=%]+~';

    private const int ATTEMPTS = 5;

    public function shorten(string $body, ShortLinkPurpose $purpose, ?int $notificationLogId = null, ?CarbonInterface $expiresAt = null): string
    {
        $base = ShortLinkBase::current();
        if ($base === null) {
            return $body;
        }

        $existing = $notificationLogId === null ? [] : $this->existing($notificationLogId);

        return self::replace($body, function (string $url) use ($purpose, $notificationLogId, $expiresAt, &$existing, $base): string {
            $code = $existing[$url] ??= $this->mint($url, $purpose, $notificationLogId, $expiresAt ?? now()->addDays($purpose->ttlDays()));

            return $base.'/'.$code;
        });
    }

    /** The body as it will be sent, with a placeholder code — for the admin's live counter. Writes nothing. */
    public static function preview(string $body): string
    {
        $base = ShortLinkBase::current();

        return $base === null
            ? $body
            : self::replace($body, static fn (): string => $base.'/'.str_repeat('x', ShortLink::CODE_LENGTH));
    }

    /**
     * The storefront's hosts — the only targets a short link may point at.
     *
     * @return list<string>
     */
    public static function allowedHosts(): array
    {
        $hosts = [];
        foreach ([config('services.storefront.url'), config('cart_recovery.storefront_url'), 'https://'.self::string(config('notifications.store_url'))] as $origin) {
            $host = is_string($origin) ? parse_url($origin, PHP_URL_HOST) : null;
            if (is_string($host) && $host !== '') {
                $hosts[] = strtolower($host);
            }
        }

        return array_values(array_unique($hosts));
    }

    public static function isFirstParty(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        return in_array($scheme, ['http', 'https'], true)
            && is_string($host)
            && in_array(strtolower($host), self::allowedHosts(), true);
    }

    /** @param  callable(string): string  $short */
    private static function replace(string $body, callable $short): string
    {
        return (string) preg_replace_callback(self::URL, static function (array $match) use ($short): string {
            $url = rtrim($match[0], '.,;:!?)\'');
            $tail = substr($match[0], strlen($url));
            if (! self::isFirstParty($url)) {
                return $match[0];
            }
            $replacement = $short($url);

            // Never lengthen a message: a URL already shorter than its short link stays as is.
            return (SmsSegments::units($replacement) < SmsSegments::units($url) ? $replacement : $url).$tail;
        }, $body);
    }

    /** @return array<string, string> target → code, for links this log already minted and that still work */
    private function existing(int $notificationLogId): array
    {
        $map = [];
        foreach (ShortLink::query()->where('notification_log_id', $notificationLogId)->where('expires_at', '>', now())->get() as $link) {
            $map[$link->target] = $link->code;
        }

        return $map;
    }

    private function mint(string $url, ShortLinkPurpose $purpose, ?int $notificationLogId, CarbonInterface $expiresAt): string
    {
        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            try {
                return ShortLink::query()->create([
                    'code' => ShortLink::generateCode(),
                    'target' => $url,
                    'purpose' => $purpose,
                    'notification_log_id' => $notificationLogId,
                    'expires_at' => $expiresAt,
                ])->code;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt === self::ATTEMPTS) {
                    throw new RuntimeException('Could not mint a unique short link code.', 0, $e);
                }
            }
        }

        throw new RuntimeException('Could not mint a unique short link code.');
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
