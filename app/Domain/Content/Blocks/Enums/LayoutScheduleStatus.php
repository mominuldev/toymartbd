<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Enums;

/** A scheduled publish leaves `pending` exactly once; the other three are final. */
enum LayoutScheduleStatus: string
{
    case Pending = 'pending';
    /** It ran: its snapshot is live, or was already live when it came due. */
    case Published = 'published';
    /** Cancelled by an editor, replaced by a newer schedule, or overtaken by a publish. */
    case Cancelled = 'cancelled';
    /** It could not be published (`failure_reason`); never retried. */
    case Failed = 'failed';
}
