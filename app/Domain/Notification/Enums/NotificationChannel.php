<?php

declare(strict_types=1);

namespace App\Domain\Notification\Enums;

enum NotificationChannel: string
{
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
    case Email = 'email';
    /**
     * Messenger utility messages (order updates on the Facebook Page, `pages_utility_messaging`).
     * Has no template rows of its own: it sends the WhatsApp row's copy, created on the Page as a
     * Meta utility template ({@see \App\Domain\Notification\Actions\SyncMessengerTemplates}).
     * Not a preference channel either — see {@see self::templateChannels()}.
     */
    case Messenger = 'messenger';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }

    /**
     * Channels that have their own editable templates and their own opt-out row. Messenger has
     * neither: it reuses the WhatsApp copy, and a customer opted out of every other messaging
     * channel gets nothing on Messenger either (QueueOrderNotification).
     *
     * @return list<self>
     */
    public static function templateChannels(): array
    {
        return [self::Sms, self::WhatsApp, self::Email];
    }

    /** @return list<string> */
    public static function templateValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::templateChannels());
    }
}
