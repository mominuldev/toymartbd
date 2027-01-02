<?php

declare(strict_types=1);

use App\Domain\Catalog\Enums\ImageProcessingStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Enums\RelationType;
use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductRelation;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\ImagePipeline;
use App\Domain\Catalog\Services\MediaUrls;
use Database\Seeders\BrandDemoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * P3-DAT-04 — the demo catalog: `migrate:fresh --seed` produces the approved design's
 * catalogue (docs/_design/03-storefront-spec.md PART C), with its Figma photos when enabled.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
});

it('succeeds as a real `migrate:fresh --seed` on a throwaway SQLite file', function (): void {
    // A separate process: migrate:fresh cannot run inside RefreshDatabase's transaction.
    $file = tempnam(sys_get_temp_dir(), 'toymart-seed');

    try {
        $result = Process::path(base_path())
            ->env(['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file, 'DB_URL' => '', 'QUEUE_CONNECTION' => 'sync', 'STOREFRONT_URL' => ''])
            ->timeout(120)
            ->run([PHP_BINARY, 'artisan', 'migrate:fresh', '--seed', '--force', '--no-interaction']);

        expect($result->exitCode())->toBe(0, $result->errorOutput().$result->output());

        config(['database.connections.demo_seed' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
        $db = DB::connection('demo_seed');

        expect($db->table('products')->count())->toBe(26)
            ->and($db->table('product_variants')->count())->toBe(40)
            ->and($db->table('product_variants')->where('is_default', true)->count())->toBe(26)
            ->and($db->table('product_images')->count())->toBe(0); // DEMO_SEED_IMAGES unset → off outside local
    } finally {
        DB::purge('demo_seed');
        @unlink($file);
    }
})->group('slow')->skip(fn (): bool => app()->configurationIsCached(), 'A cached config would ignore the throwaway DB env and hit the dev database.');

it('seeds the PART C catalogue through DatabaseSeeder', function (): void {
    Queue::fake();

    $this->seed(DatabaseSeeder::class);

    $products = Product::query()->published()->with(['variants', 'images', 'categories', 'brand'])->get();

    // The owner's own products have no invented rating, and a brand only when the box names one.
    $designed = $products->whereNotIn('slug', DemoCatalogSeeder::OWNER_PRODUCTS);

    expect($products)->toHaveCount(26)
        ->and($products->every(fn (Product $p): bool => $p->name_bn !== null && $p->categories->contains('id', $p->primary_category_id)))->toBeTrue()
        ->and($products->every(fn (Product $p): bool => $p->variants->where('is_default', true)->count() === 1))->toBeTrue()
        ->and($products->every(fn (Product $p): bool => $p->age_min_months !== null && $p->age_min_months <= $p->age_max_months))->toBeTrue()
        ->and($designed->every(fn (Product $p): bool => $p->brand !== null && $p->rating_avg !== null && $p->rating_count > 0))->toBeTrue()
        ->and($products->where('type', ProductType::Variable)->pluck('slug')->sort()->values()->all())->toBe([
            'crayola-washable-super-tips-20-markers', 'hot-wheels-10-car-gift-pack', 'intex-dinosaur-inflatable-kids-pool',
            'lego-classic-creative-bricks-484', 'little-tikes-first-slide',
            'magnetic-lacing-and-fishing-box-toy-set',
        ])
        ->and(ProductImage::query()->count())->toBe(0) // images are off outside `local` unless DEMO_SEED_IMAGES says so
        ->and(ProductRelation::query()->count())->toBe(24)
        ->and(Queue::pushedJobs())->toBe([]);

    // Every default variant carries the spec SKU, price and compare-at (C1).
    foreach (DemoCatalogSeeder::PRODUCTS as $slug => $spec) {
        $default = $products->firstWhere('slug', $slug)?->variants->firstWhere('is_default', true);

        expect($default?->sku)->toBe($spec['sku'])
            ->and($default?->price->toDecimal())->toBe($spec['price'])
            ->and($default?->compare_at_price?->toDecimal())->toBe($spec['compare_at'] ?? null);
    }

    $lego = $products->firstWhere('slug', 'lego-classic-creative-bricks-484');
    expect($lego?->name)->toBe('LEGO Classic Creative Bricks 484 pcs')
        ->and((float) $lego?->rating_avg)->toBe(4.7) // DECIMAL(3,2): SQLite reads it back as a float
        ->and($lego?->rating_count)->toBe(42)
        ->and($lego?->variants)->toHaveCount(6)
        ->and($lego?->variants->firstWhere('is_default', true)?->name)->toBe('484 pcs / Box')
        ->and($lego?->variants->firstWhere('name', '90 pcs / Tub')?->price->toDecimal())->toBe('1450.00')
        ->and($lego?->variants->firstWhere('name', '90 pcs / Tub')?->sku)->toStartWith('TM-');

    // C1.1: the bestsellers are the featured eight, in rank order under the `featured` sort.
    $featured = Product::query()->where('is_featured', true)->orderByDesc('published_at')->orderByDesc('id')->pluck('slug')->all();
    expect($featured)->toBe([
        'hot-wheels-10-car-gift-pack', 'lego-classic-creative-bricks-484', 'play-doh-rainbow-starter-10-pack',
        'fisher-price-smart-stages-puppy', 'crayola-washable-super-tips-20-markers', 'mideer-wooden-shape-sorting-puzzle',
        'hape-pound-tap-bench-xylophone', 'rubiks-cube-3x3-original',
    ]);

    // Every upsell costs more than its source (rule 25c), on the default and the cheapest variant.
    $upsells = ProductRelation::query()->where('type', RelationType::Upsell->value)->with(['product.variants', 'product.defaultVariant', 'relatedProduct.variants', 'relatedProduct.defaultVariant'])->get();
    expect($upsells)->toHaveCount(8);
    foreach ($upsells as $upsell) {
        $cheapest = static fn (Product $p) => $p->variants->sortBy(fn ($v) => (float) $v->price->toDecimal())->first()->price;
        expect($upsell->relatedProduct->defaultVariant?->price->greaterThan($upsell->product->defaultVariant->price))->toBeTrue()
            ->and($cheapest($upsell->relatedProduct)->greaterThan($cheapest($upsell->product)))->toBeTrue();
    }
});

it('seeds the owner\'s own products with their own description in both languages, the brand on the box if any, and no rating', function (string $slug, array $categories, ?string $brand = null): void {
    $this->seed(DemoCatalogSeeder::class);

    $product = Product::query()->where('slug', $slug)->with(['categories', 'brand'])->sole();
    $spec = DemoCatalogSeeder::PRODUCTS[$slug];

    // Stored as written: the description sanitiser has nothing to remove.
    expect($product->description)->toBe($spec['description'])
        ->and($product->description_bn)->toBe($spec['description_bn'])
        ->and($product->brand?->slug)->toBe($brand)
        ->and((int) $product->rating_count)->toBe(0)
        ->and($product->categories->pluck('slug')->all())->toEqualCanonicalizing($categories);
})->with([
    'Animal Shaped Tower' => ['animal-shaped-tower-wooden-stacking-toy', ['wooden-blocks', 'building-blocks']],
    'Education Board' => ['education-board-whiteboard-blackboard', ['science-learning', 'art-craft']],
    'Geometric Four-Column Set' => ['geometric-four-column-set-wooden-shape-sorter', ['wooden-puzzles', 'puzzles-games']],
    'Magnetic Lacing and Fishing Box' => ['magnetic-lacing-and-fishing-box-toy-set', ['puzzles-games']],
    'Mini Projector Flashlight' => ['mini-projector-flashlight-3-picture-discs', ['science-learning']],
    'Nine Hole Shape Cage' => ['nine-hole-shape-cage-wooden-shape-sorter', ['wooden-puzzles', 'puzzles-games']],
    'Zayan Intelligence Book' => ['zayan-intelligence-book-magic-water-book', ['science-learning'], 'zayan'],
    'Zayan Learning Combo' => ['zayan-learning-combo-book-lcd-tablet-projector', ['science-learning', 'art-craft'], 'zayan'],
    'LittleStar Smart Learning Cards' => ['littlestar-smart-learning-cards-talking-flash-cards', ['flash-cards', 'science-learning'], 'littlestar'],
    'YJ Toys Concept Racing Car' => ['yj-toys-concept-racing-car-musical-light-up-gears', ['cars-rc'], 'yj-toys'],
]);

it('says the Concept Racing Car has its rechargeable battery installed and charges by Type-C, in both languages', function (): void {
    $this->seed(DemoCatalogSeeder::class);

    $car = Product::query()->where('slug', 'yj-toys-concept-racing-car-musical-light-up-gears')->sole();

    expect($car->short_description)->toContain('already installed')->toContain('Type-C')
        ->and($car->short_description_bn)->toContain('লাগানোই আছে')->toContain('Type-C')
        ->and($car->description)->toContain('Type-C')->not->toContain('AA batter')
        ->and($car->description_bn)->toContain('Type-C')->not->toContain('AA ব্যাটারি')
        ->and($car->safety_note)->toContain('adult')
        ->and($car->safety_note_bn)->toContain('বড়রা');
});

it('warns about the magnets in the Education Board tiles, in both languages', function (): void {
    $this->seed(DemoCatalogSeeder::class);

    $board = Product::query()->where('slug', 'education-board-whiteboard-blackboard')->sole();

    expect($board->safety_note)->toContain('magnets')
        ->and($board->safety_note_bn)->toContain('চুম্বক')
        ->and($board->description)->toContain('Bangla consonant')
        ->and($board->description_bn)->toContain('ব্যঞ্জনবর্ণ');
});

it('records the warranty printed on the LittleStar box, and none on products that state none', function (): void {
    $this->seed(DemoCatalogSeeder::class);

    expect(Product::query()->whereNotNull('warranty_months')->pluck('warranty_months', 'slug')->all())
        ->toBe(['littlestar-smart-learning-cards-talking-flash-cards' => 12]);
});

it('sells the Magnetic Lacing and Fishing Box one theme at a time, with a magnet and cord warning', function (): void {
    $this->seed(DemoCatalogSeeder::class);

    $box = Product::query()->where('slug', 'magnetic-lacing-and-fishing-box-toy-set')->with('variants')->sole();

    expect($box->variants->pluck('name')->all())->toBe(['Sea Animals', 'Vegetables', 'Food'])
        ->and($box->variants->firstWhere('is_default', true)?->name)->toBe('Sea Animals')
        ->and($box->safety_note)->toContain('magnet')->toContain('cord')
        ->and($box->safety_note_bn)->toContain('চুম্বক')->toContain('দড়ি');
});

it('adds the brands a database lacks without touching edited ones', function (): void {
    $this->seed(BrandDemoSeeder::class);
    Brand::query()->where('slug', 'zayan')->delete();
    Brand::query()->where('slug', 'lego')->update(['description' => 'Edited in admin.']);

    $this->seed(DemoCatalogSeeder::class);

    expect(Brand::query()->where('slug', 'zayan')->exists())->toBeTrue()
        ->and(Brand::query()->where('slug', 'lego')->value('description'))->toBe('Edited in admin.');
});

it('is idempotent', function (): void {
    $this->seed(DemoCatalogSeeder::class);
    $this->seed(DemoCatalogSeeder::class);

    expect(Product::query()->count())->toBe(26)
        ->and(ProductVariant::query()->count())->toBe(20 + 6 + 3 + 3 + 2 + 3 + 3)
        ->and(ProductImage::query()->count())->toBe(0)
        ->and(ProductRelation::query()->count())->toBe(24);
});

it('leaves a product alone when its slug was changed in admin, and still adds the ones missing', function (): void {
    $this->seed(DemoCatalogSeeder::class);
    Product::query()->where('slug', 'mini-projector-flashlight-3-picture-discs')->update(['slug' => 'mini-projector-flashlight-6-picture-discs', 'name' => 'Edited in admin']);
    $car = Product::query()->where('slug', 'yj-toys-concept-racing-car-musical-light-up-gears')->sole();
    ProductVariant::query()->where('product_id', $car->id)->update(['sku' => 'TMB-OTHER']);
    $car->update(['slug' => 'another-car']);

    $this->seed(DemoCatalogSeeder::class);

    expect(Product::query()->where('slug', 'mini-projector-flashlight-3-picture-discs')->exists())->toBeFalse()
        ->and(Product::query()->where('slug', 'mini-projector-flashlight-6-picture-discs')->value('name'))->toBe('Edited in admin')
        ->and(Product::query()->where('slug', 'yj-toys-concept-racing-car-musical-light-up-gears')->exists())->toBeTrue();
});

it('attaches images only when enabled: on in local by default, off elsewhere, DEMO_SEED_IMAGES overrides', function (): void {
    expect(DemoCatalogSeeder::imagesEnabled())->toBeFalse(); // testing

    config(['media.demo_seed_images' => true]);
    expect(DemoCatalogSeeder::imagesEnabled())->toBeTrue();

    config(['media.demo_seed_images' => 'false']);
    app()->detectEnvironment(fn (): string => 'local');
    expect(DemoCatalogSeeder::imagesEnabled())->toBeFalse();

    config(['media.demo_seed_images' => null]);
    expect(DemoCatalogSeeder::imagesEnabled())->toBeTrue();
    app()->detectEnvironment(fn (): string => 'testing');
});

it('attaches a product\'s Figma photo through the upload pipeline, with ready renditions and alt text', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    config(['queue.default' => 'database']); // the seeder must not depend on a sync queue to finish the job
    $this->seed(DemoCatalogSeeder::class);
    Event::fake([ProductChanged::class]);

    $product = Product::query()->where('slug', 'rubiks-cube-3x3-original')->sole();
    $image = (new DemoCatalogSeeder)->attachImage($product, 'TMB-RUB-3X3', $product->name, (string) $product->name_bn);

    expect($image->processing_status)->toBe(ImageProcessingStatus::Ready)
        ->and($image->rendition_widths)->toBe([160, 320, 480, 800]) // the 1024 px export is never upscaled to 1200
        ->and($image->is_primary)->toBeTrue()
        ->and($image->alt_text)->toBe("Rubik's Cube 3×3 Original")
        ->and($image->alt_text_bn)->toBe('রুবিক্স কিউব 3×3 অরিজিনাল')
        ->and($image->hasCompleteAlt())->toBeTrue()
        ->and([$image->width, $image->height])->toBe([1024, 1024])
        ->and(config('queue.default'))->toBe('database');

    // A re-encoded WebP master on the private disk — never the PNG bytes — and every rendition public.
    $master = Storage::disk('local')->get("{$image->path}/master.webp");
    expect(ImagePipeline::magicType((string) $master))->toBe('image/webp');
    foreach ([160, 320, 480, 800] as $width) {
        foreach (['webp', 'avif'] as $format) {
            Storage::disk('public')->assertExists(MediaUrls::renditionPath((string) $image->path, $width, $format));
        }
    }

    expect(DB::table('jobs')->count())->toBe(0);
    Event::assertDispatched(ProductChanged::class, fn (ProductChanged $e): bool => $e->productId === $product->id);
})->group('slow');

it('adds gallery shots after the primary photo, once, for the gallery SKUs only', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    config(['media.demo_seed_images' => true]);
    $this->seed(DemoCatalogSeeder::class);
    $this->seed(DemoCatalogSeeder::class); // idempotent

    $lego = Product::query()->where('slug', 'lego-classic-creative-bricks-484')->sole()->images()->orderBy('position')->get();
    expect($lego)->toHaveCount(3)
        ->and($lego->pluck('is_primary')->all())->toBe([true, false, false])
        ->and($lego[1]->alt_text)->toBe('LEGO Classic Creative Bricks 484 pcs — close-up')
        ->and($lego[1]->hasCompleteAlt())->toBeTrue()
        ->and(Product::query()->where('slug', 'animal-shaped-tower-wooden-stacking-toy')->sole()->images()->orderBy('position')->pluck('is_primary')->all())->toBe([true, false])
        ->and(Product::query()->where('slug', 'education-board-whiteboard-blackboard')->sole()->images()->orderBy('position')->pluck('is_primary')->all())->toBe([true, false, false, false, false])
        ->and(Product::query()->where('slug', 'magnetic-lacing-and-fishing-box-toy-set')->sole()->images()->with('variant')->orderBy('position')->get()->map(fn (ProductImage $i) => $i->variant?->name)->all())->toBe([null, null, 'Sea Animals', 'Vegetables', 'Food'])
        ->and(ProductImage::query()->count())->toBe(26 + array_sum(array_map(count(...), DemoCatalogSeeder::GALLERY)));
})->group('slow');

it('adds the seeded relations a product lacks and keeps the ones curated in admin', function (): void {
    $this->seed(DemoCatalogSeeder::class);
    $lego = Product::query()->where('slug', 'lego-classic-creative-bricks-484')->sole();
    $curated = ProductRelation::query()->create([
        'product_id' => $lego->id, 'related_product_id' => Product::query()->where('slug', 'little-tikes-first-slide')->value('id'),
        'type' => RelationType::CrossSell->value, 'position' => 9, 'is_auto' => false,
    ]);
    ProductRelation::query()->where('product_id', $lego->id)->where('id', '!=', $curated->id)->delete();

    $this->seed(DemoCatalogSeeder::class);

    expect(ProductRelation::query()->whereKey($curated->id)->exists())->toBeTrue()
        ->and(ProductRelation::query()->where('product_id', $lego->id)->count())->toBe(3)
        ->and(ProductRelation::query()->count())->toBe(25);
});

it('seeds opening stock through the ledger, with sold-out and low-stock demo states', function (): void {
    $this->seed(DemoCatalogSeeder::class);
    $this->seed(DemoCatalogSeeder::class); // idempotent: one opening balance per variant

    $stock = fn (string $slug) => App\Domain\Inventory\Models\StockLevel::query()
        ->join('product_variants', 'product_variants.id', '=', 'stock_levels.variant_id')
        ->join('products', 'products.id', '=', 'product_variants.product_id')
        ->where('products.slug', $slug)->orderBy('product_variants.position')->pluck('stock_levels.on_hand')->all();

    expect(App\Domain\Inventory\Models\StockMovement::query()->count())->toBe(ProductVariant::query()->count() - 3) // zero-quantity variants record nothing
        ->and(App\Domain\Inventory\Models\StockMovement::query()->where('type', '!=', 'opening_balance')->count())->toBe(0)
        ->and($stock('clementoni-galileo-my-first-microscope'))->toBe([])
        ->and($stock('barbie-dreamhouse-pool-party-doll'))->toBe([3])
        ->and($stock('rubiks-cube-3x3-original'))->toBe([24])
        ->and(app(App\Domain\Inventory\Services\StockAvailability::class)->inStockProductIds(Product::query()->pluck('id')->all()))
        ->toHaveCount(25);

    $lego = Product::query()->where('slug', 'lego-classic-creative-bricks-484')->sole();
    $byName = $lego->variants->mapWithKeys(fn (ProductVariant $v) => [(string) $v->name => app(App\Domain\Inventory\Services\StockAvailability::class)->forVariants([$v->id])[$v->id]]);
    expect($byName->filter(fn (int $q) => $q === 0)->count())->toBe(1)
        ->and($byName->contains(9))->toBeTrue();
});
