<?php

declare(strict_types=1);

namespace App\Domain\Notification\Enums;

/**
 * A retargeting campaign's state. Every campaign starts as a `draft` and sends nothing; only
 * Schedule (marketing.send_campaigns) moves it to `scheduled` (once, on a date — waiting) or
 * `live` (a trigger campaign, or a dated one whose day has come). `paused` stops sending until
 * it is scheduled again; a dated campaign is `completed` once its audience has been worked through.
 */
enum RetargetingStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Paused = 'paused';
    case Completed = 'completed';

    /** Its audience, channel, template and timing may still change. */
    public function editable(): bool
    {
        return $this === self::Draft || $this === self::Paused;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
