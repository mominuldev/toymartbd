<?php

declare(strict_types=1);

namespace App\Console\Commands\Inbox;

use App\Domain\Inbox\Actions\RunFollowUps;
use Illuminate\Console\Command;

/** Inbox follow-ups inside Meta's 24-hour window (F8): scheduled every minute, rule-based and free. */
final class RunFollowUpsCommand extends Command
{
    protected $signature = 'toymart:inbox:follow-ups';

    protected $description = 'Judge quiet inbox customers hot or warm and send their due follow-up reminders (no AI)';

    public function handle(RunFollowUps $run): int
    {
        $result = $run->handle();
        $this->info("Tracked {$result['tracked']}, sent {$result['sent']}, closed {$result['closed']}.");

        return self::SUCCESS;
    }
}
