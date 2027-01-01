<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Media\Contracts\MediaUsageProvider;
use App\Domain\Catalog\Media\DTOs\MediaUsage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Product videos as media usages (`products.video_media_id`): the library refuses to delete one in use. */
final class ProductVideoMediaUsages implements MediaUsageProvider
{
    public function referencing(): Builder
    {
        return DB::table('products')->select(DB::raw(1))->whereColumn('products.video_media_id', 'media.id');
    }

    public function subjectMatching(string $like): Builder
    {
        return $this->referencing()->where(static function (Builder $q) use ($like): void {
            $q->where('products.name', 'like', $like)->orWhere('products.name_bn', 'like', $like);
        });
    }

    public function usagesFor(array $mediaIds): array
    {
        $rows = DB::table('products')
            ->whereIn('video_media_id', $mediaIds)
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'video_media_id', 'name', 'name_bn']);

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->video_media_id][] = new MediaUsage(
                type: 'product_video',
                subjectType: 'product',
                subjectId: (int) $row->id,
                title: (string) $row->name,
                titleBn: is_string($row->name_bn) && $row->name_bn !== '' ? $row->name_bn : null,
                adminPath: '/admin/products/'.(int) $row->id,
            );
        }

        return $out;
    }
}
