<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Ai;

use App\Domain\Ai\Inbox\AutoReply\AutoReplyDecision;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The test console's answer (Figma B · 45): what the AI would send — or that it would hand over,
 * and why — plus `used`, the facts it was given ("why this answer"). Nothing was sent or stored.
 *
 * @property array{decision: AutoReplyDecision, used: list<string>} $resource
 */
#[SchemaName('InboxAutoReplyTest')]
final class InboxAutoReplyTestResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource['decision'];

        return [
            /** @var string|null The reply that would be sent; null on handover. */
            'reply' => $d->reply,
            /** @var string|null A HandoverReason code when the AI would hand over. */
            'handover_reason' => $d->handover?->value,
            /** @var int */
            'confidence' => $d->confidence,
            /** @var 'bn'|'en' */
            'language' => $d->language,
            /** @var string */
            'model' => $d->model,
            /** @var list<string> */
            'used' => $this->resource['used'],
        ];
    }
}
