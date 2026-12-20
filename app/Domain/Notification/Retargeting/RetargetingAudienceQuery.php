<?php

declare(strict_types=1);

namespace App\Domain\Notification\Retargeting;

use App\Domain\Cart\Models\Cart;
use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerChild;
use App\Domain\Notification\Contracts\CustomerSegmentScope;
use App\Domain\Notification\Enums\RetargetingAudience;
use App\Domain\Notification\Enums\RetargetingTiming;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Who is in a campaign's audience right now, before consent (B · 53 step 1). Every candidate
 * is a customer (the message is sent to the customer's own phone, re-read at send time) and a
 * `subject` — what the message is about — so the same customer is messaged at most once per
 * campaign for the same reason (UNIQUE in `retargeting_sends`):
 *
 *  - lapsed / VIP at risk: the RFM segment (Reporting's SQL through {@see CustomerSegmentScope}),
 *    narrowed by the filters. A trigger campaign waits `delay` days after the last order and is
 *    about that last order (`last_order:{Dhaka date}`); a dated campaign is `once`.
 *  - abandoned cart: open carts of a known customer, left `delay` hours ago and at most
 *    `cart_recovery.max_age_hours` old, that the cart reminder did NOT already message — one
 *    message per cart, ever (`cart:{id}`).
 *  - birthday: a child's birthday at most `delay` days away (`child:{id}:{year}`).
 *
 * Blocked customers are never candidates.
 *
 * The audience is read in keyset pages ({@see pages()}, audit A-5), so a run reaches everyone,
 * not just the first {@see LIMIT} by id; the date window and the sends already made are
 * narrowed in SQL first. {@see candidates()} (reach and stats) still stops at LIMIT.
 */
final readonly class RetargetingAudienceQuery
{
    /** The most candidates one count or one run looks at. */
    public const int LIMIT = 20000;

    public function __construct(private CustomerSegmentScope $segments) {}

    /** Rows read per page. */
    public const int PAGE = 1000;

    /**
     * The first {@see LIMIT} candidates (reach estimate, stats).
     *
     * @return list<array{customer: Customer, subject: string, cart_id: int|null}>
     */
    public function candidates(RetargetingCampaign $campaign, CarbonImmutable $now): array
    {
        $out = [];
        foreach ($this->pages($campaign, $now) as $page) {
            foreach ($page as $candidate) {
                $out[] = $candidate;
                if (count($out) >= self::LIMIT) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /**
     * The whole audience, one keyset page at a time (by customer, cart or child id).
     *
     * @return Generator<int, list<array{customer: Customer, subject: string, cart_id: int|null}>>
     */
    public function pages(RetargetingCampaign $campaign, CarbonImmutable $now, int $size = self::PAGE): Generator
    {
        $after = 0;
        do {
            [$page, $last, $read] = match ($campaign->audience) {
                RetargetingAudience::Lapsed, RetargetingAudience::VipAtRisk => $this->segment($campaign, $now, $after, $size),
                RetargetingAudience::AbandonedCart => $this->carts($campaign, $now, $after, $size),
                RetargetingAudience::Birthday => $this->birthdays($campaign, $now, $after, $size),
                default => [[], 0, 0],
            };
            if ($page !== []) {
                yield $page;
            }
            $after = $last;
        } while ($read === $size);
    }

    /** Everyone in the segment (lapsed / VIP at risk), before the filters and the delay. */
    public function segmentSize(RetargetingAudience $audience): int
    {
        return $this->segmentQuery($audience)->count();
    }

    /** @return Builder<Customer> */
    private function segmentQuery(RetargetingAudience $audience): Builder
    {
        $query = Customer::query()->where('customers.status', '!=', CustomerStatus::Blocked->value);
        $base = $query->getQuery();
        if ($audience === RetargetingAudience::Lapsed) {
            $this->segments->whereSegment($base, 'lapsed');
        } else {
            $this->segments->whereSegment($base, 'at_risk');
            $this->segments->whereLifetimeValueAtLeast($base, $this->segments->vipMinimum());
        }

        return $query;
    }

    /** @return array{0: list<array{customer: Customer, subject: string, cart_id: int|null}>, 1: int, 2: int} page, last id, rows read */
    private function segment(RetargetingCampaign $campaign, CarbonImmutable $now, int $after, int $size): array
    {
        $query = $this->segmentQuery($campaign->audience)->whereNotNull('customers.last_order_at');

        if ($campaign->timing === RetargetingTiming::Trigger) {
            $query->where('customers.last_order_at', '<=', self::utc($now->subDays(max(1, (int) $campaign->delay))));
        }

        $window = self::lastOrderWindow((string) ($campaign->filter('last_order') ?? 'any'));
        if ($window !== null) {
            [$newest, $oldest] = $window;
            $query->where('customers.last_order_at', '<=', self::utc($now->subDays($newest)));
            if ($oldest !== null) {
                $query->where('customers.last_order_at', '>', self::utc($now->subDays($oldest)));
            }
        }

        $minimum = $campaign->filter('min_lifetime_value');
        if (is_string($minimum) && $minimum !== '') {
            $this->segments->whereLifetimeValueAtLeast($query->getQuery(), $minimum);
        }

        $district = $campaign->filter('district_id');
        if (is_int($district) && $district > 0) {
            $query->where(static function (Builder $q) use ($district): void {
                $q->whereExists(static fn (QueryBuilder $o) => $o->from('orders')->whereColumn('orders.customer_id', 'customers.id')->where('orders.shipping_district_id', $district))
                    ->orWhereExists(static fn (QueryBuilder $a) => $a->from('addresses')->whereColumn('addresses.customer_id', 'customers.id')->where('addresses.district_id', $district));
            });
        }

        $once = $campaign->timing === RetargetingTiming::Once;

        // A `once` campaign messages a customer once: skip those it already did, in SQL. A trigger
        // campaign's subject is the Dhaka day of the last order, which SQL cannot form portably;
        // the caller checks it exactly, page by page.
        if ($once) {
            $query->whereNotExists(static fn (QueryBuilder $q) => $q->selectRaw('1')->from('retargeting_sends')
                ->where('retargeting_sends.campaign_id', $campaign->id)
                ->whereColumn('retargeting_sends.customer_id', 'customers.id')
                ->where('retargeting_sends.subject', 'once'));
        }

        $rows = $query->where('customers.id', '>', $after)->orderBy('customers.id')->limit($size)->get(['customers.*']);

        return [
            $rows->map(static fn (Customer $c): array => [
                'customer' => $c,
                'subject' => $once || $c->last_order_at === null ? 'once' : 'last_order:'.DhakaDate::dayOf($c->last_order_at),
                'cart_id' => null,
            ])->values()->all(),
            (int) ($rows->last()->id ?? $after),
            $rows->count(),
        ];
    }

    /** @return array{0: list<array{customer: Customer, subject: string, cart_id: int|null}>, 1: int, 2: int} page, last id, rows read */
    private function carts(RetargetingCampaign $campaign, CarbonImmutable $now, int $after, int $size): array
    {
        $idleSince = $now->subHours(max(1, (int) $campaign->delay));
        $oldest = $now->subHours(max(1, (int) config('cart_recovery.max_age_hours', 48)));

        $carts = Cart::query()
            ->whereNull('converted_at')
            ->whereNull('merged_into_cart_id')
            ->where('expires_at', '>', self::utc($now))
            ->where('item_count', '>', 0)
            ->whereNotNull('customer_id')
            ->where('updated_at', '>', self::utc($oldest))
            ->where('updated_at', '<=', self::utc($idleSince))
            // One message per cart, ever: a cart the cart reminder already messaged is not retargeted.
            ->whereNotExists(static fn (QueryBuilder $q) => $q->selectRaw('1')->from('cart_recoveries')
                ->whereColumn('cart_recoveries.cart_id', 'carts.id')->where('cart_recoveries.status', 'messaged'))
            // Nor a cart this campaign already messaged.
            ->whereNotExists(static fn (QueryBuilder $q) => $q->selectRaw('1')->from('retargeting_sends')
                ->where('retargeting_sends.campaign_id', $campaign->id)->whereColumn('retargeting_sends.cart_id', 'carts.id'))
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit($size)
            ->get(['id', 'customer_id']);

        $customers = Customer::query()->whereIn('id', $carts->pluck('customer_id')->filter()->unique()->all())
            ->where('status', '!=', CustomerStatus::Blocked->value)->get()->keyBy('id');

        $out = [];
        foreach ($carts as $cart) {
            $customer = $customers->get((int) $cart->customer_id);
            if ($customer instanceof Customer) {
                $out[] = ['customer' => $customer, 'subject' => 'cart:'.$cart->id, 'cart_id' => $cart->id];
            }
        }

        return [$out, (int) ($carts->last()->id ?? $after), $carts->count()];
    }

    /** @return array{0: list<array{customer: Customer, subject: string, cart_id: int|null}>, 1: int, 2: int} page, last id, rows read */
    private function birthdays(RetargetingCampaign $campaign, CarbonImmutable $now, int $after, int $size): array
    {
        $today = DhakaDate::local($now)->startOfDay();
        $lead = max(1, (int) $campaign->delay);
        $children = CustomerChild::query()->birthdayWithin($today, $lead)
            ->where('id', '>', $after)->orderBy('id')->limit($size)->get();
        $customers = Customer::query()->whereIn('id', $children->pluck('customer_id')->unique()->all())
            ->where('status', '!=', CustomerStatus::Blocked->value)->get()->keyBy('id');

        $out = [];
        foreach ($children as $child) {
            $customer = $customers->get($child->customer_id);
            if (! $customer instanceof Customer) {
                continue;
            }
            $birthday = $child->nextBirthday($today);
            if ((int) round($today->diffInDays($birthday)) > $lead) {
                continue;
            }
            $out[] = ['customer' => $customer, 'subject' => 'child:'.$child->id.':'.$birthday->year, 'cart_id' => null];
        }

        return [$out, (int) ($children->last()->id ?? $after), $children->count()];
    }

    /**
     * `last_order` filter → [newest days ago, oldest days ago | null]. Null = no filter.
     *
     * @return array{0: int, 1: int|null}|null
     */
    public static function lastOrderWindow(string $value): ?array
    {
        return match ($value) {
            '90_180' => [90, 180],
            '180_365' => [180, 365],
            '365_plus' => [365, null],
            default => null,
        };
    }

    /** @return list<string> */
    public static function lastOrderValues(): array
    {
        return ['any', '90_180', '180_365', '365_plus'];
    }

    private static function utc(CarbonImmutable $at): string
    {
        return $at->utc()->format('Y-m-d H:i:s');
    }
}
