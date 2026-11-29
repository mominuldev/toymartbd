<?php

declare(strict_types=1);

namespace App\Domain\Notification\Enums;

/**
 * Why a short link was minted (`short_links.purpose`) — the template family whose SMS carried
 * it. Sets the link's lifetime ({@see self::ttlDays()}) and lets clicks be counted per kind.
 */
enum ShortLinkPurpose: string
{
    /** `order.*` — the tracking page with the order number pre-filled, never the order itself (rule 22). */
    case Tracking = 'tracking';
    case Review = 'review';
    /** `cart.recovery` — expires with the restore token it points at. */
    case CartRecovery = 'cart_recovery';
    case Birthday = 'birthday';
    /** Retargeting and any other marketing template. */
    case Campaign = 'campaign';
    case Other = 'other';

    public static function forTemplate(string $template, ?NotificationCategory $category = null): self
    {
        return match (true) {
            str_starts_with($template, 'order.') => self::Tracking,
            $template === 'review.request' => self::Review,
            str_starts_with($template, 'cart.') => self::CartRecovery,
            $template === 'customer.birthday' => self::Birthday,
            $category === NotificationCategory::Marketing => self::Campaign,
            default => self::Other,
        };
    }

    /** Days a link of this kind keeps redirecting (config notifications.short_links.ttl_days). */
    public function ttlDays(): int
    {
        $days = config('notifications.short_links.ttl_days.'.$this->value, 30);

        return max(1, is_int($days) ? $days : 30);
    }
}
