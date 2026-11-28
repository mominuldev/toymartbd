<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** A timeline line in a thread; the admin translates the code (rule 35). */
enum SystemEvent: string
{
    case Assigned = 'assigned';
    case Unassigned = 'unassigned';
    case Resolved = 'resolved';
    case Reopened = 'reopened';
    /** The AI stopped and handed the thread to a person (`meta.reason`, a HandoverReason). */
    case AiHandedOver = 'ai_handed_over';
    /** A staff reply paused the AI until `meta.until`. */
    case AiPaused = 'ai_paused';
    /** Staff handed the thread back to the AI. */
    case AiHandedBack = 'ai_handed_back';
    case AiTurnedOff = 'ai_turned_off';
    case AiTurnedOn = 'ai_turned_on';
    /** Staff marked the chat "Not a customer" (F5). */
    case NotCustomer = 'not_customer';
    /** Staff undid "Not a customer" (F5). */
    case CustomerAgain = 'customer_again';
}
