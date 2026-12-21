<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\Exceptions\SendUnconfirmed;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

/**
 * Sorts a send's transport failure into "never left" and "may have gone" (audit FU-X3).
 *
 * Only a failure to open the connection (DNS, refused, connect timeout — Guzzle's
 * {@see ConnectException}) proves the provider never saw the request: that one is retryable, a
 * plain {@see RuntimeException}. Anything after the connection opened — a read timeout, a reset
 * while waiting for the answer — may follow an accepted send, so it becomes
 * {@see SendUnconfirmed}, which the send job never retries. Neither message carries the URL.
 */
final class SendTransport
{
    private function __construct() {}

    public static function failure(ConnectionException $e, string $provider): RuntimeException
    {
        return $e->getPrevious() instanceof ConnectException
            ? new RuntimeException("{$provider} unreachable.")
            : new SendUnconfirmed("{$provider} did not answer after the request was sent.");
    }
}
