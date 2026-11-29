<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Contracts\ReplyShopFacts;
use App\Domain\Inbox\Enums\ReplyBlank;
use App\Domain\Inbox\Enums\SavedReplyMessageKind;
use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Support\ProductCard;
use App\Support\StorefrontUrl;

/**
 * Fills the blanks of a comment answer on the server (F6; rule 1 — no price blank exists). In Bangla,
 * the shop's first language. A blank that cannot be filled means the answer is NOT sent (null): a
 * half-filled sentence never goes up under a post.
 *
 *  - The public line may name only {customer_name} (the commenter's first name), {post_product} and
 *    {post_link} (the product of that post and its storefront link — {@see self::PUBLIC_BLANKS}).
 *  - The private reply is the saved reply's FIRST text message with the usual blanks: the commenter's
 *    first name and the shop's facts; order blanks cannot be filled for a comment (no linked chat), so
 *    a reply that needs one sends no private reply. When the post has a product still on the store, its
 *    card (name and link, no price) follows in the same message — Meta allows one private reply.
 */
final class CommentReplyRenderer
{
    /** @var list<string> */
    public const array PUBLIC_BLANKS = ['customer_name', 'post_product', 'post_link'];

    public const string LOCALE = 'bn';

    /** @var array<string, string|null>|null */
    private ?array $shop = null;

    public function __construct(private readonly ReplyShopFacts $facts) {}

    /** @return list<string> every `{key}` in a public line that is not one of the three blanks */
    public static function unknownPublicBlanks(string $text): array
    {
        preg_match_all(ReplyBlank::PATTERN, $text, $m);

        return array_values(array_unique(array_diff($m[1], self::PUBLIC_BLANKS)));
    }

    public function publicText(string $template, InboxComment $comment): ?string
    {
        $product = $this->product($comment);
        $values = [
            'customer_name' => self::firstName($comment->commenter_name),
            'post_product' => $product === null ? null : self::productName($product),
            'post_link' => $product === null ? null : StorefrontUrl::url(rtrim((string) config('inbox.storefront_url'), '/'), self::LOCALE, '/products/'.$product->slug),
        ];

        return self::fill($template, $values);
    }

    public function privateText(SavedReply $reply, InboxComment $comment): ?string
    {
        $first = $reply->loadMissing('messages')->messages->first(static fn ($m): bool => $m->kind === SavedReplyMessageKind::Text && trim((string) $m->body) !== '');
        if ($first === null) {
            return null;
        }
        $values = [ReplyBlank::CustomerName->value => self::firstName($comment->commenter_name)]
            + ($this->shop ??= $this->facts->values(self::LOCALE))
            + [ReplyBlank::OrderNumber->value => null, ReplyBlank::OrderStatus->value => null, ReplyBlank::TrackingLink->value => null];
        $text = self::fill((string) $first->body, $values);
        if ($text === null) {
            return null;
        }
        $product = $this->product($comment);

        return $product === null ? $text : $text."\n\n".ProductCard::text($product, self::LOCALE);
    }

    /** The post's product, while it is still active on the online store. */
    private function product(InboxComment $comment): ?Product
    {
        $product = $comment->post->product;

        return ProductCard::shareable($product) ? $product : null;
    }

    /** @param  array<string, string|null>  $values */
    private static function fill(string $template, array $values): ?string
    {
        $missing = false;
        $text = (string) preg_replace_callback(ReplyBlank::PATTERN, static function (array $m) use ($values, &$missing): string {
            if (! array_key_exists($m[1], $values) || $values[$m[1]] === null) {
                $missing = true;

                return $m[0];
            }

            return $values[$m[1]];
        }, $template);

        return $missing || trim($text) === '' ? null : trim($text);
    }

    private static function firstName(?string $name): ?string
    {
        $name = trim((string) $name);

        return $name === '' ? null : (preg_split('/\s+/u', $name)[0] ?? null);
    }

    private static function productName(Product $product): string
    {
        return is_string($product->name_bn) && $product->name_bn !== '' ? $product->name_bn : $product->name;
    }
}
