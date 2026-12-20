<?php

declare(strict_types=1);

namespace App\Support\Retention;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a table's rows older than a cutoff, a thousand ids at a time (audit A-4/D-18), so a
 * nightly prune never holds a long lock or a large undo log. Each chunk is its own statement.
 */
final class ChunkedDelete
{
    public const int CHUNK = 1000;

    /** @return int rows deleted */
    public static function olderThan(string $table, string $column, DateTimeInterface $cutoff): int
    {
        $total = 0;
        do {
            $ids = DB::table($table)->where($column, '<', $cutoff)->orderBy('id')->limit(self::CHUNK)->pluck('id')->all();
            if ($ids !== []) {
                $total += DB::table($table)->whereIn('id', $ids)->delete();
            }
        } while (count($ids) === self::CHUNK);

        return $total;
    }
}
