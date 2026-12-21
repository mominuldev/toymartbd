<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\LiveChatSession;
use App\Domain\Inbox\Services\ChatAttachments;
use App\Domain\Inbox\Services\LiveChatSettings;
use App\Support\StorefrontUrl;

/**
 * What the visitor's widget may see of their conversation (docs/api/live-chat.md › Poll):
 *
 *  - only real messages: `text`/`template`, the visitor's own and the shop's that have been SENT.
 *    Never an internal note, a system line, a queued (still "typing") or failed reply, a failure
 *    reason, the AI's confidence or any AI label;
 *  - the shop's sender name as the visitor sees it: the team name for an AI reply and for the
 *    handover holding line (the AI is never given a human name); for a staff reply
 *    "{first name} · {team name}" when `show_staff_names` is on, the team name otherwise. Never a
 *    surname;
 *  - a product card (from a staff quick reply) as `{name, url}` with the server-built storefront
 *    link — a "View" link only, no add-to-cart, no price (rule 1);
 *  - a photo, video or voice note from a saved reply (F1b) as `attachment {type, url, mime, duration_ms}`.
 *    Its `body` is the text fallback ("🎤 Voice note: {url}"), so a widget that does not know
 *    `attachment` still shows a working link.
 *
 * Cursor: `after` is a message id. A staff reply is stored `queued` and sent a moment later, so it
 * can be overtaken by a newer visitor message; `next_after` therefore never moves past the oldest
 * still-queued shop message, and the widget de-duplicates by `id`.
 */
final readonly class LiveChatFeed
{
    public const int PAGE = 50;

    public function __construct(private LiveChatSettings $settings, private ChatAttachments $attachments) {}

    /**
     * @return array{messages: list<array{id: int, from: 'visitor'|'shop', sender_name: string|null, body: string, card: array{type: 'product', name: string, url: string}|null, attachment: array{type: string, url: string, mime: string, duration_ms: int|null}|null, at: string|null}>, next_after: int, delivered: list<int>}
     */
    public function after(LiveChatSession $session, int $after): array
    {
        if ($session->conversation_id === null) {
            return ['messages' => [], 'next_after' => $after, 'delivered' => []];
        }

        $rows = ConversationMessage::query()
            ->with('sender:id,name')
            ->where('conversation_id', $session->conversation_id)
            ->where('id', '>', $after)
            ->whereIn('kind', MessageKind::sentValues())
            ->where(static fn ($q) => $q->where('direction', MessageDirection::In->value)
                ->orWhereIn('delivery_status', [DeliveryStatus::Sent->value, DeliveryStatus::Delivered->value, DeliveryStatus::Read->value]))
            ->orderBy('id')
            ->limit(self::PAGE)
            ->get();

        $settings = $this->settings->all();
        $locale = $session->locale === 'en' ? 'en' : 'bn';
        $team = $settings['team_name'][$locale];

        $messages = [];
        $delivered = [];
        $next = $after;
        foreach ($rows as $m) {
            $next = max($next, $m->id);
            $shop = $m->direction === MessageDirection::Out;
            if ($shop && $m->delivery_status === DeliveryStatus::Sent) {
                $delivered[] = $m->id;
            }
            $messages[] = [
                'id' => $m->id,
                'from' => $shop ? 'shop' : 'visitor',
                'sender_name' => $shop ? self::senderName($m, $team, $settings['show_staff_names']) : null,
                'body' => (string) $m->body,
                'card' => $shop ? self::card($m, $locale) : null,
                'attachment' => $shop ? $this->attachment($m) : null,
                'at' => ($m->sent_at ?? $m->provider_sent_at ?? $m->created_at)?->toIso8601String(),
            ];
        }

        // Never move the cursor past a shop message still waiting to be sent: it will become visible.
        $queued = ConversationMessage::query()
            ->where('conversation_id', $session->conversation_id)
            ->where('direction', MessageDirection::Out->value)
            ->whereIn('kind', MessageKind::sentValues())
            ->whereIn('delivery_status', [DeliveryStatus::Queued->value, DeliveryStatus::Sending->value])
            ->where('id', '>', $after)
            ->min('id');
        if (is_numeric($queued)) {
            $next = min($next, (int) $queued - 1);
        }

        return ['messages' => $messages, 'next_after' => max($after, $next), 'delivered' => $delivered];
    }

    /** "{first name} · {team}" for a staff reply (when allowed), the team name for everything else. */
    public static function senderName(ConversationMessage $m, string $team, bool $showStaffNames): string
    {
        $ai = ($m->meta['author'] ?? null) === 'ai';
        if ($ai || $m->sender_user_id === null || ! $showStaffNames || $m->sender === null) {
            return $team;
        }
        $first = preg_split('/\s+/u', trim($m->sender->name), 2)[0] ?? '';

        return $first === '' ? $team : $first.' · '.$team;
    }

    /** @return array{type: string, url: string, mime: string, duration_ms: int|null}|null */
    private function attachment(ConversationMessage $m): ?array
    {
        $file = $this->attachments->describe($m->meta['attachment'] ?? null);

        return $file === null ? null : ['type' => $file['type'], 'url' => $file['url'], 'mime' => $file['mime'], 'duration_ms' => $file['duration_ms']];
    }

    /** @return array{type: 'product', name: string, url: string}|null */
    private static function card(ConversationMessage $m, string $locale): ?array
    {
        $card = $m->meta['card'] ?? null;
        if (! is_array($card) || ($card['type'] ?? null) !== 'product' || ! is_int($card['product_id'] ?? null)) {
            return null;
        }
        $product = Product::query()->find($card['product_id']);
        if (! $product instanceof Product || $product->status !== ProductStatus::Active || ! $product->channel_online_store) {
            return null;
        }
        $name = $locale === 'bn' && is_string($product->name_bn) && $product->name_bn !== '' ? $product->name_bn : $product->name;
        $base = rtrim((string) config('inbox.storefront_url'), '/');

        return ['type' => 'product', 'name' => $name, 'url' => StorefrontUrl::url($base, $locale, '/products/'.$product->slug)];
    }
}
