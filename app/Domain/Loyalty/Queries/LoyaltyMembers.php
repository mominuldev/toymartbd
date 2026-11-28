<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Queries;

use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Services\SpendWindow;
use App\Support\DhakaDate;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Loyalty members (Figma B · 49 "Top members", the Members tab): every customer with a points
 * account, with their 12-month delivered spend (the tier basis, Dhaka dates) computed in SQL.
 * Read-only.
 */
final class LoyaltyMembers
{
    public const array SORTS = ['spend', 'points', 'last_order'];

    /**
     * @param  array{search?: string|null, tier?: string|null}  $filters
     * @return LengthAwarePaginator<int, LoyaltyAccount>
     */
    public static function paginate(LoyaltyProgram $program, array $filters, string $sort, int $perPage, int $page): LengthAwarePaginator
    {
        return self::query($program, $filters, $sort)->paginate($perPage, ['*'], 'page', $page);
    }

    /** @return list<LoyaltyAccount> */
    public static function top(LoyaltyProgram $program, int $limit): array
    {
        return array_values(self::query($program, [], '-spend')->limit($limit)->get()->all());
    }

    /**
     * @param  array{search?: string|null, tier?: string|null}  $filters
     * @return Builder<LoyaltyAccount>
     */
    private static function query(LoyaltyProgram $program, array $filters, string $sort): Builder
    {
        $today = DhakaDate::today();
        $spend = LoyaltyTransaction::query()->toBase()
            ->whereBetween('occurred_on', [SpendWindow::from($today), $today])
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(basis_amount) as spend');

        $query = LoyaltyAccount::query()
            ->join('customers', 'customers.id', '=', 'loyalty_accounts.customer_id')
            ->leftJoinSub($spend, 'window_spend', 'window_spend.customer_id', '=', 'loyalty_accounts.customer_id')
            ->select('loyalty_accounts.*', 'customers.last_order_at as customer_last_order_at')
            ->selectRaw('COALESCE(window_spend.spend, 0) as spend_12m')
            ->with('customer');

        $search = $filters['search'] ?? null;
        if ($search !== null && $search !== '') {
            $digits = preg_replace('/\D+/', '', $search) ?? '';
            $query->where(static function (Builder $w) use ($search, $digits): void {
                $w->where('customers.name', 'like', '%'.addcslashes($search, '%_\\').'%');
                if (strlen($digits) >= 4) {
                    $w->orWhere('customers.phone', 'like', '%'.$digits.'%');
                }
            });
        }

        $tierCode = $filters['tier'] ?? null;
        if ($tierCode !== null) {
            foreach ($program->tiers as $i => $tier) {
                if ($tier->code !== $tierCode) {
                    continue;
                }
                $query->whereRaw('COALESCE(window_spend.spend, 0) >= CAST(? AS DECIMAL(14,2))', [$tier->threshold->toDecimal()]);
                $next = $program->tiers[$i + 1] ?? null;
                if ($next !== null) {
                    $query->whereRaw('COALESCE(window_spend.spend, 0) < CAST(? AS DECIMAL(14,2))', [$next->threshold->toDecimal()]);
                }
            }
        }

        $desc = str_starts_with($sort, '-');
        $direction = $desc ? 'desc' : 'asc';
        match (ltrim($sort, '-')) {
            'points' => $query->orderBy('loyalty_accounts.points_balance', $direction),
            'last_order' => $query->orderBy('customers.last_order_at', $direction),
            default => $query->orderByRaw('COALESCE(window_spend.spend, 0) '.$direction),
        };

        return $query->orderBy('loyalty_accounts.customer_id');
    }
}
