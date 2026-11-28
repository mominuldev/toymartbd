<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Models\UnansweredQuestion;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A customer question no saved reply answered for free (F4), with the latest wording.
 *
 * @property UnansweredQuestion $resource
 */
#[SchemaName('InboxUnansweredQuestion')]
final class UnansweredQuestionResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $q = $this->resource;

        return [
            'id' => $q->id,
            /** The latest wording a customer used. */
            'text' => $q->sample,
            /** How many times customers asked it. */
            'count' => $q->count,
            'last_seen_at' => $q->last_seen_at->toIso8601String(),
        ];
    }
}
