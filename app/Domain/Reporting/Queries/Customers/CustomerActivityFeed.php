<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries\Customers;

use App\Domain\Customer\Models\CustomerNote;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Ordering\Enums\OrderEventType;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderEvent;
use App\Domain\Ordering\Models\OrderReturn;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One customer's activity on one line (Figma B · 55 Activity 704:60410): orders placed,
 * delivered and cancelled, returns, refunds paid, staff notes and Inbox conversations —
 * summaries only, newest first. Read-only; it writes nothing.
 *
 * Every source is read from its own table and the streams are merged here (a k-way merge),
 * so the cursor is a position in the merged order: (occurred_at DESC, source rank DESC,
 * row id DESC). Each source fetches at most `$perPage + 1` rows past the cursor, which is
 * enough to fill the page and know whether another follows.
 *
 * Money is the server's: an order's `grand_total` and a paid refund's recorded amount
 * (rule 1). Inbox conversations are included only for a viewer who may read the Inbox;
 * a conversation contributes its latest message preview, never the thread.
 *
 * @phpstan-type Cursor array{at: CarbonImmutable, rank: int, id: int}
 */
final readonly class CustomerActivityFeed
{
    /** The allowlisted `filter[type]` values (rule 16). */
    public const array GROUPS = ['orders', 'messages', 'returns', 'notes'];

    /** Tie-break between sources sharing a timestamp: the higher rank sorts first. */
    private const array RANK = [
        'order_placed' => 1,
        'order_delivered' => 2,
        'order_cancelled' => 3,
        'return' => 4,
        'refund' => 5,
        'note' => 6,
        'conversation' => 7,
    ];

    private const array GROUP_OF = [
        'order_placed' => 'orders',
        'order_delivered' => 'orders',
        'order_cancelled' => 'orders',
        'return' => 'returns',
        'refund' => 'returns',
        'note' => 'notes',
        'conversation' => 'messages',
    ];

    private const int PREVIEW = 160;

    /**
     * @return array{events: list<array<string, mixed>>, next_cursor: string|null}
     *
     * @throws InvalidArgumentException a cursor that is not one this feed issued
     */
    public function page(int $customerId, ?string $group, ?string $cursor, int $perPage, bool $withConversations): array
    {
        $after = $cursor === null ? null : self::decode($cursor);
        $limit = $perPage + 1;
        $rows = [];

        foreach (array_keys(self::RANK) as $type) {
            if ($group !== null && self::GROUP_OF[$type] !== $group) {
                continue;
            }
            if ($type === 'conversation' && ! $withConversations) {
                continue;
            }
            array_push($rows, ...$this->fetch($type, $customerId, $after, $limit));
        }

        usort($rows, static fn (array $a, array $b): int => [$b['at']->getTimestamp(), self::RANK[$b['type']], $b['id']] <=> [$a['at']->getTimestamp(), self::RANK[$a['type']], $a['id']]);

        $hasMore = count($rows) > $perPage;
        $rows = array_slice($rows, 0, $perPage);
        $last = $rows === [] ? null : $rows[array_key_last($rows)];

        return [
            'events' => $this->present($rows),
            'next_cursor' => $hasMore && $last !== null ? self::encode($last['at'], self::RANK[$last['type']], $last['id']) : null,
        ];
    }

    /**
     * @param  key-of<self::RANK>  $type
     * @param  Cursor|null  $after
     * @return list<array<string, mixed>>
     */
    private function fetch(string $type, int $customerId, ?array $after, int $limit): array
    {
        return match ($type) {
            'order_placed' => $this->orders($customerId, 'created_at', $type, $after, $limit),
            'order_delivered' => $this->orders($customerId, 'delivered_at', $type, $after, $limit),
            'order_cancelled' => $this->orders($customerId, 'cancelled_at', $type, $after, $limit),
            'return' => $this->returns($customerId, $after, $limit),
            'refund' => $this->refunds($customerId, $after, $limit),
            'note' => $this->notes($customerId, $after, $limit),
            'conversation' => $this->conversations($customerId, $after, $limit),
        };
    }

    /**
     * @param  Cursor|null  $after
     * @return list<array<string, mixed>>
     */
    private function orders(int $customerId, string $column, string $type, ?array $after, int $limit): array
    {
        $query = Order::query()->where('customer_id', $customerId)->whereNotNull($column)->withCount('items');
        $this->slice($query, $column, 'id', $type, $after, $limit);

        return $query->get()->map(static fn (Order $o): array => [
            'type' => $type,
            'id' => $o->id,
            'at' => self::at($o->getAttribute($column)),
            'order' => ['id' => $o->id, 'number' => $o->number],
            'amount' => $o->grand_total->toDecimal(),
            'items_count' => $type === 'order_placed' ? (int) $o->getAttribute('items_count') : null,
            'source' => $type === 'order_placed' ? $o->source->value : null,
            'payment_method' => $o->payment_method,
            'status' => null,
            'reason' => $type === 'order_cancelled' ? $o->cancel_reason?->value : null,
            'reference' => null,
        ])->values()->all();
    }

    /**
     * @param  Cursor|null  $after
     * @return list<array<string, mixed>>
     */
    private function returns(int $customerId, ?array $after, int $limit): array
    {
        $query = OrderReturn::query()
            ->whereIn('order_id', Order::query()->select('id')->where('customer_id', $customerId))
            ->with('order:id,number');
        $this->slice($query, 'created_at', 'id', 'return', $after, $limit);

        return $query->get()->map(static fn (OrderReturn $r): array => [
            'type' => 'return',
            'id' => $r->id,
            'at' => self::at($r->created_at),
            'order' => ['id' => $r->order->id, 'number' => $r->order->number],
            'status' => $r->status->value,
            'reason' => $r->reason->value,
            'reference' => $r->number,
        ])->values()->all();
    }

    /**
     * A paid refund, from the order timeline (`refund_paid`, meta: refund_id, amount, method).
     *
     * @param  Cursor|null  $after
     * @return list<array<string, mixed>>
     */
    private function refunds(int $customerId, ?array $after, int $limit): array
    {
        $query = OrderEvent::query()
            ->where('type', OrderEventType::RefundPaid->value)
            ->whereIn('order_id', Order::query()->select('id')->where('customer_id', $customerId))
            ->with('order:id,number');
        $this->slice($query, 'created_at', 'id', 'refund', $after, $limit);
        $events = $query->get();

        $refundIds = $events->map(static fn (OrderEvent $e): mixed => $e->meta['refund_id'] ?? null)->filter(static fn (mixed $id): bool => is_int($id))->values()->all();
        /** @var array<int, string> $rma */
        $rma = $refundIds === [] ? [] : OrderReturn::query()->whereIn('refund_id', $refundIds)->pluck('number', 'refund_id')->all();

        return $events->map(static function (OrderEvent $e) use ($rma): array {
            $meta = $e->meta ?? [];
            $refundId = is_int($meta['refund_id'] ?? null) ? $meta['refund_id'] : null;

            return [
                'type' => 'refund',
                'id' => $e->id,
                'at' => self::at($e->created_at),
                'order' => ['id' => $e->order->id, 'number' => $e->order->number],
                'amount' => is_string($meta['amount'] ?? null) ? $meta['amount'] : null,
                'payment_method' => is_string($meta['method'] ?? null) ? $meta['method'] : null,
                'reference' => $refundId !== null ? ($rma[$refundId] ?? null) : null,
                'actor_id' => $e->user_id,
            ];
        })->values()->all();
    }

    /**
     * @param  Cursor|null  $after
     * @return list<array<string, mixed>>
     */
    private function notes(int $customerId, ?array $after, int $limit): array
    {
        $query = CustomerNote::query()->where('customer_id', $customerId);
        $this->slice($query, 'created_at', 'id', 'note', $after, $limit);

        return $query->get()->map(static fn (CustomerNote $n): array => [
            'type' => 'note',
            'id' => $n->id,
            'at' => self::at($n->created_at),
            'body' => Str::limit($n->body, self::PREVIEW),
            'pinned' => $n->is_pinned,
            'actor_id' => $n->user_id,
        ])->values()->all();
    }

    /**
     * @param  Cursor|null  $after
     * @return list<array<string, mixed>>
     */
    private function conversations(int $customerId, ?array $after, int $limit): array
    {
        $query = Conversation::query()->where('customer_id', $customerId)->whereNotNull('last_message_at');
        $this->slice($query, 'last_message_at', 'id', 'conversation', $after, $limit);

        return $query->get()->map(static fn (Conversation $c): array => [
            'type' => 'conversation',
            'id' => $c->id,
            'at' => self::at($c->last_message_at),
            'conversation_id' => $c->id,
            'channel' => $c->channel->value,
            'status' => $c->status->value,
            'body' => $c->last_message_preview === null ? null : Str::limit($c->last_message_preview, self::PREVIEW),
            'direction' => $c->last_message_direction,
        ])->values()->all();
    }

    /**
     * Rows of one source strictly after the cursor in the merged order, newest first.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  Cursor|null  $after
     */
    private function slice(Builder $query, string $at, string $id, string $type, ?array $after, int $limit): void
    {
        $table = $query->getModel()->getTable();
        $atCol = "{$table}.{$at}";
        $idCol = "{$table}.{$id}";

        if ($after !== null) {
            $rank = self::RANK[$type];
            $when = Carbon::instance($after['at'])->utc();
            if ($rank < $after['rank']) {
                $query->where($atCol, '<=', $when);
            } elseif ($rank > $after['rank']) {
                $query->where($atCol, '<', $when);
            } else {
                $query->where(static fn (Builder $q) => $q->where($atCol, '<', $when)
                    ->orWhere(static fn (Builder $q) => $q->where($atCol, '=', $when)->where($idCol, '<', $after['id'])));
            }
        }

        $query->orderByDesc($atCol)->orderByDesc($idCol)->limit($limit);
    }

    /**
     * The public shape of each event (CustomerActivityEventResource documents it).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $actorIds = array_values(array_unique(array_filter(array_map(static fn (array $r): mixed => $r['actor_id'] ?? null, $rows), 'is_int')));
        /** @var array<int, string> $names */
        $names = $actorIds === [] ? [] : User::query()->whereIn('id', $actorIds)->pluck('name', 'id')->all();

        return array_map(static function (array $r) use ($names): array {
            $actor = $r['actor_id'] ?? null;

            return [
                'key' => $r['type'].':'.$r['id'],
                'type' => $r['type'],
                'group' => self::GROUP_OF[$r['type']],
                'occurred_at' => $r['at']->toIso8601String(),
                'order' => $r['order'] ?? null,
                'amount' => $r['amount'] ?? null,
                'items_count' => $r['items_count'] ?? null,
                'source' => $r['source'] ?? null,
                'payment_method' => $r['payment_method'] ?? null,
                'status' => $r['status'] ?? null,
                'reason' => $r['reason'] ?? null,
                'reference' => $r['reference'] ?? null,
                'body' => $r['body'] ?? null,
                'pinned' => $r['pinned'] ?? null,
                'conversation_id' => $r['conversation_id'] ?? null,
                'channel' => $r['channel'] ?? null,
                'direction' => $r['direction'] ?? null,
                'actor' => is_int($actor) ? ($names[$actor] ?? null) : null,
            ];
        }, $rows);
    }

    private static function at(mixed $value): CarbonImmutable
    {
        return $value instanceof DateTimeInterface ? CarbonImmutable::instance($value)->utc() : CarbonImmutable::parse((string) $value)->utc();
    }

    private static function encode(CarbonImmutable $at, int $rank, int $id): string
    {
        return rtrim(strtr(base64_encode((string) json_encode([$at->utc()->format('Y-m-d H:i:s'), $rank, $id])), '+/', '-_'), '=');
    }

    /**
     * @return Cursor
     *
     * @throws InvalidArgumentException
     */
    private static function decode(string $cursor): array
    {
        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $parts = $json === false ? null : json_decode($json, true);
        if (! is_array($parts) || count($parts) !== 3 || ! is_string($parts[0]) || ! is_int($parts[1]) || ! is_int($parts[2])
            || ! in_array($parts[1], self::RANK, true) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $parts[0]) !== 1) {
            throw new InvalidArgumentException('cursor must be the opaque string from meta.next_cursor.');
        }

        return ['at' => CarbonImmutable::createFromFormat('Y-m-d H:i:s', $parts[0], 'UTC') ?: throw new InvalidArgumentException('cursor is invalid.'), 'rank' => $parts[1], 'id' => $parts[2]];
    }
}
