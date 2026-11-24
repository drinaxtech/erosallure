# ErosAllure catalog batch — 2026-11-24

**Staging package, not a production-verified migration.** Only new files are included. No existing application file was overwritten, no repository commit or database mutation was performed, and no live supplier product pages were requested. Test on a restored staging database and media disk before using this in production.

## Audit

The 889 source JSON records match 889 saved HTML files. Primary USD offer prices were recovered from the HTML structured data for all 889; supplier shipping was recovered for all 889 (790 free and 99 paid). The JSON itself had no primary supplier prices. HTML variant selectors were found for 877 source records, but a complete variant-combination/price matrix was not found. No original image binaries were embedded in the supplied HTML ZIP.

The first automated text/category/relevance/deduplication pass retains **699 candidates**, excludes 190, and proposes 274 category reassignments. See `database/data/erosallure_20261124/audit.csv` for every source SKU, and `summary.json` for counts and exclusions. Category matching is based on available title and source descriptions, not an independent visual product review. The earlier category CSV was not supplied with this batch and was not recovered from the file library. The migration therefore verifies the proposed category ID AND localized name against your active channel's actual database tree before inserting products. It refuses to proceed on a mismatch. Review this against your original category CSV first. The 418 candidates marked for review are imported disabled by default; the other 281 are eligible for activation. The user may explicitly approve review candidates in `approved-skus.txt` before first import, one exact parent SKU per line. For an item staged disabled, subsequently review/enable it in Bagisto Admin (including only allowed child variants); do not rerun the migration to overwrite that product.

Ten probable duplicates were removed using normalized titles or multiple matching canonical gallery image URLs with title similarity; higher supplier sales rank was preferred. Visual or perceptual-image duplicate verification could not be performed without image binaries. Other exclusions include off-topic items, fishing equipment, unrelated masks, general storage, and items with unverified medical/enhancement claims or requiring content/safety review. Categories with fewer than five candidates are not filled using unrelated products. The audit includes those gaps.

### Variants and pricing

- 530 single-varying-axis candidates; 134 simple candidates; 35 multi-axis candidates flagged for review.
- 3,482 child variant records are prepared, including 807 unavailable or beyond-cap variants disabled. 2,675 children are eligible under the option rule before parent review status; 1,103 are eligible for enabled parents without additional approvals. Final counts will differ if products already exist in your DB.
- Single-axis source options retain their source identity and associated image when present. The source-selected option is prioritized, then up to nine non-disabled options are enabled. All remaining options are kept as disabled children. Multi-axis products retain the complete option evidence in the manifest and only the captured selected combination as a child when it is unambiguous. No Cartesian combinations or variant-specific prices have been fabricated. Other combinations must be reviewed against real supplier evidence before adding them. Nonselected single-axis supplier prices were absent; the primary cost and shipping are used to compute their selling price. Their unknown supplier cost remains unset in EAV rather than misrepresenting it as an observed cost.
- Existing configurable attributes are reused when their type and swatch convention are compatible; new attributes and options are added when needed. Exact CSS colors get valid hex/transparent swatches, model/package codes are retained in dropdowns rather than guessed into false colors. The new import family clones the default family; existing families and product assignments are not replaced.
- The existing repository's `config/erosallure-catalog-import.php` defaults `G` to 5 USD via `EROSALLURE_IMPORT_G_USD`. The actual configured value is used at migration time. The extra +5 after the payment-fee adjustment remains separate.

```
landed = C + S
formula = (landed + 25/4 + G + 0.49) / (1 - 0.0349) + 5
P = ceil_to_cent(max(formula, 2.5 * landed, landed + 20))
```

The $20 instruction is implemented as a minimum markup over landed cost, not a $20 selling-price floor. This preserves both your 2.5× and minimum-added-price requirements. Sample prices in the manifest use G=5; actual prices are recomputed at runtime. The primary/selected variant uses its observed cost, and missing variant costs fall back to the primary price calculation. Quantity is 2,000 for each imported product and child, using one active inventory source. Customer free shipping is stated in product copy; retain/verify the shop's actual existing free shipping configuration. No global shipping configuration is changed by this package, since doing so without testing your carriers and checkout could affect existing orders.

### SEO and media

The data includes standardized description/specification and delivery sections, source-derived product names, unique source-ID slugs, metadata, alt text, factual technical attributes, related-product references and a discreet packaging notice only where the source JSON confirmed it. Delivery is calculated from the saved delivery date range at the export date, plus ten days if below 20 days; missing dates default to 30 days. Marketplace boilerplate is removed from public text. Geographic origin fields are omitted from marketing content rather than substituted with false origins; keep any legally required origin and other regulatory disclosures. Descriptions are automated source-grounded drafts and still require editorial/product compliance review. This package does not claim competitor benchmarking or an independent medical/safety verification.

The repository currently stores image paths via the public disk and `ProductImage::url()` resolves those paths via `Storage::url()`. The actual uploader re-encodes to WebP; this importer validates and attaches AVIF files directly via the image repository, using paths `products/{id}/ea-20261124/{key}.avif`. This avoids changing normal product uploads or other storefront behavior. Actual image binaries are **not included** because the supplied ZIP has only HTML, the environment cannot reach the CDN, and the instructions prohibit live supplier page requests. A private 6,409-key image manifest and resumable offline AVIF preparation script are included. The import preflight requires each referenced local AVIF, so it will not create broken or remote-hotlinked images. Inspect the actual images for relevance, quality, image rights and duplicates before migration. A thumbnail source cannot be magically enhanced to original quality.

## Deployment commands

### 1. Backup, stage and unpack

Use a staging copy of your application first. Back up MySQL and the existing public product media using your existing Docker/VPS procedure. Do not run the old migrations again or use `migrate:fresh` or `migrate:rollback` to test this import.

From the Laravel project root (the previously reported VPS path is `/opt/erosallure/shop`):

```bash
cd /opt/erosallure/shop
unzip /path/to/erosallure_catalog_20261124_staging.zip -d .
```

Review the audit and correct the manifest category mapping against your actual category CSV and DB as needed. Approve specific flagged SKUs only after review. The new import will not change existing SKU or source-URL matches. On the same project root, optionally validate static data:

```bash
python3 tools/test_erosallure_catalog.py
```

### 2. Prepare actual local AVIF media

Run on a machine that has the permitted original image files; Python and Pillow >=11.3 with AVIF support are required. The output is `database/data/erosallure_20261124/media/`.

```bash
python3 -m venv /tmp/ea-avif-venv
/tmp/ea-avif-venv/bin/pip install 'Pillow>=11.3'
/tmp/ea-avif-venv/bin/python tools/prepare_erosallure_avif.py \
    --source /path/to/original-product-images --workers 3
```

The script indexes local source images by original URL basename or the manifest output filename, converts to AVIF (quality 78, longest side <=1,400 px, never upscale), validates the result, and resumes without reconverting good files. Review `media-preparation-report.json` and resolve failures. If you have lawful permission to access the image CDN directly and your sourcing constraints allow it, the script also supports explicit `--allow-cdn` mode (direct image URLs only, no product-page requests; it is not needed when original images are local). The import is deliberately blocked until all required local files are valid. For a separate machine, copy the generated `media` directory into the project's same `database/data/erosallure_20261124/` directory; the migration copies assets to the correct product-ID-specific public paths.

### 3. Preflight and migration

For Docker, execute the following PHP commands inside the PHP application container at its Laravel root. Use `docker compose ps --services` to find your actual PHP service name, then `docker compose exec <php-service> sh` (do not assume it is called `app`). On a direct install, execute from the project root.

```bash
php artisan optimize:clear
php tools/erosallure_catalog_preflight.php
```

Preflight must succeed. It verifies the `tbl_` prefix, relevant EAV tables/columns, existing configured channel and locale, USD base currency, active inventory source, live category mapping and every new product's required AVIF file. It performs no product writes. It may refuse if the category data or images do not match. Correct the actual underlying problem; do not bypass the checks.

```bash
php artisan migrate --path=database/migrations/2026_11_24_000001_import_erosallure_catalog_batch.php --force
php artisan indexer:index --mode=full
php artisan optimize:clear
```

If needed, ensure `public/storage` points to `storage/app/public` (`php artisan storage:link` only if the symlink does not already exist). Each product is committed separately; if a product fails, its DB transaction rolls back and only files under its new import media subdirectory are removed. Existing products are skipped. Successfully committed rows are checkpointed in `tbl_ea_catalog_20261124_items` and not overwritten on rerun. If the migration is interrupted, resolve the reported issue and run the same migration again. Do not delete migrations just to rerun them. If a new product was committed but manually edited later, it is preserved.

### 4. Sitemap

Your existing Bagisto repository already has Marketing > Search SEO > Sitemaps and the `/sitemap.xml` route, so a new route or menu is not needed. Ensure sitemap generation is enabled in the existing Bagisto configuration and the URL limit is positive. Back up any existing sitemap files, then run after indexing:

```bash
php artisan migrate --path=database/migrations/2026_11_24_000002_refresh_erosallure_catalog_sitemap.php --force
php artisan optimize:clear
```

The second migration uses the existing sitemap repository and synchronous sitemap job. It reuses existing channel sitemap records, or creates `sitemap.xml` if none exists. Verify that `https://erosallure.com/sitemap.xml` returns a valid index and its linked sub-sitemaps are accessible. Submit this existing canonical URL to Google Search Console. For later updates regenerate through Marketing > Search SEO > Sitemaps; the one-time migration is not a periodic scheduler.

### 5. Verification in Adminer (read-only)

```sql
SELECT state, COUNT(*) AS parents, SUM(child_count) AS prepared_children
FROM tbl_ea_catalog_20261124_items GROUP BY state;

SELECT p.sku, p.type, COUNT(v.id) AS child_count
FROM tbl_ea_catalog_20261124_items AS a
JOIN tbl_products AS p ON p.id = a.product_id
LEFT JOIN tbl_products AS v ON v.parent_id = p.id
GROUP BY p.id, p.sku, p.type;

SELECT COUNT(*) AS imported_images
FROM tbl_product_images WHERE path LIKE 'products/%/ea-20261124/%.avif';
```

After reindexing, review product status, variant selection/price, checkout and actual free shipping, quantity and media rendering on desktop and iOS Safari, related products, sitemap URLs, canonical links, and a representative set of product pages. Verify at least one product with nine enabled choices plus disabled choices. `tbl_products` is not used to write EAV names, prices, descriptions or statuses directly.

## Validation performed here and limitations

- PHP 8.4 syntax check passed for all four new PHP files.
- Python checks passed for manifest counts, SKU uniqueness, pricing floors, option cap, image references and variant combination uniqueness.
- The AVIF converter successfully encoded a locally generated synthetic test image; PHP 8.4 read the AVIF dimensions and MIME type.
- The repository's relevant EAV/product/attribute/image/indexer/sitemap APIs were inspected via GitHub. The deployed DB, actual media, full Laravel dependencies and end-to-end checkout were not available here. **No production success or zero-functionality-loss claim is made until you test the staging copy.**

Repository references inspected: `https://github.com/drinaxtech/erosallure/blob/main/config/erosallure-catalog-import.php`, `https://github.com/drinaxtech/erosallure/blob/main/packages/Webkul/Product/src/Type/AbstractType.php`, `https://github.com/drinaxtech/erosallure/blob/main/packages/Webkul/Product/src/Type/Configurable.php`, `https://github.com/drinaxtech/erosallure/blob/main/packages/Webkul/Product/src/Models/ProductImage.php`, `https://github.com/drinaxtech/erosallure/blob/main/packages/Webkul/Sitemap/src/Jobs/ProcessSitemap.php`, `https://github.com/drinaxtech/erosallure/blob/main/packages/Webkul/Shop/src/Http/Controllers/SitemapController.php`.
