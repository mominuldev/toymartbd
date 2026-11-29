<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** One recipient of a broadcast (F9): `queued` until the send job settles it `sent`, `skipped` (with a reason) or `failed`. */
enum BroadcastRecipientStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Skipped = 'skipped';
    case Failed = 'failed';
}
