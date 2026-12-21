<?php

declare(strict_types=1);

namespace App\Domain\Customer\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The one shared "Walk-in customer" row every POS sale without a phone is booked to (Pos'
 * PosCustomers). It is many anonymous counter buyers, not a person: its money belongs in revenue
 * totals, but it must never count as a customer — not in Top customers, segments, lifetime value,
 * cohorts, repeat purchase or new-vs-returning (audit FU-Q4). A walk-in buyer who gave a phone has
 * their own row and is a real customer.
 */
final class WalkInCustomer
{
    /** Not a real number: 010 is not a valid Bangladeshi mobile prefix (rule 30), so no person has it. */
    public const string PHONE = '+8801000000000';

    /** The walk-in row's id, or null while no counter sale has created it. */
    public static function id(): ?int
    {
        $id = DB::table('customers')->where('phone', self::PHONE)->value('id');

        return $id === null ? null : (int) $id;
    }

    /** A `customers` query without the walk-in row. */
    public static function excludeFromCustomers(Builder $query, string $table = 'customers'): Builder
    {
        return $query->where("{$table}.phone", '!=', self::PHONE);
    }

    /** A query keyed by a customer id column, without the walk-in's rows (rows with no customer stay). */
    public static function excludeFromOrders(Builder $query, string $column, ?int $walkInId = null): Builder
    {
        $walkInId ??= self::id();
        if ($walkInId === null) {
            return $query;
        }

        return $query->where(static fn (Builder $w): Builder => $w->whereNull($column)->orWhere($column, '!=', $walkInId));
    }
}
