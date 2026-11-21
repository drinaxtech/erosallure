# ErosAllure — price and enable up to seven variants (2026-11-21)

This patch is for products that have **already been converted** to configurable by migration `2026_11_21_000004_recover_verified_catalog_variants.php`. It also updates `CatalogVariantRepair` so future repairs follow the same policy. It contains **only two changed and two new files** (plus this README).

## Requested policy

- Each repaired product's variants receive **the CURRENT parent product selling price** (USD). No extra price formula is applied; the parent was originally priced using the custom formula and floor.
- For products with a single verified configurable attribute, **at most seven distinct choices** of that attribute are enabled. Prioritize a choice that is already enabled, then the existing child order. Remaining choices stay in Bagisto, disabled; they are **not deleted**. This limit applies separately **per parent product / attribute**, not as a global limit of seven.
- The existing 18 two-group suppliers remain unrepaired. There is no verified SKU-combination matrix for them; creating combinations would invent purchasable SKUs.
- Product parent IDs, SKUs, category assignments, source links, product photos, descriptions, stock, and existing SEO/sitemap fields remain unchanged.
- The supplier **cost** of an unverified option is still unknown. Do not treat identical customer price as evidence of identical supplier cost, margin or 2.5x floor for the option.

## Before deployment

Back up the database and product media, and test on staging. Make sure migration `000004` actually finished successfully, and that you applied the earlier SQL-fix version of `CatalogVariantRepair.php`. Deploy the two modified PHP files from this ZIP (which include that SQL fix) before running anything new.

## Preferred: new `php artisan migrate` deployment

Copy the patch files into your existing application root, preserving directories. Run from your Laravel application root (or the Docker PHP container):

```bash
php artisan optimize:clear
php artisan migrate --path=database/migrations/2026_11_21_000006_price_and_enable_seven_catalog_variants.php --force
php artisan indexer:index --mode=full
php artisan optimize:clear
```

This migration changes only children belonging to the `ea_catalog_variant_repair` / `ea_catalog_migration_items` import, and checks product ownership, existing price EAV data, expected configurable options, valid status/price fields, and that no manually-created child SKU has been mixed in. The migration prints the number of parents processed and counts of enabled/disabled children; any skipped parents are reported. Safe to retry if a previous individual parent's transaction failed, but Laravel won't re-run a successful migration automatically. `down()` is intentionally a no-op because reconstructing later merchant price changes automatically would be unsafe.

## Alternative: Adminer SQL

If you prefer Adminer, run the file:

```
database/data/erosallure-import/enable-seven-variants-adminer.sql
```

It assumes your database table prefix is `tbl_` and requires MySQL 8+ or MariaDB 10.2+ (window functions). This file builds a temporary per-parent/attribute activation plan, then updates EAV price/status and `product_flat` within a transaction. It updates only the repaired ErosAllure parent/child relationships and contains read-only count queries. **Choose either the SQL update OR the new migration; do not run both as separate deployment actions.** The SQL is a fallback only when you cannot use Artisan. Do not run the script without a restorable backup.

After applying SQL via Adminer, still run:

```bash
php artisan indexer:index --mode=full
php artisan optimize:clear
```

## Verification in Adminer

```sql
-- Configurable parents participating in the ErosAllure repair
SELECT COUNT(*) AS repaired_configurables
FROM tbl_ea_catalog_variant_repair r
JOIN tbl_products p ON p.id = r.product_id
WHERE r.state IN ('staged','already_configurable') AND p.type = 'configurable';

-- Enabled variant counts by configurable parent (should never exceed seven
-- for the single-group ErosAllure parents processed by this patch)
SELECT p.id, p.sku, COUNT(*) AS active_variants
FROM tbl_products p
JOIN tbl_products v ON v.parent_id = p.id
JOIN tbl_product_attribute_values av ON av.product_id = v.id
JOIN tbl_attributes a ON a.id = av.attribute_id AND a.code = 'status'
JOIN tbl_ea_catalog_variant_repair r ON r.product_id = p.id
WHERE r.state IN ('staged','already_configurable')
  AND p.type = 'configurable'
  AND av.boolean_value = 1
GROUP BY p.id, p.sku
ORDER BY active_variants DESC, p.id;

-- Any repaired parent with more than seven active variants (must be zero)
SELECT p.id, p.sku, COUNT(*) AS active_variants
FROM tbl_products p
JOIN tbl_products v ON v.parent_id = p.id
JOIN tbl_product_attribute_values av ON av.product_id = v.id
JOIN tbl_attributes a ON a.id = av.attribute_id AND a.code = 'status'
JOIN tbl_ea_catalog_variant_repair r ON r.product_id = p.id
WHERE r.state IN ('staged','already_configurable') AND p.type='configurable'
  AND av.boolean_value = 1
GROUP BY p.id, p.sku
HAVING COUNT(*) > 7;
```

## Safety / accounting

This is explicitly the **merchant-requested same-price rule**, not a factual assertion that every supplier option costs the same. Boxed versions, bundles or different sizes may have higher supplier costs. No margin floor can be guaranteed for those specific options without checking supplier costs. Existing active child prices are also intentionally replaced with the current parent selling price. A verified-cost command from the previous package remains available and is now prevented from activating a product beyond the seven-choice cap, but when used it can still calculate an individual verified price.

No online database or storefront was available to test. PHP syntax checks are included in the build verification; use staging to verify checkout, child inventory, product pages, sitemap and price index behaviour.
