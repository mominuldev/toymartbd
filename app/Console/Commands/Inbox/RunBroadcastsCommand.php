<?php

declare(strict_types=1);

namespace App\Console\Commands\Inbox;

use App\Domain\Inbox\Actions\RunBroadcasts;
use Illuminate\Console\Command;

/** Inbox broadcasts to recent chatters (F9): scheduled every minute — starts due broadcasts and stamps their stats. */
final class RunBroadcastsCommand extends Command
{
    protected $signature = 'toymart:inbox:broadcasts';

    protected $description = 'Start scheduled inbox broadcasts whose time came, finish sent ones and stamp replied / ordered';

    public function handle(RunBroadcasts $run): int
    {
        $result = $run->handle();
        $this->info("Started {$result['started']}, finished {$result['finished']}, stamped {$result['stamped']}.");

        return self::SUCCESS;
    }
}
