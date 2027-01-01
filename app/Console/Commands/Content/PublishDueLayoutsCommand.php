<?php

declare(strict_types=1);

namespace App\Console\Commands\Content;

use App\Domain\Content\Blocks\Actions\RunDueLayoutSchedules;
use Illuminate\Console\Command;

/** Scheduled publishes of the homepage and the static pages (every minute, routes/console.php). */
final class PublishDueLayoutsCommand extends Command
{
    protected $signature = 'toymart:content:publish-due';

    protected $description = 'Publish the homepage and page layouts whose scheduled time has come';

    public function handle(RunDueLayoutSchedules $run): int
    {
        ['published' => $published, 'failed' => $failed] = $run->handle();
        $this->info("Published {$published} scheduled layout(s), {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
