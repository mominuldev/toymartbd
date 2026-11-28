<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\KnowledgeEntry;

/** Removes one knowledge-base article. Nothing references it: past AI replies keep their text. */
final readonly class DeleteKnowledgeEntry
{
    public function handle(KnowledgeEntry $entry): void
    {
        $entry->delete();
    }
}
