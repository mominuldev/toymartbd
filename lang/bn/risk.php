<?php

declare(strict_types=1);

// Fraud & risk › Risk rules › BD Courier (rule 24e, audit FU-R1). NEEDS NATIVE-SPEAKER REVIEW. Digits stay Western.
return [
    'bdcourier_host' => 'BD Courier-এর নিজস্ব https ঠিকানা দিন (:hosts)। কী এবং গ্রাহকদের ফোন নম্বর সেখানেই পাঠানো হয়।',
    'bdcourier_key_for_new_url' => 'অন্য ঠিকানা ব্যবহার করতে API কী আবার দিন: সংরক্ষিত কী শুধু যে ঠিকানার সাথে সংরক্ষিত হয়েছে সেখানেই পাঠানো হয়।',
];
