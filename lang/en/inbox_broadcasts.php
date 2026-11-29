<?php

declare(strict_types=1);

// Inbox › Broadcasts (F9, docs/_design/10-inbox-free-replies.md §14). Validation and refusals only: what the
// customer receives is the shop's own saved reply.
return [
    // Appended to every broadcast's text (F9 opt-out; a STOP reply leaves the chat out of later broadcasts).
    'opt_out' => 'Reply STOP to stop these',
    'reply_unavailable' => 'Choose a saved reply that is shared with the team and not archived.',
    'test_not_ready' => 'The reply cannot be filled in for this chat: a blank has no value or a product is no longer on the store.',
    'schedule_past' => 'Choose a time in the future (Dhaka time).',
    'schedule_too_far' => 'A broadcast can be scheduled at most :days days ahead.',
    'errors' => [
        'not_draft' => 'Only a draft can be changed.',
        'not_tested' => 'Send a test to one of your chats first.',
        'already_started' => 'This broadcast has already started.',
        'not_cancellable' => 'Only a scheduled or sending broadcast can be cancelled.',
        'not_schedulable' => 'Only a draft or a scheduled broadcast can be scheduled.',
        'test_window' => 'That chat’s 24-hour window is closed. Pick a chat that wrote within the last day.',
        'test_channel' => 'A test goes to a WhatsApp, Messenger or Instagram chat.',
    ],
];
