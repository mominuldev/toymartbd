<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A storefront visitor's live-chat session (docs/api/live-chat.md). Written only by the Inbox live
 * chat Actions and the {@see \App\Domain\Inbox\Drivers\LiveChatDriver}. The visitor token is never
 * stored, only its SHA-256 (`token_hash`). `visitor_phone` (E.164) is personal data: masked
 * without customers.view_pii, never logged (rule 20). `customer_id` is a match by phone that
 * nobody verified.
 *
 * @property int $id
 * @property string $public_id
 * @property string $token_hash
 * @property int|null $conversation_id
 * @property string $locale
 * @property string|null $visitor_name
 * @property string|null $visitor_phone
 * @property int|null $customer_id
 * @property string|null $device
 * @property int $visit_count
 * @property Carbon|null $visit_started_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $visitor_typing_until
 * @property Carbon|null $shop_typing_until
 * @property Carbon|null $left_at
 * @property Carbon|null $left_message_at
 * @property string|null $current_path
 * @property string|null $source
 * @property string|null $started_path
 * @property string|null $started_source
 * @property list<array{path: string, at: string}>|null $pages
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Conversation|null $conversation
 * @property-read Customer|null $customer
 */
#[Table(name: 'live_chat_sessions')]
final class LiveChatSession extends Model
{
    /** The conversation's thread id prefix: `lc:{public_id}`. */
    public const string THREAD_PREFIX = 'lc:';

    /** A visitor seen within this many seconds (and not gone) is online. */
    public const int ONLINE_SECONDS = 60;

    /** Idle longer than this, and the next activity starts a new visit. */
    public const int VISIT_GAP_MINUTES = 30;

    /** The token stops working this long after the last activity. */
    public const int LIFETIME_DAYS = 30;

    /** Pages kept for "Pages this visit". */
    public const int MAX_PAGES = 10;

    /** @var list<string> */
    protected $fillable = [
        'public_id', 'token_hash', 'conversation_id', 'locale', 'visitor_name', 'visitor_phone', 'customer_id', 'device',
        'visit_count', 'visit_started_at', 'last_seen_at', 'visitor_typing_until', 'shop_typing_until', 'left_at',
        'left_message_at', 'current_path', 'source', 'started_path', 'started_source', 'pages', 'expires_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['locale' => 'bn', 'visit_count' => 1];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'conversation_id' => 'integer',
            'customer_id' => 'integer',
            'visit_count' => 'integer',
            'visit_started_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'visitor_typing_until' => 'datetime',
            'shop_typing_until' => 'datetime',
            'left_at' => 'datetime',
            'left_message_at' => 'datetime',
            'pages' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** The live, unexpired session for a visitor token; null for an unknown, malformed or expired one. */
    public static function findByToken(?string $token): ?self
    {
        if ($token === null || preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token) !== 1) {
            return null;
        }

        return self::query()->where('token_hash', self::hashToken($token))->where('expires_at', '>', now())->first();
    }

    /** The session behind a `live_chat` thread id (`lc:{public_id}`). */
    public static function forThread(string $threadId): ?self
    {
        if (! str_starts_with($threadId, self::THREAD_PREFIX)) {
            return null;
        }

        return self::query()->where('public_id', substr($threadId, strlen(self::THREAD_PREFIX)))->first();
    }

    public function threadId(): string
    {
        return self::THREAD_PREFIX.$this->public_id;
    }

    public function isOnline(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->left_at === null && $this->last_seen_at !== null && $this->last_seen_at->isAfter($now->copy()->subSeconds(self::ONLINE_SECONDS));
    }

    public function isTyping(?Carbon $now = null): bool
    {
        return $this->visitor_typing_until !== null && $this->visitor_typing_until->isAfter($now ?? now());
    }

    public function shopTyping(?Carbon $now = null): bool
    {
        return $this->shop_typing_until !== null && $this->shop_typing_until->isAfter($now ?? now());
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
