<?php

declare(strict_types=1);

// Unified inbox (P10): text the server composes and SENDS to a customer (quick actions).
return [
    // Auto-reply test console: "why this answer" (admin, Figma B · 45).
    'knowledge' => [
        'full' => 'The knowledge base is full (:max articles). Remove one first.',
    ],
    'auto_reply' => [
        'knowledge' => 'Knowledge: :title',
        'delivery_zone' => 'Delivery :zone · :charge · :days days',
        'district' => ':name → :zone',
        'notes' => 'Your custom instructions',
    ],
    'saved_replies' => [
        'full' => 'You have :max saved replies — the most there can be. Archive or reuse one first.',
        'unfilled' => 'Fill in or remove :blanks before sending.',
        'empty' => 'Write the message, or remove it.',
        'unknown_blank' => ':blanks is not a blank. Use “Add a blank” to insert one.',
        'need_text' => 'A saved reply needs at least one text, photo, video or voice-note message.',
        'too_many_products' => 'At most :max product cards in one reply.',
        'archived' => 'This saved reply is archived. Restore it first.',
        'trigger_empty' => 'This line is only a greeting or punctuation — it would match nothing. Write the question itself.',
        'rule_empty' => 'Write two or more letters per word, words joined with +, e.g. delivery + charge.',
        'trigger_taken' => ':shortcut already answers this. One customer message can answer with only one reply.',
        'auto_shared_only' => 'Only a reply shared with the team can answer by itself.',
        'auto_needs_trigger' => 'Add at least one line a customer writes, or a word rule, to answer by itself.',
    ],
    'welcome' => [
        'reply_required' => 'Choose the saved reply new customers receive.',
        'reply_unavailable' => 'Choose a saved reply that is shared with the team and not archived.',
    ],
    'errors' => [
        'outside_window' => 'The 24-hour customer-service window has closed. Only an approved template can be sent now.',
        'reply_closed' => 'This conversation can no longer be replied to: Messenger allows a reply only within 24 hours of the customer\'s last message (7 days with the human-agent tag, when it is switched on).',
        'template_unavailable' => 'This template is not approved for sending. Pick one from the list.',
        'template_parameters' => 'This template needs exactly :count values.',
        'template_whatsapp_only' => 'Templates can be sent only in a WhatsApp conversation.',
        'template_window_open' => 'The 24-hour window is open. Send a normal reply instead.',
        'product_not_shareable' => 'Only an active product on the online store can be shared.',
        'order_not_shareable' => "Only an order of this conversation's customer can be shared.",
    ],
    'media' => [
        'fallback' => [
            'image' => '📷 Photo: :url',
            'video' => '🎬 Video: :url',
            'audio' => '🎤 Voice note: :url',
        ],
        'wrong_image' => 'Use a JPEG, PNG, WebP or GIF photo of at most 40 megapixels.',
        'gone' => 'This file is no longer available. Attach it again.',
        'channel_refuses' => ':channel cannot send this file’s format. Use M4A for sound or MP4 for video.',
        'channel' => ['whatsapp' => 'WhatsApp', 'messenger' => 'Messenger', 'instagram' => 'Instagram', 'live_chat' => 'Live chat', 'web_form' => 'The web form'],
        'too_large' => 'The file is over the :limit MB limit.',
        'wrong_audio' => 'Use an M4A, MP3, AAC, Ogg, WebM, WAV or AMR sound file.',
        'wrong_video' => 'Use an MP4 video.',
        'too_many' => 'A reply can carry at most :max photos, videos and voice notes.',
        'image_only' => 'Pick a photo (JPEG, PNG, WebP or AVIF). An SVG or a PDF cannot be sent in a chat.',
        'wrong_kind' => 'Upload the file again: this one is missing or of another kind.',
        'unavailable' => 'A photo, video or voice note of this reply is gone, or this channel cannot send its format.',
    ],
    'quick' => [
        'product_card' => ":name\n:url",
        'tracking_link' => 'Track your order :number here: :url',
    ],
    'link_customer_not_found' => 'No customer has this phone number. Create the order first, or check the number.',
];
