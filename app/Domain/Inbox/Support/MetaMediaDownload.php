<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\Exceptions\InboundMediaUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Downloads one file from Meta's CDN (F1c) — a Messenger/Instagram attachment URL, or the URL WhatsApp's
 * `GET /{media-id}` returned (that one needs the access token: "If you omit your token, the request will
 * fail", Cloud API media reference). Never logs the URL: it is a signed link to a customer's file.
 *
 *  - **Every hop is checked.** The HTTP client follows no redirect itself; each `Location` goes through
 *    {@see InboundMediaParser::isMetaUrl()} before it is requested, so neither a webhook body nor a redirect
 *    can point us at an internal address, and the token is never sent to a host that failed the check.
 *  - **The size is capped while reading.** The body is streamed and reading stops as soon as it passes
 *    `$maxBytes`, whether or not the answer carries a Content-Length.
 *  - One deadline (`inbox.media.inbound_timeout`) covers all hops and the whole body, so a slow drip cannot
 *    hold a worker.
 */
final class MetaMediaDownload
{
    private const int MAX_REDIRECTS = 3;

    private const int CHUNK = 65536;

    public static function get(string $url, ?string $token, int $maxBytes): string
    {
        $deadline = microtime(true) + max(1, (int) config('inbox.media.inbound_timeout', 30));

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if (! InboundMediaParser::isMetaUrl($url)) {
                throw new InboundMediaUnavailable('refused');
            }
            $response = self::request($url, $token, $deadline);

            if (! in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                return self::read($response, $maxBytes, $deadline);
            }
            // Only an absolute URL: Meta's CDN has no reason to send anything else.
            $url = $response->header('Location');
            $response->close();
        }

        throw new InboundMediaUnavailable('refused');
    }

    private static function request(string $url, ?string $token, float $deadline): Response
    {
        $left = self::left($deadline);

        try {
            $request = Http::connectTimeout(min(10, $left))
                ->timeout($left)
                // No transparent decompression: a small gzip body must not grow, and lengths stay comparable.
                ->withOptions(['stream' => true, 'read_timeout' => $left, 'allow_redirects' => false, 'decode_content' => false]);

            return ($token === null ? $request : $request->withToken($token))->get($url);
        } catch (ConnectionException) {
            // The exception text carries the URL; never rethrow it as is.
            throw new RuntimeException('Meta media CDN unreachable.');
        }
    }

    private static function read(Response $response, int $maxBytes, float $deadline): string
    {
        $body = $response->toPsrResponse()->getBody();

        try {
            if ($response->serverError() || $response->status() === 429) {
                throw new RuntimeException("Meta media CDN answered {$response->status()}.");
            }
            if (! $response->successful()) {
                // 403/404/410: the signed link expired or the file is gone.
                throw new InboundMediaUnavailable('gone');
            }
            $length = $response->header('Content-Length');
            $expected = ctype_digit($length) ? (int) $length : null;
            if ($expected !== null && $expected > $maxBytes) {
                throw new InboundMediaUnavailable('too_large');
            }

            $bytes = self::drain($body, $maxBytes, $deadline);
            if ($expected !== null && strlen($bytes) < $expected) {
                throw new RuntimeException('Meta media CDN closed the connection early.');
            }
            if ($bytes === '') {
                throw new InboundMediaUnavailable('gone');
            }

            return $bytes;
        } finally {
            $body->close();
        }
    }

    /** At most one byte past the cap is ever read. */
    private static function drain(StreamInterface $body, int $maxBytes, float $deadline): string
    {
        $bytes = '';
        do {
            self::left($deadline);
            $chunk = $body->read(min(self::CHUNK, $maxBytes + 1 - strlen($bytes)));
            $bytes .= $chunk;
            if (strlen($bytes) > $maxBytes) {
                throw new InboundMediaUnavailable('too_large');
            }
        } while ($chunk !== '');

        // An empty read that is not the end of the body is a stalled connection.
        if (! $body->eof()) {
            throw new RuntimeException('Meta media CDN stopped sending.');
        }

        return $bytes;
    }

    private static function left(float $deadline): int
    {
        $left = $deadline - microtime(true);
        if ($left <= 0) {
            throw new RuntimeException('Meta media download timed out.');
        }

        return (int) ceil($left);
    }
}
