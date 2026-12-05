<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Contracts;

/**
 * OPTIONAL capability of a {@see CourierGateway} whose provider puts the webhook credential
 * in the callback URL's query string instead of a header. RedX documents exactly that: "Any
 * required credentials should be included in the query parameters of the URL", e.g.
 * `https://example.com/callback?token=<token>` (docs/_research/redx-api.md). When a driver
 * implements this, ReceiveCourierWebhook verifies through it instead of `verifyWebhook()`.
 * The query value is never stored or logged.
 */
interface VerifiesWebhookQuery
{
    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, list<string>|string>  $headers
     */
    public function verifyWebhookQuery(array $query, array $headers, string $rawBody): bool;
}
