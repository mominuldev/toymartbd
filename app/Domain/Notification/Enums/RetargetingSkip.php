<?php

declare(strict_types=1);

namespace App\Domain\Notification\Enums;

/** Why a retargeting campaign did not message a customer (`retargeting_sends.skip_reason`). */
enum RetargetingSkip: string
{
    case NoPhone = 'no_phone';
    case Blocked = 'blocked';
    /** Never opted in to marketing on this channel (marketing is off by default). */
    case NoConsent = 'no_consent';
    /** Explicitly turned marketing off on this channel — always wins. */
    case OptedOut = 'opted_out';
    /** Had a marketing message (any campaign or automation) inside the frequency cap. */
    case FrequencyCap = 'frequency_cap';
    /** Stop rule: ordered after qualifying, before the message went out. */
    case Ordered = 'ordered';
    case TemplateInactive = 'template_inactive';
    /** WhatsApp switched off, or the template is no longer approved. */
    case ChannelUnavailable = 'channel_unavailable';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
