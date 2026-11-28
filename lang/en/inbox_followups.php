<?php

declare(strict_types=1);

// Inbox › Follow-ups (F8, docs/_design/10-inbox-free-replies.md §11). Validation only: what the customer
// receives is the shop's own saved reply.
return [
    'reply_required' => 'Choose the saved reply for this reminder.',
    'reply_unavailable' => 'Choose a saved reply that is shared with the team and not archived.',
];
