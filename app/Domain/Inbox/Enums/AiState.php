<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * What the AI does in one conversation right now (the Inbox chips, Figma B · 46):
 *
 *  - `unavailable` — auto-reply is off globally or for this channel (or the channel has none);
 *  - `off` — staff switched it off for this thread;
 *  - `handed_over` — the AI or a person handed the thread to staff; silent until resolved or handed back;
 *  - `paused` — a staff member replied; resumes at `ai_paused_until`;
 *  - `active` — the AI answers the customer's next message.
 */
enum AiState: string
{
    case Unavailable = 'unavailable';
    case Off = 'off';
    case HandedOver = 'handed_over';
    case Paused = 'paused';
    case Active = 'active';
}
