<?php

declare(strict_types=1);

/*
| SEO module (docs/api/seo.md): server default descriptions for pages without their own
| copy, and the redirect / robots.txt validation messages.
*/
return [
    'site_name' => 'Smart Junior',
    // The homepage title's second half when Site & branding has no tagline (storefront lib/i18n site.tagline).
    'home_tagline' => 'Toys for every age, delivered across Bangladesh.',
    'default_description' => [
        'category' => 'Shop :name toys online at Smart Junior. Genuine products, cash on delivery across Bangladesh.',
        'brand' => 'Shop genuine :name toys at Smart Junior. Cash on delivery across Bangladesh.',
        'page' => ':name — Smart Junior.',
        'home' => 'Toys for 0–12 years with the age, price and stock stated on every one. Cash on delivery across Bangladesh.',
        'blog_post' => ':name — the Smart Junior toy guide.',
        'blog_category' => ':name — articles and buying guides from Smart Junior.',
        'blog_tag' => 'Articles about :name from the Smart Junior toy guide.',
        'blog_author' => 'Articles by :name in the Smart Junior toy guide.',
        'product' => 'Buy :name online at Smart Junior. Cash on delivery across Bangladesh.',
    ],
    'redirect' => [
        'from_invalid' => 'The source must be a path starting with / (no query string or fragment).',
        'to_invalid' => 'The target must be a path starting with / or an https:// URL.',
        'same' => 'A redirect cannot point to itself.',
        'live' => ':path is a live page. Change or archive that page first; a redirect would hide it.',
        'reserved' => ':path is a built-in storefront route and cannot be redirected.',
        'loop' => 'This redirect would create a loop: :chain.',
        'duplicate' => 'A redirect from :path already exists.',
        'csv_header' => 'The first row must be the header from_path,to_path,status_code[,note].',
        'csv_empty' => 'The file has no redirect rows.',
        'csv_too_many' => 'At most :max rows per import.',
        'csv_row' => 'Row :line: :message',
        'csv_status' => 'status_code must be 301 or 302.',
    ],
    'robots' => [
        'unknown_directive' => 'Line :line: ":directive" is not a supported directive (User-agent, Allow, Disallow, Sitemap, Crawl-delay, Content-Signal).',
        'malformed' => 'Line :line: expected "Directive: value".',
        'rule_before_agent' => 'Line :line: a rule must follow a User-agent line.',
        'bad_path' => 'Line :line: a rule path must be empty or start with / or *.',
        'bad_sitemap' => 'Line :line: Sitemap must be an absolute https:// or http:// URL.',
        'bad_delay' => 'Line :line: Crawl-delay must be a number of seconds.',
        'bad_content_signal' => 'Line :line: Content-Signal must be a comma-separated list of search, ai-input or ai-train, each =yes or =no (e.g. "search=yes, ai-train=no").',
        'blocks_everything' => 'Line :line: "Disallow: /" for every crawler would remove the whole shop from search.',
    ],
    // SEO › Search Console (audit S-3): fixed sentences; Google's own error text never reaches the admin.
    'search_console' => [
        'reason' => [
            'not_connected' => 'Search Console is not connected',
            'auth_failed' => 'Google refused the service-account key',
            'no_access' => 'the service account has no access to this property',
            'provider_error' => 'Google answered with an error',
            'unreachable' => 'Google could not be reached',
        ],
        'problem' => [
            'not_connected' => 'Search Console is not connected. Add the property and the service-account key in Search Console settings, or switch on demo mode.',
            'unavailable' => 'Search Console figures are unavailable: :why. Try again in a moment.',
        ],
        'test' => [
            'demo_mode' => 'Connection successful (simulated in demo mode).',
            'connected' => 'Connected to Google Search Console successfully.',
            'no_credentials' => 'Service account JSON credentials not configured.',
            'no_property' => 'Property URL not configured.',
            'not_connected' => 'Search Console is not connected.',
            'auth_failed' => 'Connection test failed: Google refused the service-account key. Check the JSON key.',
            'no_access' => 'Connection test failed: the service account has no access to this property. Add its e-mail as a user in Search Console.',
            'provider_error' => 'Connection test failed: Google answered with an error. Try again in a moment.',
            'unreachable' => 'Connection test failed: Google could not be reached. Try again in a moment.',
        ],
        'sitemap' => [
            'demo' => 'Sitemap submission simulated successfully (Demo mode).',
            'success' => 'Sitemap submitted to Google Search Console successfully.',
            'failed' => 'Failed to submit sitemap: :why.',
        ],
    ],
];
