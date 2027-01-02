<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Catalog\Actions\CreateProduct;
use App\Domain\Catalog\Actions\UploadProductImage;
use App\Domain\Catalog\DTOs\ProductData;
use App\Domain\Catalog\DTOs\RelationData;
use App\Domain\Catalog\DTOs\VariantData;
use App\Domain\Catalog\DTOs\VariantDefaultsData;
use App\Domain\Catalog\DTOs\VariantOptionData;
use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Enums\RelationType;
use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Events\ProductListingChanged;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAttribute;
use App\Domain\Catalog\Models\ProductAttributeValue;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductRelation;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\ListingStats;
use App\Domain\Catalog\Services\ProductRelationsWriter;
use App\Domain\Inventory\Actions\RecordOpeningStock;
use App\Domain\Inventory\Events\StockLevelChanged;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Event;
use RuntimeException;

/**
 * Demo products (P3-DAT-04) for local development and E2E — local/testing only,
 * called from DatabaseSeeder behind the environment check.
 *
 * The catalogue is the approved design's: the 16 products of
 * docs/_design/03-storefront-spec.md PART C (C1 names, brands, ages in months,
 * prices, compare-at, ratings and `TMB-…` SKUs; C1.2 variant axes), so the storefront
 * and admin look like the Figma frames. Bestsellers (C1.1) are the featured products,
 * in their bestseller order under the default `featured` sort; the "New" eight are
 * published within the last 21 days, newest first in C1.1 order.
 *
 * The OWNER_PRODUCTS come from the owner's own photos instead (since 2026-12-31). They
 * have a brand only when the box names one, and they carry no invented rating.
 *
 * Images: each product's Figma photo (database/seeders/assets/products/NN-{SKU}.png) is
 * attached as its primary image through UploadProductImage — the same validation,
 * re-encode and renditions as an admin upload (minus the C2PA chunk; see
 * attachImage) — with English and Bangla alt text,
 * and renditions generated synchronously so a fresh seed needs no queue worker.
 * Controlled by `media.demo_seed_images` (DEMO_SEED_IMAGES): on in `local`, off
 * elsewhere, so PHPUnit and the E2E seeds stay fast.
 *
 * Written through CreateProduct, so the demo data obeys the same rules as admin
 * writes. Idempotent on slug, then SKU: a product whose slug was changed in admin is skipped, and an existing product is left as it is (it only gains
 * its photo and gallery shots it lacks, when images are on, and the seeded relations it lacks). ProductChanged is silenced
 * while seeding — a fresh database has no storefront cache to purge.
 *
 * Opening stock (DEMO_STOCK) goes through the inventory ledger, with a sold-out
 * product, a low-stock one and sold-out single combinations for the stock states.
 *
 * Needs the brands (BrandDemoSeeder), categories (CategoryDemoSeeder) and the
 * Color/Size attributes (CatalogReferenceSeeder); it runs them first if missing.
 */
class DemoCatalogSeeder extends Seeder
{
    /** The owner's own products: no rating or made-up reviews, and a brand only when the box names one. */
    public const array OWNER_PRODUCTS = [
        'animal-shaped-tower-wooden-stacking-toy', 'education-board-whiteboard-blackboard', 'geometric-four-column-set-wooden-shape-sorter',
        'nine-hole-shape-cage-wooden-shape-sorter', 'zayan-intelligence-book-magic-water-book',
        'zayan-learning-combo-book-lcd-tablet-projector', 'littlestar-smart-learning-cards-talking-flash-cards',
        'magnetic-lacing-and-fishing-box-toy-set', 'mini-projector-flashlight-3-picture-discs',
        'yj-toys-concept-racing-car-musical-light-up-gears',
    ];

    /** Where the Figma product exports live: `NN-{SKU}.png`. */
    public const string IMAGE_DIR = 'database/seeders/assets/products';

    /**
     * Media-library filenames for the demo photos: generic product-type names, never a
     * brand (media-library lead decision 5). The product names themselves are unchanged.
     */
    public const array MEDIA_FILENAMES = [
        'TMB-LEG-CL484' => 'creative-building-bricks-01.webp',
        'TMB-FIS-SSPUP' => 'musical-learning-puppy-01.webp',
        'TMB-HOT-10PK' => 'die-cast-car-gift-pack-01.webp',
        'TMB-HAP-PTB' => 'pound-and-tap-xylophone-bench-01.webp',
        'TMB-MID-SHSORT' => 'wooden-shape-sorting-puzzle-01.webp',
        'TMB-HUA-GYM' => 'baby-activity-gym-mat-01.webp',
        'TMB-BRU-MANDT' => 'toy-dump-truck-01.webp',
        'TMB-RUB-3X3' => 'speed-cube-3x3-01.webp',
        'TMB-PLA-RB10' => 'rainbow-modelling-dough-10-pack-01.webp',
        'TMB-BAR-DHPP' => 'fashion-doll-pool-party-01.webp',
        'TMB-CLE-MICRO' => 'kids-first-microscope-01.webp',
        'TMB-LIT-SLIDE' => 'toddler-first-slide-01.webp',
        'TMB-INT-DINOP' => 'dinosaur-inflatable-pool-01.webp',
        'TMB-CRA-ST20' => 'washable-markers-20-01.webp',
        'TMB-WIN-PUSHW' => 'baby-walker-push-car-01.webp',
        'TMB-MEL-DOCK' => 'wooden-doctor-kit-01.webp',
        'TMB-ANI-TOWER' => 'wooden-animal-stacking-tower-01.webp',
        'TMB-EDU-BOARD' => 'wooden-education-board-01.webp',
        'TMB-GEO-4COL' => 'wooden-geometric-shape-sorter-01.webp',
        'TMB-NIN-CAGE' => 'wooden-shape-sorting-cube-01.webp',
        'TMB-ZAY-IBOOK' => 'talking-learning-book-01.webp',
        'TMB-ZAY-COMBO' => 'learning-toys-combo-01.webp',
        'TMB-LIS-CARDS' => 'talking-flash-cards-01.webp',
        'TMB-MAG-LACE' => 'magnetic-lacing-fishing-box-01.webp',
        'TMB-MIN-PROJ' => 'mini-projector-flashlight-01.webp',
        'TMB-YJT-RACER' => 'transparent-gear-racing-car-01.webp',
    ];

    /**
     * slug → product. `category` is the primary (an L2 MegaMenu child); `also` adds
     * more categories (always the L1 parent). Variable products list every
     * combination in `variants`; the one marked `default` carries the spec SKU,
     * price and compare-at (the PDP's preselected variant). `description` replaces the
     * generic long description with the product's own (HTML the admin editor allows); `safety` replaces the generic safety note;
     * `warranty` is in months, only when the box states one.
     *
     * @var array<string, array{name: string, name_bn: string, brand?: string, category: string, also: list<string>, age: array{int, int}, price: string, compare_at?: string, rating?: array{string, int}, sku: string, weight: int, short: string, short_bn: string, description?: string, description_bn?: string, safety?: string, safety_bn?: string, warranty?: int, educational?: bool, variants?: list<array{values: array<string, string>, price: string, compare_at?: string, default?: true}>}>
     */
    public const array PRODUCTS = [
        'lego-classic-creative-bricks-484' => [
            'name' => 'LEGO Classic Creative Bricks 484 pcs', 'name_bn' => 'লেগো ক্লাসিক ক্রিয়েটিভ ব্রিকস 484 পিস',
            'brand' => 'lego', 'category' => 'lego-sets', 'also' => ['building-blocks'], 'age' => [48, 144], 'educational' => true,
            'price' => '4250.00', 'compare_at' => '4990.00', 'rating' => ['4.70', 42], 'sku' => 'TMB-LEG-CL484', 'weight' => 1450,
            'short' => '484 colourful bricks in 35 shapes, with a base plate and wheels.', 'short_bn' => '35টি আকারের 484টি রঙিন ব্রিক, বেস প্লেট ও চাকা সহ।',
            'variants' => [
                ['values' => ['set' => '90-pcs', 'packaging' => 'box'], 'price' => '1450.00'],
                ['values' => ['set' => '90-pcs', 'packaging' => 'tub'], 'price' => '1450.00'],
                ['values' => ['set' => '213-pcs', 'packaging' => 'box'], 'price' => '2650.00'],
                ['values' => ['set' => '213-pcs', 'packaging' => 'tub'], 'price' => '2650.00'],
                ['values' => ['set' => '484-pcs', 'packaging' => 'box'], 'price' => '4250.00', 'compare_at' => '4990.00', 'default' => true],
                ['values' => ['set' => '484-pcs', 'packaging' => 'tub'], 'price' => '4250.00', 'compare_at' => '4990.00'],
            ],
        ],
        'fisher-price-smart-stages-puppy' => [
            'name' => 'Fisher-Price Laugh & Learn Smart Stages Puppy', 'name_bn' => 'ফিশার-প্রাইস স্মার্ট স্টেজেস মিউজিক্যাল পাপি',
            'brand' => 'fisher-price', 'category' => 'musical-toys', 'also' => ['baby-toddler'], 'age' => [6, 36], 'educational' => true,
            'price' => '3180.00', 'compare_at' => '3650.00', 'rating' => ['4.80', 31], 'sku' => 'TMB-FIS-SSPUP', 'weight' => 650,
            'short' => 'A singing puppy that teaches first words, colours and counting.', 'short_bn' => 'গান গেয়ে প্রথম শব্দ, রং আর গোনা শেখায় এমন পাপি।',
        ],
        'hot-wheels-10-car-gift-pack' => [
            'name' => 'Hot Wheels 10-Car Gift Pack', 'name_bn' => 'হট হুইলস 10টি গাড়ির গিফট প্যাক',
            'brand' => 'hot-wheels', 'category' => 'die-cast-cars', 'also' => ['cars-rc'], 'age' => [36, 120],
            'price' => '1790.00', 'rating' => ['4.60', 58], 'sku' => 'TMB-HOT-10PK', 'weight' => 450,
            'short' => 'Ten 1:64 die-cast cars in one gift box.', 'short_bn' => 'এক গিফট বক্সে দশটি 1:64 ডাই-কাস্ট গাড়ি।',
            'variants' => [
                ['values' => ['set' => '5-cars'], 'price' => '950.00'],
                ['values' => ['set' => '10-cars'], 'price' => '1790.00', 'default' => true],
                ['values' => ['set' => '20-cars'], 'price' => '3350.00'],
            ],
        ],
        'hape-pound-tap-bench-xylophone' => [
            'name' => 'Hape Pound & Tap Bench with Xylophone', 'name_bn' => 'হেপ পাউন্ড অ্যান্ড ট্যাপ বেঞ্চ (জাইলোফোন সহ)',
            'brand' => 'hape', 'category' => 'musical-toys', 'also' => ['baby-toddler'], 'age' => [12, 36],
            'price' => '2950.00', 'compare_at' => '3400.00', 'rating' => ['4.90', 27], 'sku' => 'TMB-HAP-PTB', 'weight' => 1100,
            'short' => 'Pound the balls through, then play the xylophone that slides out.', 'short_bn' => 'বল ঠুকে নামাও, তারপর বের করে আনা জাইলোফোন বাজাও।',
        ],
        'mideer-wooden-shape-sorting-puzzle' => [
            'name' => 'Mideer Wooden Shape Sorting Puzzle', 'name_bn' => 'মিডির কাঠের শেপ সর্টিং পাজল',
            'brand' => 'mideer', 'category' => 'wooden-puzzles', 'also' => ['puzzles-games'], 'age' => [18, 48], 'educational' => true,
            'price' => '1250.00', 'rating' => ['4.50', 19], 'sku' => 'TMB-MID-SHSORT', 'weight' => 700,
            'short' => 'Chunky wooden shapes to match, sort and name.', 'short_bn' => 'মিলিয়ে, সাজিয়ে আর নাম বলে খেলার মোটা কাঠের আকার।',
        ],
        'huanger-baby-activity-gym-play-mat' => [
            'name' => 'Huanger Baby Activity Gym & Play Mat', 'name_bn' => 'হুয়াংগার বেবি অ্যাক্টিভিটি জিম ও প্লে ম্যাট',
            'brand' => 'huanger', 'category' => 'activity-gyms', 'also' => ['baby-toddler'], 'age' => [0, 12],
            'price' => '2390.00', 'compare_at' => '2850.00', 'rating' => ['4.40', 36], 'sku' => 'TMB-HUA-GYM', 'weight' => 1300,
            'short' => 'A soft play mat with hanging toys for tummy time.', 'short_bn' => 'টামি টাইমের জন্য ঝোলানো খেলনাসহ নরম প্লে ম্যাট।',
        ],
        'bruder-man-tga-dump-truck' => [
            'name' => 'Bruder MAN TGA Dump Truck 1:16', 'name_bn' => 'ব্রুডার MAN TGA ডাম্প ট্রাক 1:16',
            'brand' => 'bruder', 'category' => 'trucks-construction', 'also' => ['cars-rc'], 'age' => [36, 144],
            'price' => '5650.00', 'rating' => ['4.90', 14], 'sku' => 'TMB-BRU-MANDT', 'weight' => 2600,
            'short' => 'A 1:16 tipper truck with a working dump body and tailgate.', 'short_bn' => 'চালু ডাম্প বডি ও টেইলগেটসহ 1:16 টিপার ট্রাক।',
        ],
        'rubiks-cube-3x3-original' => [
            'name' => "Rubik's Cube 3×3 Original", 'name_bn' => 'রুবিক্স কিউব 3×3 অরিজিনাল',
            'brand' => 'rubiks', 'category' => 'cubes-brain-teasers', 'also' => ['puzzles-games'], 'age' => [96, 192], 'educational' => true,
            'price' => '890.00', 'compare_at' => '1150.00', 'rating' => ['4.70', 73], 'sku' => 'TMB-RUB-3X3', 'weight' => 150,
            'short' => 'The original 3×3 puzzle cube with smooth turning.', 'short_bn' => 'মসৃণভাবে ঘোরে এমন আসল 3×3 পাজল কিউব।',
        ],
        'play-doh-rainbow-starter-10-pack' => [
            'name' => 'Play-Doh Rainbow Starter 10-Pack', 'name_bn' => 'প্লে-ডো রেইনবো স্টার্টার 10 প্যাক',
            'brand' => 'play-doh', 'category' => 'clay-dough', 'also' => ['art-craft'], 'age' => [24, 96],
            'price' => '1120.00', 'rating' => ['4.60', 45], 'sku' => 'TMB-PLA-RB10', 'weight' => 900,
            'short' => 'Ten tubs of non-toxic modelling dough in rainbow colours.', 'short_bn' => 'রংধনু রঙের দশ কৌটা বিষমুক্ত মডেলিং ডো।',
        ],
        'barbie-dreamhouse-pool-party-doll' => [
            'name' => 'Barbie Dreamhouse Pool Party Doll', 'name_bn' => 'বার্বি ড্রিমহাউস পুল পার্টি ডল',
            'brand' => 'barbie', 'category' => 'fashion-dolls', 'also' => ['dolls-soft-toys'], 'age' => [36, 120],
            'price' => '2480.00', 'compare_at' => '2950.00', 'rating' => ['4.30', 22], 'sku' => 'TMB-BAR-DHPP', 'weight' => 400,
            'short' => 'A poseable doll with a swimsuit, float and pool accessories.', 'short_bn' => 'সুইমস্যুট, ফ্লোট ও পুলের সরঞ্জামসহ পোজ দেওয়া যায় এমন পুতুল।',
        ],
        'clementoni-galileo-my-first-microscope' => [
            'name' => 'Clementoni Galileo My First Microscope', 'name_bn' => 'ক্লেমেন্টনি গ্যালিলিও মাই ফার্স্ট মাইক্রোস্কোপ',
            'brand' => 'clementoni', 'category' => 'microscopes-telescopes', 'also' => ['science-learning'], 'age' => [72, 144], 'educational' => true,
            'price' => '3890.00', 'rating' => ['4.50', 11], 'sku' => 'TMB-CLE-MICRO', 'weight' => 950,
            'short' => 'A real lit microscope with slides and a guide to first experiments.', 'short_bn' => 'স্লাইড ও প্রথম পরীক্ষার গাইডসহ আলোযুক্ত আসল মাইক্রোস্কোপ।',
        ],
        'little-tikes-first-slide' => [
            'name' => 'Little Tikes First Slide', 'name_bn' => 'লিটল টাইকস ফার্স্ট স্লাইড',
            'brand' => 'little-tikes', 'category' => 'slides-swings', 'also' => ['outdoor-ride-on'], 'age' => [18, 60],
            'price' => '7450.00', 'compare_at' => '8900.00', 'rating' => ['4.80', 17], 'sku' => 'TMB-LIT-SLIDE', 'weight' => 6800,
            'short' => 'A sturdy first slide for indoors or out, with easy-grip steps.', 'short_bn' => 'ঘরে বা বাইরে, সহজে ধরা যায় এমন সিঁড়িসহ মজবুত প্রথম স্লাইড।',
            'variants' => [
                ['values' => ['color' => 'red-blue'], 'price' => '7450.00', 'compare_at' => '8900.00', 'default' => true],
                ['values' => ['color' => 'green-yellow'], 'price' => '7450.00', 'compare_at' => '8900.00'],
                ['values' => ['color' => 'pink'], 'price' => '7450.00', 'compare_at' => '8900.00'],
            ],
        ],
        'intex-dinosaur-inflatable-kids-pool' => [
            'name' => 'Intex Dinosaur Inflatable Kids Pool', 'name_bn' => 'ইনটেক্স ডাইনোসর ইনফ্ল্যাটেবল কিডস পুল',
            'brand' => 'intex', 'category' => 'pools-water-play', 'also' => ['outdoor-ride-on'], 'age' => [24, 72],
            'price' => '1650.00', 'rating' => ['4.20', 29], 'sku' => 'TMB-INT-DINOP', 'weight' => 1800,
            'short' => 'A dinosaur-shaped paddling pool with a soft inflatable floor.', 'short_bn' => 'নরম ইনফ্ল্যাটেবল মেঝেসহ ডাইনোসর আকারের কিডস পুল।',
            'variants' => [
                ['values' => ['size' => 'small'], 'price' => '1650.00', 'default' => true],
                ['values' => ['size' => 'large'], 'price' => '1650.00'],
            ],
        ],
        'crayola-washable-super-tips-20-markers' => [
            'name' => 'Crayola Washable Super Tips 20 Markers', 'name_bn' => 'ক্রেয়োলা ওয়াশেবল সুপার টিপস 20 মার্কার',
            'brand' => 'crayola', 'category' => 'paints-markers', 'also' => ['art-craft'], 'age' => [36, 120],
            'price' => '760.00', 'rating' => ['4.70', 51], 'sku' => 'TMB-CRA-ST20', 'weight' => 300,
            'short' => 'Washable markers that draw thick or thin lines.', 'short_bn' => 'মোটা বা চিকন দাগ টানা যায় এমন ধোয়া যায় মার্কার।',
            'variants' => [
                ['values' => ['set' => '12-markers'], 'price' => '520.00'],
                ['values' => ['set' => '20-markers'], 'price' => '760.00', 'default' => true],
                ['values' => ['set' => '50-markers'], 'price' => '1680.00'],
            ],
        ],
        'winfun-baby-walker-push-car' => [
            'name' => 'Winfun Baby Walker Push Car', 'name_bn' => 'উইনফান বেবি ওয়াকার পুশ কার',
            'brand' => 'winfun', 'category' => 'push-pull', 'also' => ['baby-toddler'], 'age' => [9, 24],
            'price' => '4120.00', 'compare_at' => '4750.00', 'rating' => ['4.40', 24], 'sku' => 'TMB-WIN-PUSHW', 'weight' => 2900,
            'short' => 'A push-along walker that turns into a ride-on car.', 'short_bn' => 'ঠেলে হাঁটার ওয়াকার, যা রাইড-অন গাড়ি হয়ে যায়।',
        ],
        'melissa-doug-wooden-doctor-kit' => [
            'name' => 'Melissa & Doug Wooden Doctor Kit', 'name_bn' => 'মেলিসা অ্যান্ড ডাগ কাঠের ডক্টর কিট',
            'brand' => 'melissa-doug', 'category' => 'role-play-sets', 'also' => ['dolls-soft-toys'], 'age' => [36, 96],
            'price' => '2760.00', 'rating' => ['4.60', 33], 'sku' => 'TMB-MEL-DOCK', 'weight' => 1000,
            'short' => 'A wooden stethoscope, thermometer and more in a carry case.', 'short_bn' => 'বহনযোগ্য কেসে কাঠের স্টেথোস্কোপ, থার্মোমিটার ও আরও কিছু।',
        ],
        // Price, age and weight are placeholders until the owner confirms them: the box front states none.
        'animal-shaped-tower-wooden-stacking-toy' => [
            'name' => 'Animal Shaped Tower Wooden Stacking Toy', 'name_bn' => 'অ্যানিমেল শেপড টাওয়ার কাঠের স্ট্যাকিং খেলনা',
            'category' => 'wooden-blocks', 'also' => ['building-blocks'], 'age' => [36, 72], 'educational' => true,
            'price' => '1450.00', 'sku' => 'TMB-ANI-TOWER', 'weight' => 900,
            'short' => 'Three colourful towers to stack, topped with a bear, a frog and a lion.', 'short_bn' => 'ভালুক, ব্যাঙ আর সিংহের মুখ বসানো তিনটি রঙিন টাওয়ার সাজানোর খেলনা।',
            'description' => '<p>Stack the blocks from big to small, then finish each tower with a smiling animal. The Animal Shaped Tower has three towers side by side on one wooden base, so a child can build alone or share the fun with a friend.</p>'
                .'<h3>Three towers, three shapes</h3>'
                .'<ul><li><strong>Bear:</strong> five blocks with angled sides</li><li><strong>Frog:</strong> five round blocks</li><li><strong>Lion:</strong> five square blocks</li></ul>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Putting sizes in order, from the widest block to the smallest</li><li>Naming and matching red, orange, yellow, green and blue</li><li>Telling shapes apart</li><li>Careful hand movements and hand-eye coordination</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 wooden base</li><li>15 stacking blocks</li><li>3 animal heads: bear, frog and lion</li></ul>',
            'description_bn' => '<p>বড় থেকে ছোট ব্লক একটার ওপর একটা সাজাও, তারপর সবার ওপরে বসাও হাসিমুখের একটি প্রাণী। একটি কাঠের বেসে পাশাপাশি তিনটি টাওয়ার, তাই শিশু একা খেলতে পারে, আবার বন্ধুর সঙ্গেও খেলতে পারে।</p>'
                .'<h3>তিনটি টাওয়ার, তিন রকম আকার</h3>'
                .'<ul><li><strong>ভালুক:</strong> কোণওয়ালা পাঁচটি ব্লক</li><li><strong>ব্যাঙ:</strong> গোল পাঁচটি ব্লক</li><li><strong>সিংহ:</strong> চারকোনা পাঁচটি ব্লক</li></ul>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>বড় থেকে ছোট ক্রমে সাজানো</li><li>লাল, কমলা, হলুদ, সবুজ ও নীল রং চেনা ও মেলানো</li><li>আলাদা আলাদা আকার চেনা</li><li>হাতের সূক্ষ্ম কাজ এবং চোখ ও হাতের সমন্বয়</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>1টি কাঠের বেস</li><li>15টি স্ট্যাকিং ব্লক</li><li>3টি প্রাণীর মুখ: ভালুক, ব্যাঙ ও সিংহ</li></ul>',
        ],
        // Price, age, weight, the magnetic tiles and the Bangla consonants: confirmed by the owner (2026-12-31).
        'education-board-whiteboard-blackboard' => [
            'name' => 'Education Board 2-in-1 Whiteboard & Blackboard', 'name_bn' => 'এডুকেশন বোর্ড 2-ইন-1 হোয়াইটবোর্ড ও ব্ল্যাকবোর্ড',
            'category' => 'science-learning', 'also' => ['art-craft'], 'age' => [36, 96], 'educational' => true,
            'price' => '1850.00', 'sku' => 'TMB-EDU-BOARD', 'weight' => 2000,
            'short' => 'A wooden board with a whiteboard on one side and a blackboard on the other, plus magnetic English and Bangla letter tiles, a clock and an abacus.', 'short_bn' => 'এক পাশে হোয়াইটবোর্ড, অন্য পাশে ব্ল্যাকবোর্ড, সঙ্গে ইংরেজি ও বাংলা অক্ষরের ম্যাগনেটিক টাইল, ঘড়ি ও অ্যাবাকাস দেওয়া কাঠের বোর্ড।',
            'description' => '<p>Write, draw, spell and count on one wooden board. The Education Board has a whiteboard on one side and a blackboard on the other, and it stands on its own wooden legs, so a child can sit on the floor and start playing.</p>'
                .'<h3>Two boards in one</h3>'
                .'<ul><li><strong>Whiteboard:</strong> draw with the marker, or stick on the wooden tiles to make words and sums. All the tiles are magnetic</li><li><strong>Blackboard:</strong> draw and write with chalk, then wipe it clean</li></ul>'
                .'<h3>Learning tools along the top</h3>'
                .'<ul><li><strong>Clock:</strong> a bright puppy clock with hands to turn, for learning to tell the time</li><li><strong>Abacus:</strong> three rows of red, blue and yellow beads for counting</li><li><strong>Sum blocks:</strong> three rows of turning blocks with numbers and signs for making sums</li></ul>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Knowing the English letters A to Z and spelling first words</li><li>Knowing the Bangla consonants (banjonborno)</li><li>Counting, and simple adding, taking away and multiplying</li><li>Telling the time</li><li>Drawing, early writing and hand-eye coordination</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 two-sided wooden board with stand</li><li>Magnetic wooden English letter tiles, A to Z</li><li>Magnetic wooden Bangla consonant (banjonborno) tiles</li><li>Magnetic wooden number and maths sign tiles</li><li>1 whiteboard marker</li><li>1 box of coloured chalk</li><li>1 duster</li></ul>',
            'description_bn' => '<p>একটি কাঠের বোর্ডেই লেখা, আঁকা, বানান আর গোনা। এডুকেশন বোর্ডের এক পাশে হোয়াইটবোর্ড, অন্য পাশে ব্ল্যাকবোর্ড। নিজের কাঠের পায়ায় দাঁড়িয়ে থাকে, তাই শিশু মেঝেতে বসেই খেলা শুরু করতে পারে।</p>'
                .'<h3>এক বোর্ডে দুই বোর্ড</h3>'
                .'<ul><li><strong>হোয়াইটবোর্ড:</strong> মার্কার দিয়ে আঁকা যায়, কাঠের টাইল আটকে শব্দ ও অঙ্ক বানানো যায়। সব টাইলই ম্যাগনেটিক</li><li><strong>ব্ল্যাকবোর্ড:</strong> চক দিয়ে লেখা ও আঁকা যায়, তারপর মুছে আবার শুরু</li></ul>'
                .'<h3>ওপরের অংশে শেখার উপকরণ</h3>'
                .'<ul><li><strong>ঘড়ি:</strong> কুকুরছানার ছবি দেওয়া রঙিন ঘড়ি, কাঁটা ঘুরিয়ে সময় দেখা শেখা যায়</li><li><strong>অ্যাবাকাস:</strong> গোনার জন্য লাল, নীল ও হলুদ পুঁতির তিনটি সারি</li><li><strong>অঙ্কের ব্লক:</strong> সংখ্যা ও চিহ্ন লেখা ঘোরানো ব্লকের তিনটি সারি, ঘুরিয়ে অঙ্ক বানানো যায়</li></ul>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>ইংরেজি A থেকে Z অক্ষর চেনা ও প্রথম শব্দ বানান করা</li><li>বাংলা ব্যঞ্জনবর্ণ চেনা</li><li>গোনা এবং সহজ যোগ, বিয়োগ ও গুণ</li><li>ঘড়িতে সময় দেখা</li><li>আঁকা, লেখার শুরু এবং চোখ ও হাতের সমন্বয়</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>স্ট্যান্ডসহ 1টি দুই পাশের কাঠের বোর্ড</li><li>A থেকে Z ইংরেজি অক্ষরের কাঠের ম্যাগনেটিক টাইল</li><li>বাংলা ব্যঞ্জনবর্ণের কাঠের ম্যাগনেটিক টাইল</li><li>সংখ্যা ও অঙ্কের চিহ্নের কাঠের ম্যাগনেটিক টাইল</li><li>1টি হোয়াইটবোর্ড মার্কার</li><li>1 বক্স রঙিন চক</li><li>1টি ডাস্টার</li></ul>',
            'safety' => 'Contains small parts and magnets. Not for children under 3 years. Swallowed magnets can cause serious injury: get medical help at once.',
            'safety_bn' => 'ছোট অংশ ও চুম্বক আছে। 3 বছরের কম বয়সী শিশুর জন্য নয়। চুম্বক গিলে ফেললে গুরুতর ক্ষতি হতে পারে: সঙ্গে সঙ্গে চিকিৎসকের কাছে নিন।',
        ],
        // Price, weight and the upper age are placeholders until the owner confirms them; the box says 36+ months.
        'geometric-four-column-set-wooden-shape-sorter' => [
            'name' => 'Geometric Four-Column Set Wooden Shape Sorter', 'name_bn' => 'জিওমেট্রিক ফোর-কলাম সেট কাঠের শেপ সর্টার',
            'category' => 'wooden-puzzles', 'also' => ['puzzles-games'], 'age' => [36, 72], 'educational' => true,
            'price' => '1250.00', 'sku' => 'TMB-GEO-4COL', 'weight' => 1000,
            'short' => 'Sixteen colourful wooden shapes to turn and slide down four posts with pegs.', 'short_bn' => 'পেগ লাগানো চারটি খুঁটিতে ঘুরিয়ে ঘুরিয়ে নামানোর জন্য 16টি রঙিন কাঠের আকৃতি।',
            'description' => '<p>This is stacking with a twist. Each post has small pegs sticking out, and each shape has a cut-out in the middle. Children turn the shape until the cut-out lines up with the pegs, then slide it down to the next one.</p>'
                .'<h3>Four posts, four shapes</h3>'
                .'<ul><li><strong>Circle:</strong> four round pieces</li><li><strong>Triangle:</strong> four three-sided pieces</li><li><strong>Square:</strong> four square pieces</li><li><strong>Cross:</strong> four plus-shaped pieces</li></ul>'
                .'<p>Every shape comes in red, yellow, blue and green, so children can sort by shape, match by colour or make their own pattern.</p>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Naming and sorting four basic shapes</li><li>Matching red, yellow, blue and green</li><li>Solving a small puzzle with every turn</li><li>Careful hand movements and hand-eye coordination</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 wooden base with 4 posts</li><li>16 wooden shapes: 4 circles, 4 triangles, 4 squares and 4 crosses</li></ul>',
            'description_bn' => '<p>শুধু একটার ওপর একটা বসানো নয়, এখানে একটু বুদ্ধিও খাটাতে হয়। প্রতিটি খুঁটিতে ছোট ছোট পেগ আছে, আর প্রতিটি আকৃতির মাঝখানে কাটা ফাঁক আছে। ফাঁকটি পেগের সঙ্গে মেলা পর্যন্ত আকৃতিটি ঘোরাতে হয়, তারপর সেটি নিচে নামে।</p>'
                .'<h3>চারটি খুঁটি, চার রকম আকৃতি</h3>'
                .'<ul><li><strong>বৃত্ত:</strong> গোল চারটি টুকরা</li><li><strong>ত্রিভুজ:</strong> তিন কোনা চারটি টুকরা</li><li><strong>বর্গ:</strong> চারকোনা চারটি টুকরা</li><li><strong>ক্রস:</strong> যোগ চিহ্নের মতো চারটি টুকরা</li></ul>'
                .'<p>প্রতিটি আকৃতি আছে লাল, হলুদ, নীল ও সবুজ রঙে। তাই শিশু আকৃতি ধরে সাজাতে পারে, রং মেলাতে পারে, আবার নিজের মতো নকশাও বানাতে পারে।</p>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>চারটি সাধারণ আকৃতি চেনা ও আলাদা করা</li><li>লাল, হলুদ, নীল ও সবুজ রং মেলানো</li><li>প্রতিবার ঘোরাতে গিয়ে ছোট ছোট ধাঁধার সমাধান</li><li>হাতের সূক্ষ্ম কাজ এবং চোখ ও হাতের সমন্বয়</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>4টি খুঁটিসহ 1টি কাঠের বেস</li><li>16টি কাঠের আকৃতি: 4টি বৃত্ত, 4টি ত্রিভুজ, 4টি বর্গ ও 4টি ক্রস</li></ul>',
        ],
        // Price, weight and the upper age are placeholders until the owner confirms them; the box says 36+ months.
        'nine-hole-shape-cage-wooden-shape-sorter' => [
            'name' => 'Nine Hole Shape Cage Wooden Shape Sorter', 'name_bn' => 'নাইন হোল শেপ কেজ কাঠের শেপ সর্টার',
            'category' => 'wooden-puzzles', 'also' => ['puzzles-games'], 'age' => [36, 72], 'educational' => true,
            'price' => '1150.00', 'sku' => 'TMB-NIN-CAGE', 'weight' => 900,
            'short' => 'A wooden cube with nine holes and nine colourful shapes to match and post through.', 'short_bn' => 'নয়টি ছিদ্রের কাঠের কিউব, সঙ্গে মিলিয়ে ভেতরে ফেলার জন্য 9টি রঙিন আকৃতি।',
            'description' => '<p>Nine shapes, nine holes, and each shape has its own place. Children pick a shape, turn the cube to find the hole that fits, and drop it inside.</p>'
                .'<h3>A hole on every side</h3>'
                .'<ul><li><strong>On top:</strong> a star-shaped hole in natural wood</li><li><strong>Around the sides:</strong> red, blue, green and yellow panels with two holes each</li></ul>'
                .'<p>The shapes include a star, a heart, a flower, a triangle, a square, a pentagon and round pieces, in bright red, blue, yellow, green and orange.</p>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Naming shapes and telling them apart</li><li>Matching each shape to its hole</li><li>Naming colours</li><li>Trying again until it fits</li><li>Careful hand movements and hand-eye coordination</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 wooden shape cage with nine holes</li><li>9 wooden shapes</li></ul>',
            'description_bn' => '<p>নয়টি আকৃতি, নয়টি ছিদ্র, আর প্রতিটি আকৃতির জন্য আলাদা জায়গা। শিশু একটি আকৃতি হাতে নেয়, কিউব ঘুরিয়ে মিলে যাওয়া ছিদ্রটি খোঁজে, তারপর ভেতরে ফেলে দেয়।</p>'
                .'<h3>সব পাশেই ছিদ্র</h3>'
                .'<ul><li><strong>ওপরে:</strong> কাঠের রঙের ঢাকনায় তারার মতো ছিদ্র</li><li><strong>চার পাশে:</strong> লাল, নীল, সবুজ ও হলুদ প্যানেল, প্রতিটিতে দুটি করে ছিদ্র</li></ul>'
                .'<p>আকৃতির মধ্যে আছে তারা, হার্ট, ফুল, ত্রিভুজ, বর্গ, পঞ্চভুজ ও গোল টুকরা। রং উজ্জ্বল লাল, নীল, হলুদ, সবুজ ও কমলা।</p>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>আকৃতির নাম জানা ও আলাদা করে চেনা</li><li>আকৃতির সঙ্গে ঠিক ছিদ্রটি মেলানো</li><li>রঙের নাম জানা</li><li>না মিললে আবার চেষ্টা করা</li><li>হাতের সূক্ষ্ম কাজ এবং চোখ ও হাতের সমন্বয়</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>নয়টি ছিদ্রসহ 1টি কাঠের শেপ কেজ</li><li>9টি কাঠের আকৃতি</li></ul>',
            'safety' => 'Choking hazard: small parts. Not for children under 3 years.',
            'safety_bn' => 'ছোট অংশ আছে, গলায় আটকে যাওয়ার ঝুঁকি। 3 বছরের কম বয়সী শিশুর জন্য নয়।',
        ],
        // Price, weight and the upper age are placeholders until the owner confirms them; the box says 3+ and names the brand.
        'zayan-intelligence-book-magic-water-book' => [
            'name' => 'Zayan Intelligence Book with Magic Water Book', 'name_bn' => 'জায়ান ইন্টেলিজেন্স বুক ও ম্যাজিক ওয়াটার বুক',
            'brand' => 'zayan', 'category' => 'science-learning', 'also' => [], 'age' => [36, 84], 'educational' => true,
            'price' => '1350.00', 'sku' => 'TMB-ZAY-IBOOK', 'weight' => 1200,
            'short' => 'A talking book for Bangla, English and Arabic letters, numbers, songs and rhymes, with a magic water book.', 'short_bn' => 'বাংলা, ইংরেজি ও আরবি বর্ণ, সংখ্যা, গান আর ছড়ার কথা বলা বই, সঙ্গে ম্যাজিক ওয়াটার বুক।',
            'description' => '<p>A book that talks back. The Zayan Intelligence Book says letters, numbers and words out loud in Bangla, English and Arabic, so children can listen, repeat and learn. The set also has a Magic Water Book for quiet colouring time.</p>'
                .'<h3>Inside the Intelligence Book</h3>'
                .'<ul><li><strong>Bangla:</strong> sorborno (vowels), banjonborno (consonants) and numbers</li><li><strong>English:</strong> alphabet and numbers</li><li><strong>Arabic:</strong> alphabet</li><li><strong>Songs and rhymes:</strong> Bangla songs, Bangla rhymes and English rhymes</li><li><strong>First words:</strong> animals, birds, fish, vegetables and fruits</li><li><strong>Maths:</strong> calculator and multiplication table</li><li><strong>Play:</strong> puzzle matching, plus voice recording and repeating</li></ul>'
                .'<h3>Magic Water Book</h3>'
                .'<p>Brush the pages with the water pen and the pictures show their colours. There are three scenes to explore, with friends such as dinosaurs, planets and buses on the cover.</p>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Saying letters and words clearly</li><li>Listening and repeating</li><li>Counting and first sums</li><li>Holding a pen and careful hand movements</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 Zayan Intelligence Book with a carry handle</li><li>1 Zayan Magic Water Book</li><li>1 water pen</li><li>1 marker pen</li><li>1 USB cable</li></ul>',
            'description_bn' => '<p>এই বই কথা বলে। জায়ান ইন্টেলিজেন্স বুক বাংলা, ইংরেজি ও আরবিতে বর্ণ, সংখ্যা ও শব্দ উচ্চারণ করে শোনায়, তাই শিশু শুনে শুনে বলতে শেখে। সঙ্গে আছে রং করার জন্য ম্যাজিক ওয়াটার বুক।</p>'
                .'<h3>ইন্টেলিজেন্স বুকে যা আছে</h3>'
                .'<ul><li><strong>বাংলা:</strong> স্বরবর্ণ, ব্যঞ্জনবর্ণ ও সংখ্যা</li><li><strong>ইংরেজি:</strong> বর্ণমালা ও সংখ্যা</li><li><strong>আরবি:</strong> বর্ণমালা</li><li><strong>গান ও ছড়া:</strong> বাংলা গান, বাংলা ছড়া ও ইংরেজি ছড়া</li><li><strong>প্রথম শব্দ:</strong> পশু, পাখি, মাছ, সবজি ও ফল</li><li><strong>অঙ্ক:</strong> ক্যালকুলেটর ও নামতা</li><li><strong>খেলা:</strong> পাজল মেলানো, আর নিজের কথা রেকর্ড করে শোনা</li></ul>'
                .'<h3>ম্যাজিক ওয়াটার বুক</h3>'
                .'<p>পানির কলম দিয়ে পাতায় বোলালেই ছবির রং ফুটে ওঠে। ঘুরে দেখার জন্য আছে তিনটি দৃশ্য। মলাটে আছে ডাইনোসর, গ্রহ, বাস আর আরও অনেক কিছু।</p>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>বর্ণ ও শব্দের স্পষ্ট উচ্চারণ</li><li>মন দিয়ে শোনা ও শুনে বলা</li><li>গোনা ও প্রথম অঙ্ক</li><li>কলম ধরা ও হাতের সূক্ষ্ম কাজ</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>হাতলসহ 1টি জায়ান ইন্টেলিজেন্স বুক</li><li>1টি জায়ান ম্যাজিক ওয়াটার বুক</li><li>1টি পানির কলম</li><li>1টি মার্কার কলম</li><li>1টি USB কেবল</li></ul>',
        ],
        // A set sold as one item with its own stock. Price, weight and the upper age are placeholders until the owner confirms them.
        'zayan-learning-combo-book-lcd-tablet-projector' => [
            'name' => 'Zayan Learning Combo: Intelligence Book, Water Book, LCD Tablet & Projector Flashlight', 'name_bn' => 'জায়ান লার্নিং কম্বো: ইন্টেলিজেন্স বুক, ওয়াটার বুক, এলসিডি ট্যাবলেট ও প্রজেক্টর ফ্ল্যাশলাইট',
            'brand' => 'zayan', 'category' => 'science-learning', 'also' => ['art-craft'], 'age' => [36, 84], 'educational' => true,
            'price' => '2150.00', 'sku' => 'TMB-ZAY-COMBO', 'weight' => 1700,
            'short' => 'Four learning toys in one set: a talking book, a magic water book, an LCD writing tablet and a projector flashlight.', 'short_bn' => 'এক সেটে চারটি শেখার খেলনা: কথা বলা বই, ম্যাজিক ওয়াটার বুক, এলসিডি রাইটিং ট্যাবলেট ও প্রজেক্টর ফ্ল্যাশলাইট।',
            'description' => '<p>Listen, paint, write and light up the wall. This combo puts four learning toys together, so there is something for busy mornings, quiet afternoons and bedtime stories. It makes a ready-made gift too.</p>'
                .'<h3>Zayan Intelligence Book</h3>'
                .'<p>A talking book that says letters, numbers and words out loud.</p>'
                .'<ul><li>Bangla sorborno (vowels) and banjonborno (consonants), English alphabet and Arabic alphabet</li><li>Bangla and English numbers, a calculator and a multiplication table</li><li>Bangla songs, and Bangla and English rhymes</li><li>Animals, birds, fish, vegetables and fruits</li><li>Puzzle matching, plus voice recording and repeating</li></ul>'
                .'<h3>Magic Water Book</h3>'
                .'<ul><li>Colours appear when the page gets wet</li><li>The pen can be filled with water again</li><li>Space, dinosaur and vehicle scenes</li></ul>'
                .'<h3>LCD Writing Tablet</h3>'
                .'<ul><li>For writing and drawing without paper</li><li>Clears with one button</li><li>A slot on the side keeps the stylus safe</li></ul>'
                .'<h3>Projector Flashlight</h3>'
                .'<ul><li>Five picture discs</li><li>Change the disc for new pictures</li><li>Easy for small hands to hold</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 Zayan Intelligence Book with a carry handle</li><li>1 marker pen</li><li>1 USB cable</li><li>1 Zayan Magic Water Book</li><li>1 water pen</li><li>1 LCD writing tablet with stylus</li><li>1 projector flashlight</li><li>5 picture discs</li></ul>',
            'description_bn' => '<p>শোনা, রং করা, লেখা আর দেয়ালে ছবির আলো। এই কম্বোতে চারটি শেখার খেলনা একসঙ্গে, তাই সকালের ব্যস্ততা, বিকেলের অবসর বা ঘুমানোর আগের গল্প, সব সময়ের জন্যই কিছু না কিছু আছে। উপহার হিসেবেও দারুণ।</p>'
                .'<h3>জায়ান ইন্টেলিজেন্স বুক</h3>'
                .'<p>কথা বলা বই, যা বর্ণ, সংখ্যা ও শব্দ উচ্চারণ করে শোনায়।</p>'
                .'<ul><li>বাংলা স্বরবর্ণ ও ব্যঞ্জনবর্ণ, ইংরেজি বর্ণমালা ও আরবি বর্ণমালা</li><li>বাংলা ও ইংরেজি সংখ্যা, ক্যালকুলেটর ও নামতা</li><li>বাংলা গান, বাংলা ও ইংরেজি ছড়া</li><li>পশু, পাখি, মাছ, সবজি ও ফল</li><li>পাজল মেলানো, আর নিজের কথা রেকর্ড করে শোনা</li></ul>'
                .'<h3>ম্যাজিক ওয়াটার বুক</h3>'
                .'<ul><li>পানি দিলেই রং ফুটে ওঠে</li><li>কলমে আবার পানি ভরা যায়</li><li>মহাকাশ, ডাইনোসর ও যানবাহনের দৃশ্য</li></ul>'
                .'<h3>এলসিডি রাইটিং ট্যাবলেট</h3>'
                .'<ul><li>কাগজ ছাড়াই লেখা ও আঁকার জন্য</li><li>এক বোতামেই মুছে যায়</li><li>পাশে স্টাইলাস রাখার খোপ</li></ul>'
                .'<h3>প্রজেক্টর ফ্ল্যাশলাইট</h3>'
                .'<ul><li>5টি ছবির ডিস্ক</li><li>ডিস্ক বদলালেই নতুন ছবি</li><li>ছোট হাতে ধরা সহজ</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>হাতলসহ 1টি জায়ান ইন্টেলিজেন্স বুক</li><li>1টি মার্কার কলম</li><li>1টি USB কেবল</li><li>1টি জায়ান ম্যাজিক ওয়াটার বুক</li><li>1টি পানির কলম</li><li>স্টাইলাসসহ 1টি এলসিডি রাইটিং ট্যাবলেট</li><li>1টি প্রজেক্টর ফ্ল্যাশলাইট</li><li>5টি ছবির ডিস্ক</li></ul>',
            'safety' => 'Contains small parts. Not for children under 3 years. Do not shine the flashlight into eyes.',
            'safety_bn' => 'ছোট অংশ আছে। 3 বছরের কম বয়সী শিশুর জন্য নয়। ফ্ল্যাশলাইটের আলো চোখে ফেলবেন না।',
        ],
        // Price, weight and the upper age are placeholders until the owner confirms them; the box says 18+ months and 1 year warranty.
        'littlestar-smart-learning-cards-talking-flash-cards' => [
            'name' => 'LittleStar Smart Learning Cards: 255 Talking Flash Cards', 'name_bn' => 'লিটলস্টার স্মার্ট লার্নিং কার্ড: 255টি কথা বলা ফ্ল্যাশ কার্ড',
            'brand' => 'littlestar', 'category' => 'flash-cards', 'also' => ['science-learning'], 'age' => [18, 72], 'educational' => true,
            'price' => '1250.00', 'sku' => 'TMB-LIS-CARDS', 'weight' => 900, 'warranty' => 12,
            'short' => '255 two-sided cards and a reader that says each word in Bangla and English, with sounds and rhymes.', 'short_bn' => '255টি দুই পাশের কার্ড ও একটি কার্ড রিডার, যা বাংলা ও ইংরেজিতে শব্দ বলে, সঙ্গে আওয়াজ ও ছড়া।',
            'description' => '<p>Slide in a card, look at the picture and hear the word. The LittleStar card reader says words in Bangla and English, so little ones can listen, repeat and learn new words through play.</p>'
                .'<h3>A big set of cards</h3>'
                .'<ul><li><strong>255 cards:</strong> printed on both sides, for 510 lessons</li><li><strong>5000+ words:</strong> with sounds and rhymes</li><li><strong>42+ topics:</strong> from family to first science</li><li><strong>Autoplay and recording:</strong> both built into the reader</li></ul>'
                .'<h3>Some of the topics</h3>'
                .'<ul><li>Family and the human body</li><li>Bangla, English and Arabic letters, and numbers</li><li>Animals and birds</li><li>Flowers, fruits, vegetables and food</li><li>Days, months and seasons</li><li>Vehicles</li><li>Science and everyday things</li><li>Islamic basics, such as salam and dua</li></ul>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Linking a picture to its word</li><li>Listening and repeating</li><li>First words in Bangla and English</li><li>Careful hand movements, sliding each card in and out</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 card reader</li><li>255 two-sided flash cards</li></ul>',
            'description_bn' => '<p>কার্ড ঢোকাও, ছবি দেখো আর শব্দটি শোনো। লিটলস্টার কার্ড রিডার বাংলা ও ইংরেজিতে শব্দ বলে শোনায়, তাই শিশু খেলতে খেলতে শুনে শুনে নতুন শব্দ শেখে।</p>'
                .'<h3>অনেক কার্ড, অনেক শেখা</h3>'
                .'<ul><li><strong>255টি কার্ড:</strong> দুই পাশেই ছাপা, মোট 510টি লেসন</li><li><strong>5000+ শব্দ:</strong> সঙ্গে আওয়াজ ও ছড়া</li><li><strong>42+ বিষয়:</strong> পরিবার থেকে বিজ্ঞানের প্রথম পাঠ</li><li><strong>অটোপ্লে ও রেকর্ডিং:</strong> দুটিই রিডারে আছে</li></ul>'
                .'<h3>যেসব বিষয় আছে</h3>'
                .'<ul><li>পরিবার ও মানবদেহ</li><li>বাংলা, ইংরেজি ও আরবি বর্ণমালা এবং সংখ্যা</li><li>পশু-পাখি</li><li>ফুল, ফল, শাক-সবজি ও খাদ্য</li><li>দিন, মাস ও ঋতু</li><li>যানবাহন</li><li>বিজ্ঞান ও প্রতিদিনের জিনিস</li><li>সালাম, দোয়াসহ ইসলামের প্রথম পাঠ</li></ul>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>ছবির সঙ্গে শব্দ মেলানো</li><li>মন দিয়ে শোনা ও শুনে বলা</li><li>বাংলা ও ইংরেজিতে প্রথম শব্দ</li><li>কার্ড ঢোকানো ও বের করার মধ্য দিয়ে হাতের সূক্ষ্ম কাজ</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>1টি কার্ড রিডার</li><li>255টি দুই পাশের ফ্ল্যাশ কার্ড</li></ul>',
        ],
        // Price, age and weight are placeholders until the owner confirms them. Sold one box at a time (owner, 2026-12-31).
        'magnetic-lacing-and-fishing-box-toy-set' => [
            'name' => 'Magnetic Lacing and Fishing Box Toy Set', 'name_bn' => 'ম্যাগনেটিক লেসিং ও ফিশিং বক্স খেলনা সেট',
            'category' => 'puzzles-games', 'also' => [], 'age' => [36, 72], 'educational' => true,
            'price' => '850.00', 'sku' => 'TMB-MAG-LACE', 'weight' => 700,
            'short' => 'A wooden box of colourful pieces to fish with a magnetic rod and lace with a cord. Choose Sea Animals, Vegetables or Food.', 'short_bn' => 'চুম্বকের ছিপ দিয়ে তোলা আর দড়ি দিয়ে গাঁথার রঙিন টুকরাসহ কাঠের বক্স। বেছে নিন সামুদ্রিক প্রাণী, সবজি বা খাবার।',
            'description' => '<p>Lower the rod, wait for the click and lift out your catch. Each piece has a shiny metal ball that sticks to the magnetic tip of the cord, so children can fish the pieces out one by one. The same cord is for lacing practice too.</p>'
                .'<h3>Choose your box</h3>'
                .'<ul><li><strong>Sea Animals:</strong> friends such as a whale, a turtle, an octopus, a clownfish and a starfish</li><li><strong>Vegetables:</strong> carrot, corn, tomato, pumpkin, broccoli and more</li><li><strong>Food:</strong> egg, rice, cheese, cake, milk and more</li></ul>'
                .'<p>The price is for one box. The photo with three boxes shows all the choices.</p>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Steady hands and hand-eye coordination</li><li>Patience and focus</li><li>Naming animals, vegetables or food</li><li>Naming and sorting colours</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 wooden tray</li><li>Colourful pieces in the theme you choose</li><li>1 wooden rod</li><li>1 red cord with a magnetic tip</li></ul>',
            'description_bn' => '<p>ছিপ নামাও, চুম্বকে লাগলেই টুকরাটি তুলে আনো। প্রতিটি টুকরায় একটি চকচকে ধাতব বল আছে, যা দড়ির মাথার চুম্বকে আটকে যায়। তাই শিশু একটা একটা করে টুকরা তুলতে পারে। একই দড়ি দিয়ে গাঁথার খেলাও চলে।</p>'
                .'<h3>পছন্দের বক্স বেছে নিন</h3>'
                .'<ul><li><strong>সামুদ্রিক প্রাণী:</strong> তিমি, কচ্ছপ, অক্টোপাস, ক্লাউনফিশ, তারা মাছ ও আরও বন্ধু</li><li><strong>সবজি:</strong> গাজর, ভুট্টা, টমেটো, কুমড়া, ব্রকলি ও আরও অনেক কিছু</li><li><strong>খাবার:</strong> ডিম, ভাত, চিজ, কেক, দুধ ও আরও অনেক কিছু</li></ul>'
                .'<p>দাম একটি বক্সের। তিনটি বক্সের ছবিতে সব কটি থিম দেখানো হয়েছে।</p>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>হাত স্থির রাখা এবং চোখ ও হাতের সমন্বয়</li><li>ধৈর্য ও মনোযোগ</li><li>প্রাণী, সবজি বা খাবারের নাম জানা</li><li>রঙের নাম জানা ও রং ধরে সাজানো</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>1টি কাঠের ট্রে</li><li>বেছে নেওয়া থিমের রঙিন টুকরা</li><li>1টি কাঠের ছিপ</li><li>মাথায় চুম্বক লাগানো 1টি লাল দড়ি</li></ul>',
            'safety' => 'Contains small parts, a magnet and a long cord. Not for children under 3 years. Use with an adult nearby. Swallowed magnets can cause serious injury: get medical help at once.',
            'safety_bn' => 'ছোট অংশ, চুম্বক ও লম্বা দড়ি আছে। 3 বছরের কম বয়সী শিশুর জন্য নয়। বড়দের নজরদারিতে খেলতে দিন। চুম্বক গিলে ফেললে গুরুতর ক্ষতি হতে পারে: সঙ্গে সঙ্গে চিকিৎসকের কাছে নিন।',
            'variants' => [
                ['values' => ['theme' => 'sea-animals'], 'price' => '850.00', 'default' => true],
                ['values' => ['theme' => 'vegetables'], 'price' => '850.00'],
                ['values' => ['theme' => 'food'], 'price' => '850.00'],
            ],
        ],
        // Price, weight and the upper age are placeholders until the owner confirms them; the box says 3+ and names no brand.
        'mini-projector-flashlight-3-picture-discs' => [
            'name' => 'Mini Projector Flashlight with 3 Picture Discs', 'name_bn' => 'মিনি প্রজেক্টর ফ্ল্যাশলাইট ও 3টি ছবির ডিস্ক',
            'category' => 'science-learning', 'also' => [], 'age' => [36, 84], 'educational' => true,
            'price' => '450.00', 'sku' => 'TMB-MIN-PROJ', 'weight' => 300,
            'short' => 'A small flashlight that shines 24 colourful pictures on the wall, with three picture discs.', 'short_bn' => 'দেয়ালে 24টি রঙিন ছবি ফেলার ছোট ফ্ল্যাশলাইট, সঙ্গে 3টি ছবির ডিস্ক।',
            'description' => '<p>Turn down the lights, slide in a disc and watch a picture glow on the wall. The Mini Projector makes bedtime stories more fun: pick a picture, then make up a story about it together.</p>'
                .'<h3>Three discs, 24 pictures</h3>'
                .'<ul><li>Eight small pictures on every disc</li><li>Turn the disc to change the picture</li><li>Pictures such as an elephant, an aeroplane, pineapples, a bee, a dinosaur and a clownfish</li></ul>'
                .'<h3>Simple to use</h3>'
                .'<ul><li>Slide a disc into the slot below the yellow lens</li><li>Push the yellow switch to turn on the light</li><li>Point it at a plain wall in a dark room</li></ul>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Naming animals, fruits and vehicles</li><li>Telling stories and using new words</li><li>Curiosity about light and pictures</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 mini projector flashlight</li><li>3 picture discs</li></ul>',
            'description_bn' => '<p>ঘরের আলো কমাও, একটি ডিস্ক ঢোকাও, আর দেয়ালে ফুটে উঠবে রঙিন ছবি। ঘুমানোর আগের গল্প হবে আরও মজার: একটি ছবি বেছে নাও, তারপর সবাই মিলে সেটি নিয়ে গল্প বানাও।</p>'
                .'<h3>3টি ডিস্কে 24টি ছবি</h3>'
                .'<ul><li>প্রতিটি ডিস্কে আটটি ছোট ছবি</li><li>ডিস্ক ঘোরালেই ছবি বদলায়</li><li>হাতি, উড়োজাহাজ, আনারস, মৌমাছি, ডাইনোসর ও ক্লাউনফিশের মতো ছবি</li></ul>'
                .'<h3>ব্যবহার করা সহজ</h3>'
                .'<ul><li>হলুদ লেন্সের নিচের খোপে ডিস্ক ঢোকাও</li><li>হলুদ সুইচ ঠেলে আলো জ্বালাও</li><li>অন্ধকার ঘরে খালি দেয়ালের দিকে ধরো</li></ul>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>প্রাণী, ফল ও যানবাহনের নাম</li><li>গল্প বলা ও নতুন শব্দ ব্যবহার করা</li><li>আলো ও ছবি নিয়ে কৌতূহল</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>1টি মিনি প্রজেক্টর ফ্ল্যাশলাইট</li><li>3টি ছবির ডিস্ক</li></ul>',
            'safety' => 'Contains small parts. Not for children under 3 years. Do not shine the flashlight into eyes.',
            'safety_bn' => 'ছোট অংশ আছে। 3 বছরের কম বয়সী শিশুর জন্য নয়। ফ্ল্যাশলাইটের আলো চোখে ফেলবেন না।',
        ],
        // Price, weight and the upper age are placeholders until the owner confirms them. Size and the bump-and-go drive come from
        // another shop's listing of the same toy (rokomari.com/product/507513, 2027-01-02). That listing says 3 AA batteries; the owner's
        // car comes with a rechargeable battery installed, charged with a phone's Type-C charger (owner, 2027-01-02).
        'yj-toys-concept-racing-car-musical-light-up-gears' => [
            'name' => 'YJ Toys Concept Racing Car with Music, Lights and Moving Gears', 'name_bn' => 'মিউজিক, লাইট ও ঘুরন্ত গিয়ারসহ YJ টয়েজ কনসেপ্ট রেসিং কার',
            'brand' => 'yj-toys', 'category' => 'cars-rc', 'also' => [], 'age' => [36, 96], 'educational' => true,
            'price' => '599.00', 'sku' => 'TMB-YJT-RACER', 'weight' => 350,
            'short' => 'A see-through racing car with colourful moving gears, flashing lights and music. It bumps, turns and drives on by itself. The rechargeable battery is already installed: charge it with a mobile Type-C charger.', 'short_bn' => 'রঙিন ঘুরন্ত গিয়ার, ঝলমলে আলো আর মিউজিকসহ স্বচ্ছ রেসিং কার। ধাক্কা লাগলে নিজেই ঘুরে আবার চলে। রিচার্জেবল ব্যাটারি লাগানোই আছে, মোবাইলের Type-C চার্জার দিয়েই চার্জ হয়।',
            'description' => '<p>What makes a car go? Here, children can look right through the clear body and see. Turn it on and the colourful gears spin, the lights glow and the music plays as the car sets off across the floor.</p>'
                .'<h3>Why children love it</h3>'
                .'<ul><li><strong>See-through body:</strong> watch the orange, pink, green and blue gears at work</li><li><strong>Bump and go:</strong> when it hits something, it turns and drives off another way</li><li><strong>360° turns:</strong> it spins and changes direction by itself</li><li><strong>Lights and music:</strong> a colourful show that looks best in a dim room</li><li><strong>No remote needed:</strong> turn it on, put it down and follow it</li></ul>'
                .'<h3>Rechargeable battery already installed</h3>'
                .'<p>No batteries to buy and none to fit. The rechargeable battery is already in the car, and it charges with the same Type-C charger you use for your mobile phone. When the car slows down, charge it and play again.</p>'
                .'<ul><li>An adult should plug in and unplug the charger</li><li>Turn the car off before charging, and do not play with it while it charges</li><li>Charge it on a hard, dry surface, and unplug it when it is full</li><li>Do not use a damaged cable or charger</li></ul>'
                .'<h3>What children practise</h3>'
                .'<ul><li>Curiosity about how gears and machines move</li><li>Following a moving toy with their eyes</li><li>Guessing which way the car will turn next</li><li>Naming colours</li></ul>'
                .'<h3>Good to know</h3>'
                .'<ul><li><strong>Size:</strong> about 20.5 × 8.5 × 6 cm</li><li><strong>Material:</strong> plastic</li><li><strong>Power:</strong> rechargeable battery, already installed</li><li><strong>Charging:</strong> mobile Type-C charger</li><li><strong>Best on:</strong> a smooth, flat indoor floor, away from stairs and water</li></ul>'
                .'<h3>In the box</h3>'
                .'<ul><li>1 Concept Racing car with its rechargeable battery installed</li></ul>',
            'description_bn' => '<p>গাড়ি চলে কীভাবে? এই গাড়ির স্বচ্ছ বডির ভেতর দিয়ে শিশু নিজেই তা দেখতে পায়। চালু করলেই রঙিন গিয়ার ঘোরে, আলো জ্বলে, মিউজিক বাজে, আর গাড়ি ছুটে চলে মেঝেজুড়ে।</p>'
                .'<h3>শিশুরা কেন ভালোবাসে</h3>'
                .'<ul><li><strong>স্বচ্ছ বডি:</strong> ভেতরে কমলা, গোলাপি, সবুজ ও নীল গিয়ারের কাজ দেখা যায়</li><li><strong>বাম্প অ্যান্ড গো:</strong> কোথাও ধাক্কা লাগলে নিজেই ঘুরে অন্য দিকে চলে</li><li><strong>360° ঘোরে:</strong> নিজে নিজেই ঘোরে ও দিক বদলায়</li><li><strong>আলো ও মিউজিক:</strong> কম আলোর ঘরে দেখতে সবচেয়ে সুন্দর</li><li><strong>রিমোট লাগে না:</strong> চালু করে মেঝেতে ছেড়ে দিলেই হলো</li></ul>'
                .'<h3>রিচার্জেবল ব্যাটারি লাগানোই আছে</h3>'
                .'<p>আলাদা ব্যাটারি কেনা বা লাগানোর ঝামেলা নেই। গাড়ির ভেতরেই রিচার্জেবল ব্যাটারি আছে, আর মোবাইলের Type-C চার্জার দিয়েই তা চার্জ হয়। গাড়ির গতি কমে এলে চার্জ দিন, তারপর আবার খেলা শুরু।</p>'
                .'<ul><li>চার্জার লাগানো ও খোলার কাজ বড়রা করবেন</li><li>চার্জ দেওয়ার আগে গাড়ি বন্ধ করুন, চার্জের সময় খেলতে দেবেন না</li><li>শক্ত ও শুকনো জায়গায় রেখে চার্জ দিন, চার্জ পূর্ণ হলে খুলে ফেলুন</li><li>নষ্ট কেবল বা চার্জার ব্যবহার করবেন না</li></ul>'
                .'<h3>খেলতে খেলতে যা শেখে</h3>'
                .'<ul><li>গিয়ার ও যন্ত্র কীভাবে চলে, তা নিয়ে কৌতূহল</li><li>চলন্ত খেলনা চোখ দিয়ে অনুসরণ করা</li><li>গাড়ি এবার কোন দিকে ঘুরবে, তা আন্দাজ করা</li><li>রঙের নাম</li></ul>'
                .'<h3>জেনে রাখুন</h3>'
                .'<ul><li><strong>মাপ:</strong> প্রায় 20.5 × 8.5 × 6 সেমি</li><li><strong>উপাদান:</strong> প্লাস্টিক</li><li><strong>পাওয়ার:</strong> রিচার্জেবল ব্যাটারি, লাগানোই আছে</li><li><strong>চার্জ:</strong> মোবাইলের Type-C চার্জার</li><li><strong>যেখানে ভালো চলে:</strong> ঘরের মসৃণ ও সমান মেঝেতে, সিঁড়ি ও পানি থেকে দূরে</li></ul>'
                .'<h3>বক্সে যা আছে</h3>'
                .'<ul><li>রিচার্জেবল ব্যাটারি লাগানো 1টি কনসেপ্ট রেসিং কার</li></ul>',
            'safety' => 'Contains small parts. Not for children under 3 years. An adult should charge the car. Do not play with it while it is charging, and keep it away from water.',
            'safety_bn' => 'ছোট অংশ আছে। 3 বছরের কম বয়সী শিশুর জন্য নয়। গাড়ি চার্জ দেওয়ার কাজ বড়রা করবেন। চার্জের সময় খেলতে দেবেন না এবং পানি থেকে দূরে রাখুন।',
        ],
    ];

    /** Opening on-hand for every demo variant unless DEMO_STOCK says otherwise. */
    public const int DEMO_STOCK_DEFAULT = 24;

    /**
     * Opening stock exceptions (P4-CRT-05), so the storefront shows every stock state:
     * an int applies to every variant of the product; a map is keyed by the variant's
     * values (`attribute:value`, comma-joined in attribute-slug order). The microscope
     * is sold out (listing "Out of stock", PDP Notify me); the Barbie doll is low
     * ("Only 3 left"); one LEGO combination and one slide colour are sold out while
     * their siblings are not (VariantSelector "Unavailable").
     *
     * @var array<string, int|array<string, int>>
     */
    public const array DEMO_STOCK = [
        'clementoni-galileo-my-first-microscope' => 0,
        'barbie-dreamhouse-pool-party-doll' => 3,
        'lego-classic-creative-bricks-484' => ['packaging:tub,set:484-pcs' => 0, 'packaging:box,set:484-pcs' => 9],
        'little-tikes-first-slide' => ['color:pink' => 0],
        'bruder-man-tga-dump-truck' => 5,
    ];

    /** C1.1 "Bestseller" (top 8 by units sold), in rank order: the featured products. */
    private const array BESTSELLERS = [
        'hot-wheels-10-car-gift-pack', 'lego-classic-creative-bricks-484', 'play-doh-rainbow-starter-10-pack',
        'fisher-price-smart-stages-puppy', 'crayola-washable-super-tips-20-markers', 'mideer-wooden-shape-sorting-puzzle',
        'hape-pound-tap-bench-xylophone', 'rubiks-cube-3x3-original',
    ];

    /** C1.1 "New" (added in the last 21 days), newest first; then the owner's own products. */
    private const array NEW_ARRIVALS = [
        'clementoni-galileo-my-first-microscope', 'bruder-man-tga-dump-truck', 'melissa-doug-wooden-doctor-kit',
        'intex-dinosaur-inflatable-kids-pool', 'huanger-baby-activity-gym-play-mat', 'winfun-baby-walker-push-car',
        'little-tikes-first-slide', 'barbie-dreamhouse-pool-party-doll', 'animal-shaped-tower-wooden-stacking-toy',
        'education-board-whiteboard-blackboard', 'geometric-four-column-set-wooden-shape-sorter', 'nine-hole-shape-cage-wooden-shape-sorter',
        'zayan-intelligence-book-magic-water-book', 'zayan-learning-combo-book-lcd-tablet-projector',
        'littlestar-smart-learning-cards-talking-flash-cards', 'magnetic-lacing-and-fishing-box-toy-set',
        'mini-projector-flashlight-3-picture-discs', 'yj-toys-concept-racing-car-musical-light-up-gears',
    ];

    /**
     * The demo's own variant axes (C1.2) — not reference data, so they live here
     * rather than in CatalogReferenceSeeder. attribute slug → [name, name_bn, type,
     * values [value, value_bn, slug, hex?]].
     *
     * @var array<string, array{string, string, AttributeType, list<array{0: string, 1: string, 2: string, 3?: string}>}>
     */
    private const array DEMO_ATTRIBUTES = [
        'color' => ['Color', 'রং', AttributeType::Color, [
            ['Red & Blue', 'লাল-নীল', 'red-blue', '#E53935'],
            ['Green & Yellow', 'সবুজ-হলুদ', 'green-yellow', '#43A047'],
        ]],
        'set' => ['Set', 'সেট', AttributeType::Select, [
            ['90 pcs', '90 পিস', '90-pcs'], ['213 pcs', '213 পিস', '213-pcs'], ['484 pcs', '484 পিস', '484-pcs'],
            ['5 cars', '5টি', '5-cars'], ['10 cars', '10টি', '10-cars'], ['20 cars', '20টি', '20-cars'],
            ['12 markers', '12টি', '12-markers'], ['20 markers', '20টি', '20-markers'], ['50 markers', '50টি', '50-markers'],
        ]],
        'packaging' => ['Packaging', 'প্যাকিং', AttributeType::Select, [
            ['Box', 'বক্স', 'box'], ['Tub', 'টাব', 'tub'],
        ]],
        'theme' => ['Theme', 'থিম', AttributeType::Select, [
            ['Sea Animals', 'সামুদ্রিক প্রাণী', 'sea-animals'], ['Vegetables', 'সবজি', 'vegetables'], ['Food', 'খাবার', 'food'],
        ]],
    ];

    /**
     * [source slug, target slug, type, reason]. Upsell targets cost more (rule 25c).
     *
     * @var list<array{string, string, RelationType, string}>
     */
    private const array RELATIONS = [
        ['hot-wheels-10-car-gift-pack', 'bruder-man-tga-dump-truck', RelationType::Upsell, 'Car fans step up to a 1:16 truck.'],
        ['mideer-wooden-shape-sorting-puzzle', 'lego-classic-creative-bricks-484', RelationType::AgeProgression, 'Shape sorting at 18–48m, LEGO Classic from 4 years.'],
        ['huanger-baby-activity-gym-play-mat', 'fisher-price-smart-stages-puppy', RelationType::AgeProgression, 'Play gym to 12m, Smart Stages from 6m.'],
        ['play-doh-rainbow-starter-10-pack', 'crayola-washable-super-tips-20-markers', RelationType::CrossSell, 'Rainy-day art table.'],
        // Upsells: a bigger version of the same kind of play.
        ['mideer-wooden-shape-sorting-puzzle', 'hape-pound-tap-bench-xylophone', RelationType::Upsell, 'From sorting shapes to a pound-and-play bench.'],
        ['hape-pound-tap-bench-xylophone', 'fisher-price-smart-stages-puppy', RelationType::Upsell, 'More songs and learning modes.'],
        ['huanger-baby-activity-gym-play-mat', 'winfun-baby-walker-push-car', RelationType::Upsell, 'From tummy time to first steps.'],
        ['barbie-dreamhouse-pool-party-doll', 'melissa-doug-wooden-doctor-kit', RelationType::Upsell, 'A full pretend-play set.'],
        ['intex-dinosaur-inflatable-kids-pool', 'little-tikes-first-slide', RelationType::Upsell, 'The backyard, levelled up.'],
        ['rubiks-cube-3x3-original', 'lego-classic-creative-bricks-484', RelationType::Upsell, 'Puzzle hands, bigger builds.'],
        ['crayola-washable-super-tips-20-markers', 'play-doh-rainbow-starter-10-pack', RelationType::Upsell, 'Art table, now in 3D.'],
        // Cross-sells: toys that play well together.
        ['lego-classic-creative-bricks-484', 'hot-wheels-10-car-gift-pack', RelationType::CrossSell, 'Build a town, then race through it.'],
        ['lego-classic-creative-bricks-484', 'rubiks-cube-3x3-original', RelationType::CrossSell, 'Another hands-on brain teaser.'],
        ['hot-wheels-10-car-gift-pack', 'lego-classic-creative-bricks-484', RelationType::CrossSell, 'Build the garage for the cars.'],
        ['bruder-man-tga-dump-truck', 'hot-wheels-10-car-gift-pack', RelationType::CrossSell, 'A fleet for the truck.'],
        ['barbie-dreamhouse-pool-party-doll', 'intex-dinosaur-inflatable-kids-pool', RelationType::CrossSell, 'A real pool party.'],
        ['intex-dinosaur-inflatable-kids-pool', 'barbie-dreamhouse-pool-party-doll', RelationType::CrossSell, 'Pool party, doll included.'],
        ['little-tikes-first-slide', 'intex-dinosaur-inflatable-kids-pool', RelationType::CrossSell, 'Summer backyard set.'],
        ['winfun-baby-walker-push-car', 'hape-pound-tap-bench-xylophone', RelationType::CrossSell, 'Same age, more play.'],
        ['fisher-price-smart-stages-puppy', 'mideer-wooden-shape-sorting-puzzle', RelationType::CrossSell, 'Early learning pair.'],
        ['mideer-wooden-shape-sorting-puzzle', 'fisher-price-smart-stages-puppy', RelationType::CrossSell, 'Early learning pair.'],
        ['melissa-doug-wooden-doctor-kit', 'barbie-dreamhouse-pool-party-doll', RelationType::CrossSell, 'A patient for the doctor.'],
        ['clementoni-galileo-my-first-microscope', 'rubiks-cube-3x3-original', RelationType::CrossSell, 'For curious minds.'],
        ['rubiks-cube-3x3-original', 'clementoni-galileo-my-first-microscope', RelationType::CrossSell, 'For curious minds.'],
    ];

    /**
     * Extra gallery shots per SKU (`NN-{SKU}.{n}.png`, n = 2, 3, …): demo frames derived from the
     * product's own photo (a close-up crop, the photo on a pastel card) so the gallery and the
     * card's hover photo have something to show. Appended after the primary, never primary.
     * The owner's own products use the owner's other photos. A shot of one choice names that
     * choice's value slug, so the photo belongs to its variant.
     *
     * @var array<string, list<array{0: int, 1: string, 2: string, 3?: string}>> SKU → [shot, alt suffix, Bangla alt suffix, variant value slug?]
     */
    public const array GALLERY = [
        'TMB-LEG-CL484' => [[2, 'close-up', 'কাছ থেকে'], [3, 'product shot', 'পণ্যের ছবি']],
        'TMB-FIS-SSPUP' => [[2, 'close-up', 'কাছ থেকে'], [3, 'product shot', 'পণ্যের ছবি']],
        'TMB-HOT-10PK' => [[2, 'close-up', 'কাছ থেকে'], [3, 'product shot', 'পণ্যের ছবি']],
        'TMB-HAP-PTB' => [[2, 'close-up', 'কাছ থেকে'], [3, 'product shot', 'পণ্যের ছবি']],
        'TMB-BAR-DHPP' => [[2, 'close-up', 'কাছ থেকে'], [3, 'product shot', 'পণ্যের ছবি']],
        'TMB-ANI-TOWER' => [[2, 'a child placing the frog on its tower', 'একটি শিশু টাওয়ারে ব্যাঙের মুখ বসাচ্ছে']],
        'TMB-EDU-BOARD' => [
            [2, 'the whiteboard side with letter and number tiles', 'অক্ষর ও সংখ্যার টাইলসহ হোয়াইটবোর্ডের পাশ'],
            [3, 'close-up of the sum blocks, clock and abacus', 'অঙ্কের ব্লক, ঘড়ি ও অ্যাবাকাস কাছ থেকে'],
            [4, 'a child placing a letter tile on the whiteboard', 'একটি শিশু হোয়াইটবোর্ডে অক্ষরের টাইল বসাচ্ছে'],
            [5, 'a child drawing on the blackboard with chalk', 'একটি শিশু চক দিয়ে ব্ল্যাকবোর্ডে আঁকছে'],
        ],
        'TMB-GEO-4COL' => [[2, 'a child stacking the circles on their post', 'একটি শিশু খুঁটিতে বৃত্তগুলো সাজাচ্ছে']],
        'TMB-NIN-CAGE' => [[2, 'a child posting the star through the top', 'একটি শিশু ওপরের ছিদ্র দিয়ে তারা ফেলছে']],
        'TMB-ZAY-COMBO' => [
            [2, 'the LCD writing tablet with its stylus', 'স্টাইলাসসহ এলসিডি রাইটিং ট্যাবলেট'],
            [3, 'the projector flashlight and five picture discs', 'প্রজেক্টর ফ্ল্যাশলাইট ও 5টি ছবির ডিস্ক'],
            [4, 'the Intelligence Book with its box, marker and USB cable', 'বক্স, মার্কার ও USB কেবলসহ ইন্টেলিজেন্স বুক'],
            [5, 'the Magic Water Book and water pen', 'ম্যাজিক ওয়াটার বুক ও পানির কলম'],
        ],
        'TMB-LIS-CARDS' => [
            [2, 'a child playing with the card reader beside the box', 'বক্সের পাশে একটি শিশু কার্ড রিডার নিয়ে খেলছে'],
            [3, 'the card reader and twelve of the card topics', 'কার্ড রিডার ও কার্ডের বারোটি বিষয়'],
        ],
        'TMB-MAG-LACE' => [
            [2, 'a child lifting a whale with the magnetic rod', 'একটি শিশু চুম্বকের ছিপ দিয়ে তিমি তুলছে'],
            [3, 'the Sea Animals box', 'সামুদ্রিক প্রাণীর বক্স', 'sea-animals'],
            [4, 'the Vegetables box', 'সবজির বক্স', 'vegetables'],
            [5, 'the Food box', 'খাবারের বক্স', 'food'],
        ],
        'TMB-MIN-PROJ' => [
            [2, 'a hand shining an elephant picture on the wall', 'হাতে ধরে দেয়ালে হাতির ছবি ফেলা হচ্ছে'],
            [3, 'the flashlight and six sample pictures', 'ফ্ল্যাশলাইট ও ছয়টি নমুনা ছবি'],
        ],
        'TMB-YJT-RACER' => [[2, 'the car beside its box', 'বক্সের পাশে গাড়িটি']],
    ];

    private ?CarbonImmutable $now = null;

    public function run(): void
    {
        $this->ensurePrerequisites();
        $withImages = self::imagesEnabled();

        Event::fakeFor(function () use ($withImages): void {
            $create = app(CreateProduct::class);

            foreach (self::PRODUCTS as $slug => $p) {
                $product = Product::withTrashed()->where('slug', $slug)->first();

                // Its slug was changed in admin: the SKU still says it is here, so it is left alone.
                if ($product === null && ProductVariant::query()->where('sku', $p['sku'])->exists()) {
                    continue;
                }

                if ($product === null) {
                    $product = $create->handle($this->document($slug));
                    $this->finish($product, $slug);
                }

                if ($withImages && ! $product->trashed()) {
                    if (! $product->images()->exists()) {
                        $this->attachImage($product, $p['sku'], $p['name'], $p['name_bn']);
                    }
                    // Gallery shots: shot n is added while the product has fewer than n images.
                    foreach (self::GALLERY[$p['sku']] ?? [] as $row) {
                        [$shot, $alt, $altBn] = $row;
                        if ($product->images()->count() < $shot) {
                            $this->attachImage($product, $p['sku'], "{$p['name']} — {$alt}", "{$p['name_bn']} — {$altBn}", $shot, $row[3] ?? null);
                        }
                    }
                }

                $this->openingStock($product, $slug);
            }

            $this->relations();
        }, [ProductChanged::class, StockLevelChanged::class, ProductListingChanged::class]);

        // Those events were faked, so the listing projection (audit A-2) is rebuilt here.
        app(ListingStats::class)->rebuild(announce: false);
    }

    /** `media.demo_seed_images`, or — unset — on in `local` only. */
    public static function imagesEnabled(): bool
    {
        $flag = config('media.demo_seed_images');

        if ($flag === null || $flag === '') {
            return app()->environment('local');
        }

        return filter_var($flag, FILTER_VALIDATE_BOOL);
    }

    /**
     * Attach the Figma photo for `$sku` as the product's image through the real upload
     * pipeline (UploadProductImage: content sniffing, payload scan, re-encode, private
     * master), with alt text in both languages, and generate its renditions
     * synchronously — the queue connection is `sync` for the call, so the after-commit
     * job runs before it returns.
     *
     * The exports carry a C2PA Content Credentials chunk (`caBX`) whose manifest embeds
     * an SVG icon, which the pipeline's payload scan rightly refuses. The upload is a
     * temporary copy with that one chunk dropped — every other chunk, and so every
     * pixel, byte-identical; the pipeline's re-encode strips all metadata anyway. The
     * source files are left untouched.
     */
    public function attachImage(Product $product, string $sku, string $alt, string $altBn, ?int $shot = null, ?string $valueSlug = null): ProductImage
    {
        $suffix = $shot === null ? '' : ".{$shot}";
        $files = glob(base_path(self::IMAGE_DIR)."/*-{$sku}{$suffix}.png") ?: [];

        if (count($files) !== 1) {
            throw new RuntimeException("Expected one Figma export for [{$sku}{$suffix}] in ".self::IMAGE_DIR.', found '.count($files).'.');
        }

        $upload = self::withoutContentCredentials($files[0]);
        $previous = config('queue.default');
        config(['queue.default' => 'sync']);

        try {
            $image = app(UploadProductImage::class)->handle($product, $upload, [
                'alt_text' => $alt,
                'alt_text_bn' => $altBn,
                'variant_id' => $valueSlug === null ? null : $product->variants()->whereHas('attributeValues', fn ($q) => $q->where('slug', $valueSlug))->value('id'),
                'filename' => str_replace('-01.webp', sprintf('-%02d.webp', $shot ?? 1), self::MEDIA_FILENAMES[$sku] ?? 'toy-photo-01.webp'),
            ]);
        } finally {
            config(['queue.default' => $previous]);
            @unlink($upload);
        }

        return $image->refresh();
    }

    /** A temp copy of a PNG without its `caBX` (C2PA) chunks. */
    private static function withoutContentCredentials(string $path): string
    {
        $bytes = (string) file_get_contents($path);
        $signature = "\x89PNG\r\n\x1A\n";

        if (! str_starts_with($bytes, $signature)) {
            throw new RuntimeException("[{$path}] is not a PNG.");
        }

        $out = $signature;
        $offset = 8;
        $total = strlen($bytes);

        while ($offset + 12 <= $total) {
            /** @var array{1: int} $length */
            $length = unpack('N', substr($bytes, $offset, 4));
            $chunk = substr($bytes, $offset, 12 + $length[1]);

            if (substr($chunk, 4, 4) !== 'caBX') {
                $out .= $chunk;
            }

            $offset += 12 + $length[1];
        }

        $temp = tempnam(sys_get_temp_dir(), 'tmb-demo-');

        if ($temp === false || file_put_contents($temp, $out) === false) {
            throw new RuntimeException('Could not write a temporary demo image.');
        }

        return $temp;
    }

    private function ensurePrerequisites(): void
    {
        if (! ProductAttributeValue::query()->whereHas('attribute', fn ($q) => $q->where('slug', 'size'))->exists()) {
            $this->call(CatalogReferenceSeeder::class);
        }
        if (! Category::query()->where('slug', 'lego-sets')->exists()) {
            $this->call(CategoryDemoSeeder::class);
        }
        (new BrandDemoSeeder)->addMissing();

        $this->ensureAttributes();
    }

    /** Adds the demo axes; idempotent on slug, appending after existing values. */
    private function ensureAttributes(): void
    {
        $nextPosition = (int) ProductAttribute::query()->max('position') + 1;

        foreach (self::DEMO_ATTRIBUTES as $slug => [$name, $nameBn, $type, $values]) {
            $attribute = ProductAttribute::query()->firstOrCreate(['slug' => $slug], [
                'name' => $name, 'name_bn' => $nameBn, 'type' => $type,
                'is_variant_defining' => true, 'is_filterable' => true, 'position' => $nextPosition++,
            ]);

            foreach ($values as $value) {
                ProductAttributeValue::query()->firstOrCreate(['attribute_id' => $attribute->id, 'slug' => $value[2]], [
                    'value' => $value[0], 'value_bn' => $value[1], 'color_hex' => $value[3] ?? null,
                    'position' => (int) ProductAttributeValue::query()->where('attribute_id', $attribute->id)->max('position') + 1,
                ]);
            }
        }
    }

    private function document(string $slug): ProductData
    {
        $p = self::PRODUCTS[$slug];
        $categoryIds = array_map(self::categoryId(...), [$p['category'], ...$p['also']]);
        $price = Money::of($p['price']);

        $options = [];
        $variants = [];
        $variable = isset($p['variants']);

        if ($variable) {
            /** @var array<string, array<string, ProductAttributeValue>> $axes attribute slug → value slug → value */
            $axes = [];
            foreach ($p['variants'] as $row) {
                $values = [];
                foreach ($row['values'] as $attributeSlug => $valueSlug) {
                    $values[] = $axes[$attributeSlug][$valueSlug] ??= self::value($attributeSlug, $valueSlug);
                }

                $rowPrice = Money::of($row['price']);
                $variants[] = new VariantData(
                    attributeValueIds: array_map(static fn (ProductAttributeValue $v): int => $v->id, $values),
                    sku: isset($row['default']) ? $p['sku'] : null,
                    price: $rowPrice,
                    compareAtPrice: isset($row['compare_at']) ? Money::of($row['compare_at']) : null,
                    costPrice: $rowPrice->percentage(70),
                    weightGrams: $p['weight'],
                );
            }

            foreach ($axes as $values) {
                $first = reset($values);
                $options[] = new VariantOptionData($first->attribute_id, array_values(array_map(static fn (ProductAttributeValue $v): int => $v->id, $values)));
            }
        } else {
            $variants[] = new VariantData(
                sku: $p['sku'],
                price: $price,
                compareAtPrice: isset($p['compare_at']) ? Money::of($p['compare_at']) : null,
                costPrice: $price->percentage(70),
                weightGrams: $p['weight'],
            );
        }

        $underThree = $p['age'][0] < 36;

        return new ProductData(
            name: $p['name'],
            type: $variable ? ProductType::Variable : ProductType::Simple,
            primaryCategoryId: $categoryIds[0],
            categoryIds: $categoryIds,
            nameBn: $p['name_bn'],
            slug: $slug,
            brandId: isset($p['brand']) ? self::brandId($p['brand']) : null,
            shortDescription: $p['short'],
            shortDescriptionBn: $p['short_bn'],
            description: $p['description'] ?? $p['short'].' Safe, durable and tested for children in the stated age range.',
            descriptionBn: $p['description_bn'] ?? $p['short_bn'].' নির্ধারিত বয়সের শিশুদের জন্য নিরাপদ ও টেকসই।',
            ageMinMonths: $p['age'][0],
            ageMaxMonths: $p['age'][1],
            isEducational: $p['educational'] ?? false,
            warrantyMonths: $p['warranty'] ?? null,
            // A11: under 3 → the supervision line; 3+ → the small-parts warning.
            safetyNote: $p['safety'] ?? ($underThree ? 'Small parts — not for under 3 without supervision.' : 'Contains small parts. Not for children under 3 years.'),
            safetyNoteBn: $p['safety_bn'] ?? ($underThree ? '3 বছরের নিচে ছোট অংশ — বড়দের নজরদারি দরকার।' : 'ছোট অংশ আছে। 3 বছরের কম বয়সী শিশুর জন্য নয়।'),
            status: ProductStatus::Active,
            isFeatured: in_array($slug, self::BESTSELLERS, true),
            publishedAt: $this->publishedAt($slug),
            options: $options,
            variants: $variants,
            variantDefaults: $variable ? new VariantDefaultsData(price: $price, costPrice: $price->percentage(70), weightGrams: $p['weight']) : null,
            relations: null,
        );
    }

    /**
     * "New" products: 1–8 days ago, newest first. Everything else: 30+ days ago, with
     * the bestsellers most recent among them, so the `featured` sort (is_featured,
     * then published_at desc) lists them in bestseller rank.
     */
    private function publishedAt(string $slug): CarbonImmutable
    {
        $now = $this->now ??= CarbonImmutable::now()->startOfMinute();
        $new = array_search($slug, self::NEW_ARRIVALS, true);

        if ($new !== false) {
            return $now->subDays($new + 1);
        }

        $older = [...self::BESTSELLERS, ...array_values(array_diff(array_keys(self::PRODUCTS), self::BESTSELLERS, self::NEW_ARRIVALS))];

        return $now->subDays(30 + (int) array_search($slug, $older, true));
    }

    /**
     * After the write: the spec's default variant becomes the default (VariantMatrix
     * picks the first combination; it keeps the current default on every later
     * write), and the C1 rating aggregate is set — demo data, as no reviews exist yet.
     */
    private function finish(Product $product, string $slug): void
    {
        $p = self::PRODUCTS[$slug];

        ProductVariant::query()->where('product_id', $product->id)->update(['is_default' => false]);
        ProductVariant::query()->where('product_id', $product->id)->where('sku', $p['sku'])->update(['is_default' => true]);

        if (isset($p['rating'])) {
            Product::query()->whereKey($product->id)->update(['rating_avg' => $p['rating'][0], 'rating_count' => $p['rating'][1]]);
        }
    }

    /**
     * Opening stock through the inventory ledger (an `opening_balance` movement per
     * variant), so demo stock obeys the same invariant as real stock. Recorded once per
     * variant; re-seeding leaves existing stock alone.
     */
    private function openingStock(Product $product, string $slug): void
    {
        $rule = self::DEMO_STOCK[$slug] ?? self::DEMO_STOCK_DEFAULT;

        $quantities = [];
        foreach ($product->variants()->with('attributeValues.attribute')->get() as $variant) {
            if (is_int($rule)) {
                $quantities[$variant->id] = $rule;

                continue;
            }

            $key = $variant->attributeValues
                ->map(fn (ProductAttributeValue $v): string => $v->attribute->slug.':'.$v->slug)
                ->sort()
                ->implode(',');
            $quantities[$variant->id] = $rule[$key] ?? self::DEMO_STOCK_DEFAULT;
        }

        app(RecordOpeningStock::class)->handle($product, $quantities);
    }

    /**
     * Relations go in a second pass, once every target exists. Additive: a product gains the
     * seeded pairs it lacks; pairs already there (seeded or curated in admin) are kept as they are.
     */
    private function relations(): void
    {
        $writer = app(ProductRelationsWriter::class);

        foreach (array_unique(array_column(self::RELATIONS, 0)) as $slug) {
            $product = Product::query()->where('slug', $slug)->first();

            if ($product === null) {
                continue;
            }

            $existing = $product->productRelations()->where('is_auto', false)->orderBy('position')->get()
                ->map(static fn (ProductRelation $r): RelationData => new RelationData($r->related_product_id, $r->type, $r->position, $r->reason_note))
                ->all();
            $have = array_map(static fn (RelationData $r): string => $r->relatedProductId.':'.$r->type->value, $existing);
            $missing = array_values(array_filter(
                $this->relationsFor($slug),
                static fn (RelationData $r): bool => ! in_array($r->relatedProductId.':'.$r->type->value, $have, true),
            ));

            if ($missing !== []) {
                $writer->sync($product, [...$existing, ...$missing], null);
            }
        }
    }

    /** @return list<RelationData> */
    private function relationsFor(string $slug): array
    {
        $relations = [];

        foreach (self::RELATIONS as $position => [$source, $target, $type, $reason]) {
            if ($source !== $slug) {
                continue;
            }

            $targetId = Product::query()->where('slug', $target)->value('id');
            if (is_int($targetId)) {
                $relations[] = new RelationData($targetId, $type, $position, $reason);
            }
        }

        return $relations;
    }

    private static function brandId(string $slug): int
    {
        $id = Brand::query()->where('slug', $slug)->value('id');

        if (! is_int($id)) {
            throw new RuntimeException("Demo brand [{$slug}] is missing; run BrandDemoSeeder.");
        }

        return $id;
    }

    private static function categoryId(string $slug): int
    {
        $id = Category::query()->where('slug', $slug)->value('id');

        if (! is_int($id)) {
            throw new RuntimeException("Demo category [{$slug}] is missing; run CategoryDemoSeeder.");
        }

        return $id;
    }

    private static function value(string $attributeSlug, string $valueSlug): ProductAttributeValue
    {
        return ProductAttributeValue::query()
            ->whereHas('attribute', fn ($q) => $q->where('slug', $attributeSlug))
            ->where('slug', $valueSlug)
            ->firstOr(fn () => throw new RuntimeException("Attribute value [{$attributeSlug}:{$valueSlug}] is missing; run CatalogReferenceSeeder."));
    }
}
