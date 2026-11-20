<?php

namespace App\ErosAllure\Import;

use App\ErosAllure\Catalog\CategoryChoices;
use Illuminate\Http\Request;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Inventory\Repositories\InventorySourceRepository;
use ZipArchive;

class ImportController extends Controller
{
    /**
     * Render the import workspace within the existing authenticated dashboard.
     */
    public function index()
    {
        $boot = [
            'base' => route('admin.catalog.aliexpress.index'), 'csrf' => csrf_token(),
            'settings' => app(SettingsRepository::class)->publicSettings(), 'text' => trans('erosallure-import'),
            'canSettings' => bouncer()->hasPermission('catalog.aliexpress.settings'),
            'channels' => app(ChannelRepository::class)->with(['locales', 'inventory_sources'])->all()->map(fn ($channel) => [
                'id' => $channel->id, 'name' => $channel->name, 'currency' => $channel->base_currency->code,
                'locales' => $channel->locales->map(fn ($locale) => ['code' => $locale->code, 'name' => $locale->name]),
                'inventory_ids' => $channel->inventory_sources->pluck('id'),
            ]),
            'families' => app(AttributeFamilyRepository::class)->all()->reject(fn ($family) => str_starts_with($family->code, 'ea_ae_'))->map(fn ($family) => ['id' => $family->id, 'name' => $family->name])->values(),
            'inventories' => app(InventorySourceRepository::class)->all()->where('status', 1)->map(fn ($source) => ['id' => $source->id, 'name' => $source->name])->values(),
            'categories' => app(ChannelRepository::class)->all()->mapWithKeys(function ($channel) {
                $choices = app(CategoryChoices::class);
                $rows = collect($choices->flatten($choices->tree($channel->root_category_id)))->where('selectable', true);

                return [$channel->id => $rows->map(fn ($row) => ['id' => $row['id'], 'name' => $row['path']])->values()];
            }),
            'currency' => core()->getBaseCurrencyCode(),
        ];

        return view('erosallure.admin.aliexpress.index', compact('boot'));
    }

    /**
     * Return paginated draft history.
     */
    public function listing(ImportRepository $imports)
    {
        return response()->json($imports->listing());
    }

    /**
     * Load one current draft for conflict recovery and progress refresh.
     */
    public function show(int $id, ImportRepository $imports)
    {
        return response()->json($imports->draft($id));
    }

    /**
     * Validate the entire upload before creating any editable drafts.
     */
    public function upload(Request $request, Payload $payload, ImportRepository $imports)
    {
        $request->validate(['file' => 'required|file|max:10240']);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($extension, ['json', 'csv'], true), 422, trans('erosallure-import.invalid-file'));
        $rows = $payload->file($file->getRealPath(), $extension);
        $settings = app(SettingsRepository::class)->settings();

        foreach ($rows as &$row) {
            $row['formula'] = $settings['formula'];
            $row['rounding'] = $settings['rounding'];
        }

        unset($row);

        return response()->json(['drafts' => $imports->stage($rows, auth('admin')->id())]);
    }

    /**
     * Persist an edited payload without changing the catalog.
     */
    public function save(Request $request, int $id, Payload $payload, ImportRepository $imports)
    {
        $request->validate(['revision' => 'required|integer|min:1', 'payload' => 'required|array']);

        return response()->json($imports->saveDraft($id, $request->integer('revision'), $payload->normalize($request->input('payload'))));
    }

    /**
     * Process one resumable import step.
     */
    public function step(Request $request, int $id, ImportRepository $imports)
    {
        $request->validate(['revision' => 'required|integer|min:1']);

        return response()->json($imports->step($id, $request->integer('revision')));
    }

    /**
     * Discard an unimported draft while preserving all existing products.
     */
    public function discard(Request $request, int $id, ImportRepository $imports)
    {
        $request->validate(['revision' => 'required|integer|min:1']);
        $imports->discard($id, $request->integer('revision'));

        return response()->noContent();
    }

    /**
     * Calculate preview prices with the same server evaluator used at import time.
     */
    public function prices(Request $request, PriceFormula $formula)
    {
        $data = $request->validate([
            'formula' => 'required|string|max:200', 'rounding' => 'required|in:cent,99',
            'rate' => 'required|numeric|min:0.000001|max:1000000', 'rows' => 'required|array|max:200',
            'rows.*.cost' => 'required|numeric|min:0|max:99999999', 'rows.*.shipping_cost' => 'required|numeric|min:0|max:999999',
        ]);
        $prices = array_map(fn ($row) => $formula->calculate($data['formula'], ['cost' => $row['cost'], 'shipping' => $row['shipping_cost'], 'rate' => $data['rate']], $data['rounding']), $data['rows']);

        return response()->json(['prices' => $prices]);
    }

    /**
     * Return a proposed rewrite without automatically overwriting the saved draft.
     */
    public function rewrite(Request $request, DescriptionWriter $writer, Payload $payload)
    {
        $request->validate(['provider' => 'required|in:template,cloudflare,groq,auto', 'payload' => 'required|array']);

        return response()->json($writer->write($payload->normalize($request->input('payload')), $request->input('provider')));
    }

    /**
     * Save credentials behind a separate integration settings permission.
     */
    public function settings(Request $request, SettingsRepository $settings)
    {
        $data = $request->validate([
            'formula' => 'required|string|max:200', 'rounding' => 'required|in:cent,99',
            'cloudflare_account' => ['nullable', 'string', 'regex:/^[a-fA-F0-9]{32}$/'],
            'cloudflare_model' => ['required', 'string', 'max:150', 'regex:~^@cf/[a-z0-9_-]+/[a-zA-Z0-9_.-]+$~'],
            'groq_model' => ['required', 'string', 'max:150', 'regex:~^[a-zA-Z0-9_./-]+$~'],
            'cloudflare_key' => 'nullable|string|max:1000', 'groq_key' => 'nullable|string|max:1000',
            'clear_cloudflare_key' => 'boolean', 'clear_groq_key' => 'boolean',
        ]);
        $settings->saveSettings($data);

        return response()->json($settings->publicSettings());
    }

    /**
     * Download a portable sample covering simple and configurable product records.
     */
    public function sample(Request $request)
    {
        $simple = [
            'source_url' => 'https://www.aliexpress.com/item/1005000000000001.html', 'name' => 'Example product, replace before import',
            'sku' => 'EA-EXAMPLE-1', 'currency' => 'USD', 'cost' => 10, 'quantity' => 20, 'shipping_cost' => 2, 'weight' => 0.2,
            'description' => '<p>Replace this with verified supplier details.</p>', 'short_description' => '<p>Example only.</p>',
            'images' => [], 'options' => [], 'variants' => [], 'reviews' => [], 'specifications' => ['Material' => 'Confirm with supplier'],
            'meta_title' => '', 'meta_keywords' => '', 'meta_description' => '',
            'gtin' => '', 'brand' => '', 'mpn' => '', 'ai_description' => false, 'ai_title' => false,
        ];
        $configurable = array_replace($simple, [
            'source_url' => 'https://www.aliexpress.com/item/1005000000000002.html', 'sku' => 'EA-EXAMPLE-2', 'options' => ['Color', 'Size'],
            'variants' => [
                ['gtin' => '', 'mpn' => '', 'sku' => 'EA-EXAMPLE-2-RS', 'source_id' => 'sku-1', 'attributes' => ['Color' => 'Rose', 'Size' => 'Small'], 'cost' => 12, 'quantity' => 10],
                ['gtin' => '', 'mpn' => '', 'sku' => 'EA-EXAMPLE-2-BL', 'source_id' => 'sku-2', 'attributes' => ['Color' => 'Black', 'Size' => 'Large'], 'cost' => 14, 'quantity' => 5],
            ],
        ]);

        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($simple, $configurable) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, array_keys($simple), ',', '"', '');

                foreach ([$simple, $configurable] as $row) {
                    fputcsv($handle, array_map(fn ($value) => is_array($value) ? json_encode($value) : $value, $row), ',', '"', '');
                }

                fclose($handle);
            }, 'erosallure-aliexpress-template.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
        }

        return response()->streamDownload(fn () => print json_encode(['version' => 1, 'products' => [$simple, $configurable]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 'erosallure-aliexpress-template.json', ['Content-Type' => 'application/json']);
    }

    /**
     * Package only the bundled browser capture source files.
     */
    public function extension()
    {
        $path = tempnam(sys_get_temp_dir(), 'ea-capture-');
        $zip = new ZipArchive;
        abort_unless($zip->open($path, ZipArchive::OVERWRITE) === true, 500);

        foreach (['manifest.json', 'background.js', 'extract.js', 'panel.js', 'panel.css', 'popup.html', 'popup.js'] as $file) {
            $zip->addFile(base_path('tools/aliexpress-capture/'.$file), $file);
        }

        $zip->close();

        return response()->download($path, 'ErosAllure-AliExpress-Capture.zip')->deleteFileAfterSend();
    }
}
