<?php

declare(strict_types=1);

// Store settings › Business, Site & branding and Branches & warehouses (Figma B · 38). NEEDS NATIVE-SPEAKER REVIEW. Digits stay Western.
return [
    'whatsapp_invalid' => 'বাংলাদেশি মোবাইল নম্বর দিন (013–019), যেমন 01711-000222।',
    'messenger_invalid' => 'ফেসবুক পেজের ইউজারনেম (অক্ষর, সংখ্যা ও ডট, 5–50 অক্ষর) বা পেজের সংখ্যাসূচক আইডি দিন, যেমন m.me/toymartbd।',
    'social_url_invalid' => [
        'facebook_url' => 'দোকানের ফেসবুক পেজের পূর্ণ https:// লিংক দিন, facebook.com বা fb.com-এ, যেমন https://www.facebook.com/toymartbd।',
        'instagram_url' => 'দোকানের ইনস্টাগ্রাম প্রোফাইলের পূর্ণ https:// লিংক দিন, instagram.com-এ, যেমন https://www.instagram.com/toymartbd।',
        'youtube_url' => 'দোকানের ইউটিউব চ্যানেলের পূর্ণ https:// লিংক দিন, youtube.com বা youtu.be-তে, যেমন https://www.youtube.com/@toymartbd।',
        'tiktok_url' => 'দোকানের টিকটক প্রোফাইলের পূর্ণ https:// লিংক দিন, tiktok.com-এ, যেমন https://www.tiktok.com/@toymartbd।',
    ],
    'upazila_mismatch' => 'এই উপজেলা নির্বাচিত জেলায় নেই।',
    'location_conflict_default' => 'ডিফল্ট লোকেশন বন্ধ করা যাবে না: বিক্রি, ওপেনিং স্টক ও স্টোর এখান থেকেই পড়ে।',
    'branch_mode_blocked' => 'একক দোকান হিসেবে চালাতে আগে অন্য :count টি চালু শাখা বন্ধ করুন।',
    'branch_mode_single' => 'স্টোরটি একক দোকান হিসেবে চলছে। আরেকটি লোকেশন যোগ বা চালু করতে আগে শাখা সেটআপে একাধিক শাখা চালু করুন।',
    'location_conflict_stock' => 'এই লোকেশনে এখনো স্টক আছে, রিজার্ভ বা আসার পথে আছে। বন্ধ করার আগে স্টক ট্রান্সফার করুন।',
    'district_metro_and_suburb' => 'একটি জেলা একসাথে মেট্রো ও সাবার্ব হতে পারে না।',
    'cod_advance_not_below_threshold' => 'অগ্রিম অবশ্যই সীমার চেয়ে কম হতে হবে।',
    'branding_media_missing' => 'মিডিয়া লাইব্রেরি থেকে একটি ছবি বেছে নিন — এই ছবিটি আর নেই।',
    'branding_media_not_image' => 'ডকুমেন্ট নয়, একটি ছবি (PNG, JPG, WebP বা AVIF) বেছে নিন।',
    'branding_media_svg' => 'ব্র্যান্ডিং ছবি ফেভিকন, ইনভয়েস, ইমেইল ও সোশ্যাল প্রিভিউতে ব্যবহার হয়, যেগুলো SVG দেখাতে পারে না। একটি PNG, JPG, WebP বা AVIF ছবি বেছে নিন।',
    'branding_media_not_ready' => 'ছবিটি এখনো প্রসেস হচ্ছে। প্রস্তুত হলে আবার সেভ করুন।',
    'branding_icon_not_square' => 'স্টোর আইকন বর্গাকার হতে হবে (প্রস্থ ও উচ্চতা সমান)।',
    'branding_icon_too_small' => 'স্টোর আইকন কমপক্ষে 512 × 512 px হতে হবে।',
    'branding_share_too_small' => 'সোশ্যাল শেয়ার ছবি কমপক্ষে 1200 px চওড়া হতে হবে।',
    'branding_share_wrong_ratio' => 'সোশ্যাল শেয়ার ছবির অনুপাত 1.91:1 হতে হবে, যেমন 1200 × 630 px।',
    'cache_not_connected' => 'শপটি এই অ্যাডমিনের সাথে যুক্ত নয়, তাই ক্যাশ ক্লিয়ার হয়নি। সার্ভারে STOREFRONT_URL ও STOREFRONT_REVALIDATE_SECRET সেট করুন।',
    'cache_refused' => 'শপ অনুরোধটি গ্রহণ করেনি, তাই ক্যাশ ক্লিয়ার হয়নি। দুই সার্ভারে STOREFRONT_REVALIDATE_SECRET একই আছে কি না এবং ঘড়ির সময় ঠিক আছে কি না দেখুন।',
    'cache_unreachable' => 'শপ থেকে সাড়া পাওয়া যায়নি, তাই ক্যাশ ক্লিয়ার নাও হতে পারে। একটু পরে আবার চেষ্টা করুন।',
];
