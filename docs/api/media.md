# Media pipeline (P4-CAT-07)

How product images get from an admin upload to a CDN URL. Code: `app/Domain/Catalog/Services/ImagePipeline.php`, config: `config/media.php`.

## Relationship to the media library

Since the Media Library batch (`docs/api/media-library.md`) every product photo is also a `media` row, and **the media row is the source of truth for the file and the alt text**:

- An upload here creates a `media` row (`origin: product`, folder *Products*) and a `product_images` row with `media_id`. Same pipeline, same response.
- `POST …/images` also accepts `media_id` instead of `file`: attach an existing library image (no re-encode, shared base).
- For a linked row, `ProductImage` reads `path`, `width`, `height`, `processing_status`, `rendition_widths`, `alt_text` and `alt_text_bn` from its media. Editing alt text here writes the media, so the library and every other product using the file change too; a library edit or Replace shows here at once. The row's own columns are a write-through mirror for a safe rollback (expand phase), never read.
- Renditions of a linked image are the media's (`GenerateImageRenditions` delegates to the media; `GenerateMediaRenditions` is the library's job; both use `RenditionWriter`).
- **Crop** of a linked image used only once rewrites that media in place (same id, new base). If the media is used elsewhere, the crop forks a new media row for this image only.
- **Delete** of a product image removes its media (and files) only when the media came from a product upload and nothing else uses it. A library file stays, as *Unused*.
- Existing rows were linked by the backfill (`toymart:media:backfill`, migration `2026_11_17_100300`): one media per distinct `path`, so a product and its duplicate share one media row and one alt text.

## Flow

1. **Validate by content** (`App\Http\Rules\RealImage` → `ImagePipeline::inspect`). The extension and the client MIME are ignored. The type comes from the magic bytes **and** must agree with GD's own header read (`getimagesize`); `finfo` is not used, because it misnames a WebP with markup in its metadata and varies by server; only JPEG, PNG, WebP and AVIF pass. An AVIF is known by any brand in its `ftyp` box, so files whose major brand is the generic `mif1` pass; HEIC does not. An animated WebP is refused as undecodable (GD reads still images only). Also refused: files over 10 MB, images over 8000 px on a side (read from the header before any decode), and polyglots: `<?php` or `<script` anywhere, or `<svg`, `<html`, `<iframe` or `<!doctype` after the end of the image. Inside the image that markup is allowed: it is common in C2PA and XMP metadata, and the re-encode in step 2 drops it. Each refusal is a 422 `validation-error` on `file`. A product holds at most 10 images.
2. **Re-encode a master** in the request, outside any transaction: decode with GD, apply EXIF orientation, apply the optional crop, cap at 2400 px, encode WebP q92 with metadata stripped. The raw upload bytes are never stored. The master goes to the private `MEDIA_ORIGINALS_DISK` at `{base}/master.webp`.
3. **One short transaction** appends the row: `processing`, last position, primary when it is the first image.
4. **After commit**, `GenerateImageRenditions` runs in the same request (`App\Support\RunJobSync`), not on `MEDIA_QUEUE`. It writes WebP (q80) and AVIF (q60) at each configured width to the public `MEDIA_DISK`, then marks the row `ready` and fires `ProductChanged`. That revalidates `products` and `product:{slug}`.

**Why in the request:** the hosting runs no queue worker, so queued renditions never ran: images stayed `processing` with no preview (fixed 2026-12-31). The cost is upload time: on the dev machine, the master of a 3000 px JPEG takes about 1.1 s and its ten renditions about 2.0 s more, so about 3 s per upload. A failed rendition job is logged and leaves the image `failed`; the upload still answers 201. Library uploads, replacements and crops work the same way. Once a persistent worker runs, switch the four `RunJobSync::for()` calls back to `::dispatch()`; the admin still polls every 2 s while any image is `processing`.

## Widths and formats

`160 · 320 · 480 · 800 · 1200` (`ProductImage::WIDTHS` = `config('media.widths')`), each in WebP and AVIF:

| Width | Used for |
|---|---|
| 160 | admin list thumbnail, cart line |
| 320 | uploader tile (174 px @2x), mobile card @1x (`urls.thumb`) |
| 480 | product card: 2-up mobile @2x, 4-up desktop (`urls.medium`) |
| 800 | PDP on tablets |
| 1200 | PDP gallery @2x, the 1200×1200 upload minimum (`urls.large`) |

Images are never upscaled. A source narrower than a width stops the list there, and `rendition_widths` records what exists. `ProductImage::url($width, $format)` returns the smallest generated width ≥ `$width`, else the largest. It returns null without a file or while the image is `processing`.

## URLs

The URL is `MEDIA_CDN_URL` + `{base}/{w}.{fmt}` when that variable is set, otherwise the disk URL (`APP_URL/storage/…` on the `public` disk, which needs `php artisan storage:link`). Paths carry a random id per upload, so a file never changes after it is written. Cache with `Cache-Control: public, max-age=31536000, immutable`.

**Owner decision pending:** the object store and the CDN host (for example Cloudflare R2 with a CDN domain). Switching means two changes. Point `MEDIA_DISK` at an S3-compatible disk, which needs `league/flysystem-aws-s3-v3`. Set `MEDIA_CDN_URL`.

## Deletion and crops

- `DELETE` removes the row. Positions close up and the next image is promoted to primary when needed. `DeleteMediaFiles` then removes `{base}` from both disks after commit. It skips a base that another row still references, because a duplicated product shares its source's files.
- `POST …/images/{image}/crop` re-crops the current master. The rectangle is in the master's pixels, `width × height` on the resource. The result goes to a new base, the renditions regenerate, and the old base is deleted after commit. Crops compound: the original is not kept.

- In the product form, Delete asks for no confirmation, Replace opens the media library and tiles are dragged into order, and **nothing reaches the server before the product is saved** (owner, 2027-01-02). The changes go in the document, `PUT /products/{product}`, in the same transaction, so a refused save changes none: `removed_image_ids`, `replaced_images` (`[{ id, media_id }]`), `video_media_id`, `remove_video` (`true`: drop the uploaded or library video; a link stays, and `video_media_id` wins), and `image_order` with `video_position` (the order the tiles were dragged into; an id that is gone is ignored, an image not listed follows at the end). A replaced image keeps its row, position, primary flag and variant. Its alt text is the library file's own; a language the file lacks takes the old image's. The old file is released as on `DELETE`.

## Admin API

All routes sit under `/api/v1/admin/products/{product}/images`. `GET` needs catalog.view. Every write needs catalog.update.

| Method | Path | Body | Returns |
|---|---|---|---|
| GET | `/` | — | `{ data: ProductImage[] }` by position |
| POST | `/` | multipart `file`, `alt_text?`, `alt_text_bn?`, `variant_id?`, `crop[x,y,width,height]?` | 201 `ProductImage` |
| PATCH | `/{image}` | `alt_text?`, `alt_text_bn?`, `variant_id?` (null detaches), `is_primary?` (true only) | `ProductImage` |
| POST | `/reorder` | `{ ids }`, every id exactly once | `{ data: ProductImage[] }` |
| POST | `/{image}/crop` | `{ x, y, width, height }` | `ProductImage` (`processing`) |
| DELETE | `/{image}` | — | 204 |

`ProductImage` has these fields: `id`, `variant_id`, `url` (= `urls.large`, legacy), `urls { thumb, medium, large }` (WebP), `srcset { webp, avif }`, `width`, `height`, `processing_status`, `alt_text`, `alt_text_bn`, `position`, `is_primary`.

## Demo seed images

`DemoCatalogSeeder` (local/testing only) attaches each demo product's Figma photo (`database/seeders/assets/products/NN-{SKU}.png`, 1024×1024) through `UploadProductImage` — the same sniffing, payload scan, re-encode and renditions as an admin upload — with English and Bangla alt text from the product name, and runs `GenerateImageRenditions` synchronously, so `migrate:fresh --seed` yields `ready` images without a worker. A 1024 px source yields the 160–800 renditions; 1200 is skipped, never upscaled. The exceptions are `17-TMB-ANI-TOWER` (two photos), `18-TMB-EDU-BOARD` (five), `19-TMB-GEO-4COL` (two), `20-TMB-NIN-CAGE` (two), `21-TMB-ZAY-IBOOK` (one), `22-TMB-ZAY-COMBO` (five), `23-TMB-LIS-CARDS` (three), `24-TMB-MAG-LACE` (five, one per box linked to its variant), `25-TMB-MIN-PROJ` (three) and `26-TMB-YJT-RACER` (two), 1254×1254: the owner's own product photos, not Figma exports.

`DEMO_SEED_IMAGES` (`media.demo_seed_images`) controls it: unset means on in `local`, off everywhere else (PHPUnit, the admin E2E `serve.sh` sets `false` explicitly). About 16 s for the full seed with images on the dev machine, 1.6 s without.

**C2PA.** The AI-generated exports carry a C2PA Content Credentials chunk (`caBX`) whose manifest embeds an SVG icon, which the payload scan used to refuse. Since 2026-12-31 it no longer does, for an admin upload either. The seeder still uploads a temporary copy with that chunk dropped (pixels byte-identical), which is now redundant but harmless.
