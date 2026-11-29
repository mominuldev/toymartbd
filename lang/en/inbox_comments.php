<?php

declare(strict_types=1);

// Facebook Page comments, F6 (docs/_design/10-inbox-free-replies.md §13).
return [
    'removed' => 'This comment was removed from Facebook.',
    'shared_only' => 'Only a reply shared with the team can answer comments by itself.',
    'needs_text' => 'Write the line that goes up under the comment.',
    'needs_trigger' => 'Add at least one line or word rule, so we know which comments it answers.',
    'unknown_blank' => 'A comment line can only use {customer_name}, {post_product} and {post_link} — not :blanks.',
    'too_many_variants' => 'At most :max other wordings.',
];
