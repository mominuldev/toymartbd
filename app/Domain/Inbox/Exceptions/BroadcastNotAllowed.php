<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * A broadcast step its status does not allow (F9): editing one that is no longer a draft, sending or
 * scheduling before a test landed, starting one twice, cancelling a finished one, or a test to a chat
 * whose window is not open. 409 `conflict`; nothing changed.
 */
final class BroadcastNotAllowed extends ConflictHttpException
{
    /** @param  'not_draft'|'not_tested'|'already_started'|'not_cancellable'|'test_window'|'test_channel'|'not_schedulable' $why */
    public static function because(string $why): self
    {
        $message = __('inbox_broadcasts.errors.'.$why);

        return new self(is_string($message) ? $message : $why);
    }
}
