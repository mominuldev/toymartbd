<?php

declare(strict_types=1);

namespace App\Domain\Seo\SearchConsole;

use RuntimeException;

/**
 * Search Console could not answer (audit S-3). `reason` is stable and machine-readable; the HTTP
 * layer maps NOT_CONNECTED to a 409 `search-console-not-connected` and every other reason to a
 * 503 `search-console-unavailable` (rule 18). The message never carries Google's response body,
 * an OAuth error or a key: only the reason and, for logs, the upstream HTTP status.
 */
final class SearchConsoleException extends RuntimeException
{
    /** Not enabled, or no property URL, or no service-account key — and demo mode is off. */
    public const string NOT_CONNECTED = 'not_connected';

    /** Google refused the service account's key (OAuth token request failed, or the key cannot sign). */
    public const string AUTH = 'auth_failed';

    /** The service account has no access to the property (Google answered 403 or 404 for it). */
    public const string NO_ACCESS = 'no_access';

    /** Google answered with another error status. */
    public const string PROVIDER = 'provider_error';

    /** Google could not be reached (DNS, TLS, timeout). */
    public const string UNREACHABLE = 'unreachable';

    public function __construct(public readonly string $reason, public readonly ?int $upstreamStatus = null)
    {
        parent::__construct($reason);
    }

    /** The reason for a non-2xx answer from the Search Console API. */
    public static function forStatus(int $status): self
    {
        return new self(match ($status) {
            401 => self::AUTH,
            403, 404 => self::NO_ACCESS,
            default => self::PROVIDER,
        }, $status);
    }
}
