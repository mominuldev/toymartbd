<?php

declare(strict_types=1);

namespace App\Console\Commands\Inbox;

use App\Domain\Inbox\Actions\RebuildUnansweredQuestions;
use Illuminate\Console\Command;

/**
 * Rebuilds the "Questions nobody answered for free" list (F4) from the last 30 days of inbound
 * text — the projection is never the source of truth (CLAUDE.md rule 8 spirit). Dismissals are kept.
 */
final class RebuildUnansweredQuestionsCommand extends Command
{
    protected $signature = 'inbox:rebuild-unanswered';

    protected $description = 'Rebuild the inbox list of questions no saved reply answered for free, from the last 30 days of messages';

    public function handle(RebuildUnansweredQuestions $rebuild): int
    {
        $count = $rebuild->handle();
        $this->info("Rebuilt {$count} unanswered question(s).");

        return self::SUCCESS;
    }
}
