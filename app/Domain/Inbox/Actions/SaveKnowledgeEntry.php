<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\KnowledgeEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates one knowledge-base article; `updated_by` records who. At most
 * {@see KnowledgeEntry::MAX_ENTRIES} articles — checked under a lock so two saves cannot pass it.
 */
final readonly class SaveKnowledgeEntry
{
    /** @param  array{title: string, keywords: string|null, body: string, is_active: bool}  $values */
    public function handle(?KnowledgeEntry $entry, array $values, ?int $userId): KnowledgeEntry
    {
        return DB::transaction(function () use ($entry, $values, $userId): KnowledgeEntry {
            if ($entry === null) {
                $count = KnowledgeEntry::query()->lockForUpdate()->count();
                if ($count >= KnowledgeEntry::MAX_ENTRIES) {
                    throw ValidationException::withMessages(['title' => __('inbox.knowledge.full', ['max' => KnowledgeEntry::MAX_ENTRIES])]);
                }
                $entry = new KnowledgeEntry;
            }

            $entry->fill($values + ['updated_by' => $userId])->save();

            return $entry;
        });
    }
}
