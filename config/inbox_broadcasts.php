<?php

declare(strict_types=1);

/*
| Inbox broadcasts to recent chatters (F9, docs/_design/10-inbox-free-replies.md §14).
|
| per_second: how many recipients' messages are queued per second. A started broadcast is split into chunks
|   of this many recipients; chunk n runs n seconds after the start (SendBroadcastChunk), so a 2,000-chat
|   broadcast takes about 100 s at 20/s. Meta's Messenger Send API and WhatsApp Cloud API both allow far
|   more, but a burst of identical promotional messages is what their spam signals watch, and every
|   message still goes through the `notify` queue one by one (SendInboxMessage).
*/

return [
    'per_second' => max(1, (int) env('INBOX_BROADCAST_PER_SECOND', 20)),
    // Channels broadcasts are switched off on, e.g. ['instagram'] if Meta's policy changes. None today:
    // docs/_research/meta-messaging-policy-2026.md allows promotional content inside the 24-hour window.
    'blocked_channels' => [],
    // A broadcast can be scheduled at most this many days ahead (Dhaka time).
    'schedule_max_days' => 30,
];
