# ErosAllure catalog migration — November 21, 2026

**Deployment target:** `drinaxtech/erosallure` Bagisto 2.5.x / Laravel 13. This archive contains **only new/modified application files** and the transformed, reviewed data. Copy the archive contents into the **existing application root**, not into a separate nested folder. Keep your existing `app`, `packages`, `resources`, `public`, and database intact.

## Data audit

- JSON sources: 388 + 153 = **541 unique source URLs/SKUs**.
- Saved HTML: **541 matched**, across the three supplied ZIP archives. No live AliExpress product page requests are necessary.
- **473 eligible product records** in `database/data/erosallure-import/catalog.json`; **68 excluded** (see `audit.json` for every ID and reason).
- **148** category reassignments; all target catalog categories are validated against `categories.csv`. Installed Bagisto physical IDs are resolved by verified selectable leaf name so existing stores with different numeric IDs are not damaged. No category table IDs are renumbered.
- Gallery manifest: **2,365 CDN image URLs** (up to five per imported product). The supplied HTML ZIPs do **not contain actual image binaries**, and this work environment could not retrieve those binary assets. They are **not already bundled**; the included command fetches them to local storage on your server before importing. Product DB rows contain **local Bagisto relative paths only**, never supplier image URLs.
- 2000 units for each imported sellable product. The supplied JSON only has three origin/shipping-location style selectors, not trustworthy purchasable variant matrices. No artificial size/color options are invented. Color, size, material, brand, model and power fields are added to an isolated EAV family **only when evidenced**.
- Product descriptions, technical specifications, delivery notices, SEO titles, slugs, meta descriptions, original-source identifiers, related-product associations, local image alt text and optional discreet-packaging notices are prepared in a consistent layout. Product titles/claims may still merit merchant editorial review before advertising.

**Important commercial verification:** Source `C` is the USD `offers.price` captured in the archived product-page Schema.org JSON-LD, **not an independently verified wholesale invoice**. `S` is from the *product-specific* archived shipping section, not from recommendations; quoted shipping can change by destination. Unavailable destination/shipping quotes are excluded rather than assumed free. Recheck landed costs before accepting orders.

## Selling price

The code computes, in USD, **on the server during migration**:

```text
N = 4
G = 5.00 USD by default (EROSALLURE_IMPORT_G_USD)
P_formula = (C + S + 25/4 + G + 0.49) / (1 - 0.0349) + 5
P_floor = 2.5 * (C + S)
P = ceil(100 * max(P_formula, P_floor)) / 100
```

The requested **G** variable did not have a numerical amount in the instructions, so this package makes **$5.00 its explicitly configurable default**; the separate additional `$5.00` remains part of the formula. No fabricated per-product costs are used. `pricing-audit.csv` provides per-SKU calculations for the default G. To alter G deliberately, set `EROSALLURE_IMPORT_G_USD` **before** migrating and rerun `php artisan optimize:clear`. Existing imported products are not silently repriced on reruns.

## Exact deployment commands

Run from the root of your deployed Bagisto app **after copying this archive's paths into place**. Back up the database, `/storage` and existing files first, preferably test on a staging copy. Execute CLI operations with the same PHP/owner as the application.

```bash
cd /path/to/your/erosallure
php artisan optimize:clear
php artisan storage:link

# Fetch selected images from AliExpress's MEDIA CDN into storage/app/public/erosallure-import/source/{source_id}/*.webp.
# This is a local-media transfer. It NEVER loads supplier product pages or hotlinks gallery images.
php artisan erosallure:fetch-catalog-images --start=0 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=50 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=100 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=150 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=200 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=250 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=300 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=350 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=400 --limit=50 --max-images=5
php artisan erosallure:fetch-catalog-images --start=450 --limit=50 --max-images=5

# Retrying is safe; existing media is skipped. If optional images fail, at least the hero image
# (01.webp) is REQUIRED for every new product before the migration can proceed.
php artisan erosallure:fetch-catalog-images --max-images=1

# The actual migration: schema, catalog records, and native Marketing sitemap definition.
php artisan migrate --force

# Rebuild Bagisto inventory, price, flat, and search indexes.
php artisan indexer:index --mode=full
php artisan optimize:clear
```

`FILESYSTEM_DISK=public` is required (the existing project already defaults to it). The image downloader writes WebP to `storage/app/public/erosallure-import/source/<source_id>/01.webp`, etc. During migration each image is copied to `storage/app/public/products/<bagisto_product_id>/erosallure-<source_id>-<position>.webp`; `product_images.path` stores `products/<bagisto_product_id>/erosallure-...webp`. On installations where the server cannot access the CDN, obtain the images separately and upload files to those **source** paths with the names defined by `image-manifest.json`; migration will not insert a product with a missing hero image.

### Verification

```bash
php artisan migrate:status
php artisan tinker --execute="dump(DB::table('ea_catalog_migration_items')->selectRaw('state, count(*) as products')->groupBy('state')->get()->toArray());"
php artisan tinker --execute="dump(DB::table('ea_catalog_migration_items')->where('state','imported')->count());"
php artisan tinker --execute="dump(DB::table('product_images')->where('path','like','products/%/erosallure-%')->count());"
curl -IL https://YOUR-STORE-DOMAIN/sitemap.xml
curl -IL https://YOUR-STORE-DOMAIN/robots.txt
```

The native sitemap entry is available in **Marketing → Search & SEO → Sitemaps**. The repository already supplies dynamic `/sitemap.xml` and a custom robots route. The migration creates/refreshes a `sitemap.xml` definition and enables default rich snippets/sitemap generation only if **no explicit admin setting** already exists. If a merchant previously disabled either, visit **Configure → Catalog → Rich Snippets** and **Configure → General → Sitemap** to enable them manually, then save the sitemap in Marketing. Check the sitemap and a representative product page in Google Search Console after deployment. Storing valid structured data and metadata does not guarantee organic traffic or rankings.

## Safety / non-destructive behavior

- **No Bagisto core files are changed.** The one modified service provider retains every previous binding, hook, route, ACL and menu entry and adds just the new discreet-packaging template and media command.
- The new product family is distinct from existing merchant families. Existing product SKUs are skipped, never overwritten. Each product is committed in its own transaction; a failed migration can be corrected and rerun without duplicating prior imports. Imported product relations are only appended to imported products.
- Migration `down()` intentionally does **not delete** products, content, images, tracking, or sitemap definitions; removing live products by rollback would violate the no-loss requirement. Take a snapshot before deployment for a true rollback.
- If the migration reports a missing category leaf, do **not** change existing category IDs. Check that the existing `2026_11_19_230000_install_erosallure_departments.php` migration and seed data have been installed.
- The CDN downloader uses an allowlist, public DNS resolution, size/pixel limits, MIME checks, WebP conversion and no redirects. Some images may fail, and those failures are logged to `storage/logs/erosallure-catalog-image-failures.json`. The full media catalog cannot be guaranteed until those downloads succeed.

## Included paths

```text
app/Console/Commands/ErosAllureFetchCatalogImages.php
app/ErosAllure/Catalog/CatalogMigrationImporter.php
app/Providers/ErosAllureServiceProvider.php                 # existing file modified
config/erosallure-catalog-import.php
database/migrations/2026_11_21_000001_create_erosallure_catalog_migration_tracking.php
database/migrations/2026_11_21_000002_import_erosallure_products.php
database/migrations/2026_11_21_000003_register_erosallure_marketing_sitemap.php
database/data/erosallure-import/catalog.json
database/data/erosallure-import/categories.csv
database/data/erosallure-import/audit.json
database/data/erosallure-import/pricing-audit.csv
database/data/erosallure-import/image-manifest.json
resources/views/erosallure/storefront/discreet-packaging.blade.php
EROSALLURE_CATALOG_IMPORT_README.md
```
