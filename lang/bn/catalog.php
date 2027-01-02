<?php

declare(strict_types=1);

// Catalog refusals shown to staff. NEEDS NATIVE-SPEAKER REVIEW.
return [
    'delete_blocked' => [
        'orders' => 'এই পণ্য আগের অর্ডারে আছে, তাই মুছে ফেলা যাবে না। বদলে আর্কাইভ করুন।',
        'purchases' => 'এই পণ্য ক্রয় অর্ডারে আছে, তাই মুছে ফেলা যাবে না। বদলে আর্কাইভ করুন।',
        'pending_adjustment' => 'এই পণ্যের একটি স্টক সমন্বয় অনুমোদনের অপেক্ষায় আছে। আগে সেটি অনুমোদন বা বাতিল করুন, তারপর পণ্যটি মুছুন।',
    ],
    'video' => [
        'empty' => 'ভিডিওটি খালি বা পড়া যাচ্ছে না।',
        'too_large' => 'ভিডিওটি বেশি বড়: সর্বোচ্চ :limit MB।',
        'wrong_type' => 'শুধু MP4 বা WebM ভিডিও নেওয়া হয়। iPhone-এর .mov আগে MP4 করে নিন।',
        'unsupported_link' => 'YouTube, Facebook বা Instagram ভিডিওর লিংক দিন, অথবা .mp4 বা .webm ফাইলের https:// লিংক।',
    ],
];
