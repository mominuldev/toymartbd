<?php

declare(strict_types=1);

namespace App\Domain\Notification\Models;

use App\Domain\Notification\Enums\ShortLinkPurpose;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A first-party short link carried by an outbound SMS (docs/api/short-links.md). Minted by
 * {@see \App\Domain\Notification\Services\SmsLinkShortener} at send time and resolved by
 * `GET tmbd.co/{code}` ({@see \App\Domain\Notification\Actions\ResolveShortLink}).
 *
 * No recipient data at all (rule 20): the target is a storefront URL — for tracking, only the
 * `/track` page with the order number pre-filled; the phone digits are still asked for (rule 22).
 *
 * @property int $id
 * @property string $code
 * @property string $target
 * @property ShortLinkPurpose $purpose
 * @property int|null $notification_log_id
 * @property int $clicks
 * @property Carbon|null $first_clicked_at
 * @property Carbon|null $last_clicked_at
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table(name: 'short_links')]
final class ShortLink extends Model
{
    use MassPrunable;

    /** Lowercase letters and digits without 0/o, 1/l/i — unambiguous when read off a phone. */
    public const string ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

    /** 31^10 ≈ 8.2e14 codes (~49.5 bits): unguessable at the redirect's rate limit. */
    public const int CODE_LENGTH = 10;

    /** @var list<string> */
    protected $fillable = ['code', 'target', 'purpose', 'notification_log_id', 'expires_at'];

    /** @var list<string> */
    protected $hidden = ['target'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'target' => 'encrypted',
            'purpose' => ShortLinkPurpose::class,
            'clicks' => 'integer',
            'first_clicked_at' => 'datetime',
            'last_clicked_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public static function generateCode(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    /** Whether a string could be a code at all — anything else is never looked up. */
    public static function looksLikeCode(string $code): bool
    {
        return strlen($code) === self::CODE_LENGTH && strspn($code, self::ALPHABET) === self::CODE_LENGTH;
    }

    /**
     * Expired links stop redirecting at once and are deleted by the daily `model:prune`.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now());
    }
}
