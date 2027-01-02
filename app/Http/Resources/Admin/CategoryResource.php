<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Catalog\Models\Category;
use App\Http\Resources\ApiResource;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * A category in the admin. `depth` is 0 for a root. `position` is the index among
 * its siblings. `children` is present only in the `?tree=1` listing, where it holds
 * the same shape recursively. `is_active` is false once archived.
 *
 * @property Category $resource
 */
#[SchemaName('Category')]
final class CategoryResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $category = $this->resource;
        $depth = $category->getAttribute('depth');

        return [
            'id' => $category->id,
            /** @var int|null */
            'parent_id' => $category->parent_id,
            'name' => $category->name,
            /** @var string|null */
            'name_bn' => $category->name_bn,
            'slug' => $category->slug,
            /** @var string|null */
            'description' => $category->description,
            /** @var string|null */
            'description_bn' => $category->description_bn,
            /** @var string|null */
            'tagline' => $category->tagline,
            /** @var string|null */
            'tagline_bn' => $category->tagline_bn,
            /** @var string|null */
            'icon' => $category->icon,
            /** @var string|null */
            'image_url' => self::imageUrl($category),
            /** @var int|null */
            'image_media_id' => $category->image_media_id,
            'is_featured' => $category->is_featured,
            'show_in_menu' => $category->show_in_menu,
            'is_active' => $category->isActive(),
            'position' => $category->position,
            /**
             * Products in this category itself (not its subcategories), drafts and archived ones included.
             *
             * @var int
             */
            'products_count' => $category->products_count ?? $category->products()->count(),
            /** @var int */
            'depth' => is_numeric($depth) ? (int) $depth : Category::query()->treeAncestorsOf($category)->count(),
            /**
             * ISO 8601, UTC.
             *
             * @var string
             *
             * @format date-time
             */
            'created_at' => self::utcIso($category->created_at),
            /**
             * ISO 8601, UTC.
             *
             * @var string
             *
             * @format date-time
             */
            'updated_at' => self::utcIso($category->updated_at),
            /** @var list<Category> */
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }

    /**
     * The category's image: the picked Media Library image (a ~320 px rendition — the home tile
     * shows it at 94 px) or, without one, the legacy uploaded `image_path`. Eager-load `imageMedia`
     * on lists.
     */
    public static function imageUrl(Category $category): ?string
    {
        if ($category->image_media_id !== null) {
            $url = $category->imageMedia?->url(self::IMAGE_WIDTH);
            if ($url !== null) {
                return $url;
            }
        }

        return self::publicUrl($category->image_path);
    }

    /** Rendition width asked for the category image (2× the 128 px tile circle, rounded up). */
    private const int IMAGE_WIDTH = 320;

    public static function publicUrl(?string $path): ?string
    {
        return $path !== null ? Storage::disk('public')->url($path) : null;
    }

    private static function utcIso(?DateTimeInterface $at): string
    {
        return $at === null ? '' : DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\\TH:i:s\\Z');
    }
}
