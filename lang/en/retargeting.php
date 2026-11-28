<?php

declare(strict_types=1);

// Retargeting campaigns (B · 52 / B · 53). Western digits in both locales (rule 36).
return [
    'errors' => [
        'not_editable' => 'Pause the campaign before you change it.',
        'not_schedulable' => 'Only a draft or a paused campaign can be scheduled.',
        'not_pausable' => 'Only a scheduled or live campaign can be paused.',
        'not_deletable' => 'Only a draft that never sent can be deleted.',
        'audience_unavailable' => 'This audience is not available yet.',
        'send_on_past' => 'Pick today or a later date.',
        'nobody' => 'Nobody in this audience can be messaged right now, so the campaign cannot be scheduled.',
        'coupon_inactive' => 'Pick an active coupon.',
        'blocker' => [
            'template_missing' => 'Pick an active marketing template for this channel.',
            'template_inactive' => 'This template is switched off.',
            'not_approved' => 'This WhatsApp template is not approved by Meta yet.',
            'whatsapp_off' => 'WhatsApp is switched off in Integrations › Messaging.',
            'channel_unavailable' => 'Campaigns cannot be sent on this channel yet.',
        ],
    ],
];
