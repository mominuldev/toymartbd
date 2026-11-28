<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** Why a follow-up was not sent (F8). Stored on the row and shown in Inbox › Follow-ups. */
enum FollowUpSkipReason: string
{
    /** A teammate is assigned, or replied in this visit. */
    case TeammateHasChat = 'teammate_has_chat';
    /** The linked customer placed an order after the visit started. */
    case Ordered = 'ordered';
    /** The customer said they don't want it ("lagbe na", "দরকার নেই"). */
    case SaidNo = 'said_no';
    /** Staff marked the contact as not a customer (F5). */
    case NotCustomer = 'not_customer';
    /** Automatic replies are off, handed over or paused in this chat ({@see \App\Domain\Inbox\Services\FreeReplyGate::stillAllowed()}). */
    case AutomationOff = 'automation_off';
    /** Meta's 24-hour window would close: never after 23 hours. */
    case WindowClosing = 'window_closing';
    /** The reply is not chosen, archived, private, or has a blank or product that cannot be filled. */
    case ReplyNotReady = 'reply_not_ready';
    /** Follow-ups are switched off for this channel. */
    case ChannelOff = 'channel_off';
    /** Follow-ups (or this temperature's reminders) are switched off. */
    case Disabled = 'disabled';
}
