<?php

declare(strict_types=1);

/*
| SEO module (docs/api/seo.md). Bangla copy written by the developer — needs owner review
| (PRD: human-written Bangla copy belongs to the owner).
*/
return [
    'site_name' => 'Smart Junior',
    'home_tagline' => 'সব বয়সের খেলনা, সারা বাংলাদেশে ডেলিভারি।',
    'default_description' => [
        'home' => '0–12 বছরের খেলনা, প্রতিটিতে বয়স, দাম আর স্টক পরিষ্কার লেখা। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।',
        'category' => 'Smart Junior-তে অনলাইনে :name খেলনা কিনুন। আসল পণ্য, সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।',
        'brand' => 'Smart Junior-তে আসল :name খেলনা কিনুন। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।',
        'page' => ':name — Smart Junior।',
        'blog_post' => ':name — Smart Junior খেলনা গাইড।',
        'blog_category' => ':name — Smart Junior-এর লেখা ও কেনার গাইড।',
        'blog_tag' => 'Smart Junior খেলনা গাইডে :name নিয়ে লেখা।',
        'blog_author' => 'Smart Junior খেলনা গাইডে :name-এর লেখা।',
        'product' => 'Smart Junior-তে অনলাইনে :name কিনুন। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।',
    ],
    'redirect' => [
        'from_invalid' => 'উৎস অবশ্যই / দিয়ে শুরু হওয়া একটি পাথ হতে হবে (কোয়েরি স্ট্রিং বা ফ্র্যাগমেন্ট ছাড়া)।',
        'to_invalid' => 'লক্ষ্য অবশ্যই / দিয়ে শুরু হওয়া পাথ বা https:// URL হতে হবে।',
        'same' => 'একটি রিডাইরেক্ট নিজের দিকেই নির্দেশ করতে পারে না।',
        'live' => ':path একটি চালু পেজ। আগে ওই পেজটি বদলান বা আর্কাইভ করুন; রিডাইরেক্ট এটিকে লুকিয়ে ফেলবে।',
        'reserved' => ':path স্টোরফ্রন্টের নিজস্ব রুট, এটি রিডাইরেক্ট করা যাবে না।',
        'loop' => 'এই রিডাইরেক্ট একটি লুপ তৈরি করবে: :chain।',
        'duplicate' => ':path থেকে একটি রিডাইরেক্ট আগে থেকেই আছে।',
        'csv_header' => 'প্রথম সারিটি অবশ্যই from_path,to_path,status_code[,note] হেডার হতে হবে।',
        'csv_empty' => 'ফাইলে কোনো রিডাইরেক্ট সারি নেই।',
        'csv_too_many' => 'প্রতি ইমপোর্টে সর্বোচ্চ :max সারি।',
        'csv_row' => 'সারি :line: :message',
        'csv_status' => 'status_code অবশ্যই 301 বা 302 হতে হবে।',
    ],
    'robots' => [
        'unknown_directive' => 'লাইন :line: ":directive" সমর্থিত ডিরেক্টিভ নয় (User-agent, Allow, Disallow, Sitemap, Crawl-delay, Content-Signal)।',
        'malformed' => 'লাইন :line: "Directive: value" আকারে হতে হবে।',
        'rule_before_agent' => 'লাইন :line: প্রতিটি নিয়মের আগে একটি User-agent লাইন থাকতে হবে।',
        'bad_path' => 'লাইন :line: নিয়মের পাথ খালি অথবা / বা * দিয়ে শুরু হতে হবে।',
        'bad_sitemap' => 'লাইন :line: Sitemap অবশ্যই সম্পূর্ণ https:// বা http:// URL হতে হবে।',
        'bad_delay' => 'লাইন :line: Crawl-delay সেকেন্ডের একটি সংখ্যা হতে হবে।',
        'bad_content_signal' => 'লাইন :line: Content-Signal হবে কমা দিয়ে আলাদা search, ai-input বা ai-train-এর তালিকা, প্রতিটি =yes বা =no (যেমন "search=yes, ai-train=no")।',
        'blocks_everything' => 'লাইন :line: সব ক্রলারের জন্য "Disallow: /" পুরো দোকানকে সার্চ থেকে সরিয়ে দেবে।',
    ],
    // SEO › Search Console (অডিট S-3): নির্দিষ্ট বাক্য; Google-এর নিজস্ব ত্রুটির লেখা অ্যাডমিনে যায় না।
    'search_console' => [
        'reason' => [
            'not_connected' => 'Search Console সংযুক্ত নয়',
            'auth_failed' => 'Google সার্ভিস-অ্যাকাউন্ট কী গ্রহণ করেনি',
            'no_access' => 'এই প্রপার্টিতে সার্ভিস অ্যাকাউন্টের প্রবেশাধিকার নেই',
            'provider_error' => 'Google একটি ত্রুটি জানিয়েছে',
            'unreachable' => 'Google-এর সাথে যোগাযোগ করা যায়নি',
        ],
        'problem' => [
            'not_connected' => 'Search Console সংযুক্ত নয়। Search Console সেটিংসে প্রপার্টি ও সার্ভিস-অ্যাকাউন্ট কী দিন, অথবা ডেমো মোড চালু করুন।',
            'unavailable' => 'Search Console-এর তথ্য পাওয়া যাচ্ছে না: :why। একটু পরে আবার চেষ্টা করুন।',
        ],
        'test' => [
            'demo_mode' => 'সংযোগ সফল (ডেমো মোডে অনুকরণ)।',
            'connected' => 'Google Search Console-এর সাথে সফলভাবে সংযুক্ত হয়েছে।',
            'no_credentials' => 'সার্ভিস অ্যাকাউন্টের JSON কী দেওয়া হয়নি।',
            'no_property' => 'প্রপার্টি URL দেওয়া হয়নি।',
            'not_connected' => 'Search Console সংযুক্ত নয়।',
            'auth_failed' => 'সংযোগ পরীক্ষা ব্যর্থ: Google সার্ভিস-অ্যাকাউন্ট কী গ্রহণ করেনি। JSON কী যাচাই করুন।',
            'no_access' => 'সংযোগ পরীক্ষা ব্যর্থ: এই প্রপার্টিতে সার্ভিস অ্যাকাউন্টের প্রবেশাধিকার নেই। Search Console-এ এর ই-মেইলটি ব্যবহারকারী হিসেবে যোগ করুন।',
            'provider_error' => 'সংযোগ পরীক্ষা ব্যর্থ: Google একটি ত্রুটি জানিয়েছে। একটু পরে আবার চেষ্টা করুন।',
            'unreachable' => 'সংযোগ পরীক্ষা ব্যর্থ: Google-এর সাথে যোগাযোগ করা যায়নি। একটু পরে আবার চেষ্টা করুন।',
        ],
        'sitemap' => [
            'demo' => 'সাইটম্যাপ জমা দেওয়া অনুকরণ করা হয়েছে (ডেমো মোড)।',
            'success' => 'সাইটম্যাপ Google Search Console-এ সফলভাবে জমা হয়েছে।',
            'failed' => 'সাইটম্যাপ জমা দেওয়া যায়নি: :why।',
        ],
    ],
];
