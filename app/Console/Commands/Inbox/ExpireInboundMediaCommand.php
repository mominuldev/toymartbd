<?php

declare(strict_types=1);

namespace App\Console\Commands\Inbox;

use App\Domain\Inbox\Actions\ExpireInboundMedia;
use Illuminate\Console\Command;

/** Files customers sent, past their retention period: scheduled daily. Fails when any file could not be deleted. */
final class ExpireInboundMediaCommand extends Command
{
    protected $signature = 'toymart:inbox:expire-inbound-media';

    protected $description = 'Delete the files customers sent once they are past inbox.media.inbound_retention_days';

    public function handle(ExpireInboundMedia $expire): int
    {
        $result = $expire->handle();
        $this->info("Expired {$result['expired']} customer files; {$result['failed']} could not be deleted.");

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
