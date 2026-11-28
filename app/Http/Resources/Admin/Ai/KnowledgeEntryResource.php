<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Ai;

use App\Domain\Inbox\Models\KnowledgeEntry;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One article of the AI auto-reply knowledge base.
 *
 * @property KnowledgeEntry $resource
 */
#[SchemaName('InboxKnowledgeEntry')]
final class KnowledgeEntryResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $e = $this->resource;

        return [
            'id' => $e->id,
            'title' => $e->title,
            /** @var string|null */
            'keywords' => $e->keywords,
            'body' => $e->body,
            'is_active' => $e->is_active,
            /** @var string|null */
            'updated_at' => $e->updated_at?->toIso8601String(),
        ];
    }
}
