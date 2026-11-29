<?php

declare(strict_types=1);

namespace App\Console\Commands\Inbox;

use App\Domain\Inbox\Actions\PruneInboxMediaFiles;
use Illuminate\Console\Command;

/** Uploaded inbox files that no saved reply and no message uses (F1c): scheduled daily. */
final class PruneInboxMediaCommand extends Command
{
    protected $signature = 'toymart:inbox:prune-media';

    protected $description = 'Delete uploaded inbox files that no saved reply and no chat message uses, after the grace period';

    public function handle(PruneInboxMediaFiles $prune): int
    {
        $this->info("Deleted {$prune->handle()} unused inbox files.");

        return self::SUCCESS;
    }
}
