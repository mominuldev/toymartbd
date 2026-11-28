<?php

declare(strict_types=1);

namespace App\Console\Commands\Notification;

use App\Domain\Notification\Actions\RunRetargetingCampaigns;
use Illuminate\Console\Command;

/** Retargeting campaigns (B · 52): queue the next batch for every SCHEDULED campaign inside its window, outside quiet hours. Every 10 minutes. */
final class RunRetargetingCampaignsCommand extends Command
{
    protected $signature = 'toymart:retargeting:run';

    protected $description = 'Queue retargeting messages for scheduled campaigns (consent, opt-out, frequency cap and quiet hours checked per customer)';

    public function handle(RunRetargetingCampaigns $run): int
    {
        $tally = $run->handle();
        $skipped = array_sum($tally['skipped']);
        $this->info("Queued {$tally['queued']}, skipped {$skipped}.");

        return self::SUCCESS;
    }
}
