# ErosAllure — missing configurable product repair (2026-11-21)

**This archive includes only new/changed files.** Apply it *on top of* the earlier ErosAllure catalog migration and the primary-image fallback fix, not to a pristine Bagisto install. It does not replace your existing catalog JSON, price formula, sitemap, or other Bagisto code.

## Why the original catalog has no variants

The first implementation extracted title, description, pricing, shipping and gallery media, but **never parsed the selectable `sku-item` option nodes in the saved AliExpress HTML**. The original JSON sources had just three nonempty `variants` arrays and these contained shipping-location selectors, not validated purchasable SKU combinations. The original PHP importer then hardcoded `type => simple` and defined Color and Size as `text` EAV attributes. This was an implementation omission, not a Bagisto limit.

## Evidence recovered from the supplied archives

- 473 records in the original prepared catalog.
- **361** product pages contain multi-choice option selectors in the saved HTML.
  - **343** have one option group that can safely be represented as individual choices.
  - **18** have two option groups but no saved cross-product matrix proving which pairs are purchasable.
- 112 have no reliable multi-choice selector in the captured HTML.
- **2,717** visible option values from the 361 pages: **2,484** from the 343 single-group products and **233** from multi-group products.
- Archived supplier pages generally show the **one selected offer price**, **not** the price for every other choice. A "Color" selector often contains a model/box/bundle change, not just a CSS color.
- The option-specific image references were recovered from the HTML (2,425 single-group options have a picture), and the expanded downloader can save them as local `.webp` files.

**We do not invent variant-specific supplier costs or missing valid SKU combinations.** Reusing the selected $3 cost for a more expensive boxed/bundle option would break your price floor and margin. This repair safely **stages** the unpriced variants instead.

## Exactly what the repair migration does

1. It never deletes existing product, SEO, sitemap, supplier, order or category records.
2. It only touches **verified products created by the earlier ErosAllure catalog migration** under the dedicated `ea_catalog_20261121` attribute family. Other SKUs are untouched.
3. It skips parents with existing orders, cart lines, existing variants, conflicting product types, missing source images, or merchant-edited prices, costs or inventory.
4. For each eligible **single-group** product, it creates a configurable parent and children corresponding exactly to the saved choices, using real Bagisto **select/configurable** attributes and deterministic child SKUs.
5. **The archived selected choice is enabled and uses the exact existing product selling price/cost** (already calculated with your formula, `N=4` and the 2.5× floor); it retains stock quantity 2,000. The other options are created with their true labels, 2,000 inventory and status **disabled**, with price 0 *until their individual cost+shipping can be verified*. They cannot accidentally be purchased for $0.
6. Variant images are stored locally in `storage/app/public/products/<child_id>/...webp` when their source-option images were successfully downloaded; otherwise Bagisto retains its built-in parent-gallery fallback.
7. All 18 two-dimension products remain unchanged and are explicitly reported as `requires_option_matrix`. Converting them without a source SKU combination matrix would generate fictitious variants.
8. It refreshes inventory, price and product-flat indexes for affected products; run the full Bagisto indexer afterwards.

This is a **conservative recover-and-stage repair**, not a claim that every option is ready for sale. Expect *up to* 343 converted parents, 343 sellable selected children and 2,141 disabled children, depending on the live DB guards. Audit actual counts after running. It cannot guarantee zero functional loss without a staging test and server/database backup.

## Deployment (staging first)

Back up your production DB, image storage and application files. Upload the included paths into your existing application root. The modified service provider is based on the previous ErosAllure migration package, preserving its other bindings and commands.

```bash
cd /opt/erosallure
php artisan optimize:clear
php artisan storage:link

# Download locally, not as supplier image hotlinks. 361 captured product pages, in 50-product batches.
for start in 0 50 100 150 200 250 300 350; do
  php artisan erosallure:fetch-catalog-images --variants --start=$start --limit=50 --max-variant-images=0
done

# If the original import is already installed, execute only this NEW migration.
php artisan migrate --path=database/migrations/2026_11_21_000004_recover_verified_catalog_variants.php --force

php artisan indexer:index --mode=full
php artisan optimize:clear

# You may safely retry the guarded repair later after resolving any skipped prerequisites:
php artisan erosallure:repair-catalog-variants
```

If the original product importer has **not** run yet, first complete its required local images and execute `php artisan migrate --force`; Laravel runs both the original product migration and new repair in order.

Downloading all variant pictures is best for variant-specific imagery, but the repair can safely run with some missing option pictures: it never stores CDN image links in the database.

## Verification

```bash
php artisan migrate:status
php artisan tinker --execute="dump(DB::table('ea_catalog_variant_repair')->selectRaw('state, COUNT(*) AS products')->groupBy('state')->get()->toArray());"
php artisan tinker --execute="dump(DB::table('ea_catalog_variant_repair')->where('state','staged')->sum('child_count'));"
php artisan tinker --execute="dump(DB::table('products')->where('type','configurable')->count());"
```

Open a staged product in **Admin → Catalog → Products**, check the Configurable type and its Variation table, confirm the selected child is enabled and has the original price and 2,000 inventory, and verify that unpriced options are **disabled**. Check storefront add-to-cart, selected-option price, gallery, structured data, sitemap, and existing unrelated products before deploying to production.

## Enabling the remaining 2,141 single-group choices **only after their real prices are known**

Use `database/data/erosallure-import/variant-pricing-review.csv` as a template. It lists source IDs, the seller's original option identifiers and labels, selected offer cost+shipping, and an empty cost+shipping for unverified alternatives. Enter supplier cost **C** and non-free shipping **S** in USD only for options whose cost and shipping you have verified. Do not fill blank prices with the parent product's cost.

Then run:

```bash
php artisan erosallure:activate-verified-variants --file=/absolute/path/to/reviewed-variant-pricing.csv
# Check the reported candidates, then explicitly apply:
php artisan erosallure:activate-verified-variants --file=/absolute/path/to/reviewed-variant-pricing.csv --apply
php artisan indexer:index --mode=full
```

This command computes every newly activated child with the **same original server formula**, including `25/4`, PayPal fees, your configured `G`, the extra $5, and the `2.5×(C+S)` minimum. It ignores already-active selected choices and refuses ambiguous/mismatched options. It will not auto-activate the 18 multi-group products, which require reliable exact pairwise SKU combinations and their costs.

## Included file list (new/changed only)

```text
app/Console/Commands/ErosAllureFetchCatalogImages.php             # modified from latest primary-image fallback version: --variants mode added
app/Console/Commands/ErosAllureActivateVerifiedVariants.php         # new
app/Console/Commands/ErosAllureRepairCatalogVariants.php            # new
app/ErosAllure/Catalog/CatalogVariantRepair.php                      # new
app/Providers/ErosAllureServiceProvider.php                         # modified (command registration only)
database/migrations/2026_11_21_000004_recover_verified_catalog_variants.php  # new
database/data/erosallure-import/variants.json                        # new
database/data/erosallure-import/variants-audit.json                  # new
database/data/erosallure-import/variant-pricing-review.csv           # new
EROSALLURE_VARIANT_REPAIR_README.md                                  # new
```



**Validation performed here:** all PHP files pass `php -l`, the manifest has 361 products and all option identifiers are consistent with the saved HTML snapshots. **Not performed:** PHP/Laravel integration tests against your live DB, indexers, frontend variant picker or checkout. Test in staging and retain a restorable backup; do not assume application behavior is proven by a syntax check.
