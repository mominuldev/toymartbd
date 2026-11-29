<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** Why a chat did not receive a broadcast (F9). Stored on the recipient row; the counts show per broadcast. */
enum BroadcastSkipReason: string
{
    /** Staff marked the contact "Not a customer" (F5). */
    case NotCustomer = 'not_customer';
    /** Automatic messages are off, handed over or paused in this chat ({@see \App\Domain\Inbox\Services\FreeReplyGate::stillAllowed()}). */
    case AutomationOff = 'automation_off';
    /** The customer replied STOP to a broadcast (`inbox_conversations.broadcasts_opted_out_at`). */
    case OptedOut = 'opted_out';
    /** Another broadcast reached this chat within the "skip anyone messaged by a broadcast in the last" hours. */
    case RecentlyBroadcast = 'recently_broadcast';
    /** Meta's 24-hour window closed (or 23 hours passed) before it could go. */
    case WindowClosed = 'window_closed';
    /** The saved reply was archived, or a blank / product could not be filled for this chat. */
    case ReplyNotReady = 'reply_not_ready';
    /** The broadcast was cancelled before this chat's turn. */
    case Cancelled = 'cancelled';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
