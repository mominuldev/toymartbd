<?php

declare(strict_types=1);

// Facebook Page comments, F6 (docs/_design/10-inbox-free-replies.md §13). NEEDS NATIVE-SPEAKER REVIEW.
return [
    'removed' => 'এই কমেন্টটি ফেসবুক থেকে সরানো হয়েছে।',
    'shared_only' => 'শুধু টিমের সাথে শেয়ার করা উত্তরই নিজে থেকে কমেন্টের উত্তর দিতে পারে।',
    'needs_text' => 'কমেন্টের নিচে যে লাইনটি যাবে, সেটি লিখুন।',
    'needs_trigger' => 'অন্তত একটি লাইন বা শব্দের নিয়ম দিন, যাতে বোঝা যায় কোন কমেন্টের উত্তর দেবে।',
    'unknown_blank' => 'কমেন্টের লাইনে শুধু {customer_name}, {post_product} আর {post_link} ব্যবহার করা যায় — :blanks নয়।',
    'too_many_variants' => 'সর্বোচ্চ :max টি অন্য লেখা।',
];
