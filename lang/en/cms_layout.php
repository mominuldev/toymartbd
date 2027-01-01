<?php

declare(strict_types=1);

// Section builder (homepage and static pages): checks before publishing, and scheduled publishes.
return [
    'publish_at_future' => 'The scheduled time must be in the future (Dhaka time).',
    'publish_at_too_far' => 'Choose a time within the next year.',
    'check' => [
        'empty' => 'This page has no sections. Shoppers will see an empty page.',
        'nothing_enabled' => 'Every section is switched off. Shoppers will see an empty page.',
        'missing_bangla' => '{1} One text has no Bangla. Bangla shoppers will see it in English.|[2,*] :count texts have no Bangla. Bangla shoppers will see them in English.',
        'image_without_alt' => '{1} One image has no description (alt text).|[2,*] :count images have no description (alt text).',
        'no_image' => 'This section has no image, so shoppers will not see it.',
        'no_videos' => 'This section has no videos, so shoppers will not see it.',
        'window_over' => 'The end time of this section has passed, so shoppers will not see it.',
        'window_reversed' => 'This section ends before it starts, so shoppers will never see it.',
        'no_language' => 'This section is hidden in both languages, so shoppers will not see it.',
        'no_device' => 'This section is hidden on both phones and computers, so shoppers will not see it.',
        'schedule_failed' => 'The publish scheduled for :time (Dhaka time) failed: :reason',
    ],
    'schedule' => [
        'failed_unexpected' => 'Something went wrong on our side. It has been reported.',
    ],
];
