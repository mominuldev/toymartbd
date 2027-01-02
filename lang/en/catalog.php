<?php

declare(strict_types=1);

// Catalog refusals shown to staff.
return [
    'delete_blocked' => [
        'orders' => 'This product is in past orders, so it cannot be deleted. Archive it instead.',
        'purchases' => 'This product is on a purchase order, so it cannot be deleted. Archive it instead.',
        'pending_adjustment' => 'A stock adjustment for this product is waiting for approval. Approve or reject it first, then delete the product.',
    ],
    'brand_in_use' => '{1} 1 product uses this brand, so it cannot be deleted. Give that product another brand first, or archive this brand instead.|[2,*] :count products use this brand, so it cannot be deleted. Give those products another brand first, or archive this brand instead.',
    'category_in_use' => [
        'subcategories' => '{1} This category has 1 subcategory, so it cannot be deleted. Delete or move the subcategory first.|[2,*] This category has :count subcategories, so it cannot be deleted. Delete or move them first.',
        'products' => '{1} 1 product is in this category, so it cannot be deleted. Move that product to another category first, or archive this category instead.|[2,*] :count products are in this category, so it cannot be deleted. Move them to another category first, or archive this category instead.',
        'banners' => '{1} 1 banner is set to show on this category only. Delete that banner or give it another category first.|[2,*] :count banners are set to show on this category only. Delete those banners or give them another category first.',
    ],
    'video' => [
        'empty' => 'The video is empty or unreadable.',
        'too_large' => 'The video is too large: the limit is :limit MB.',
        'wrong_type' => 'Only an MP4 or WebM video is accepted. Export an iPhone .mov as MP4 first.',
        'unsupported_link' => 'Use a YouTube, Facebook or Instagram video link, or an https:// link to an .mp4 or .webm file.',
    ],
];
