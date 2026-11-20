<?php

namespace App\ErosAllure\GoogleShopping;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Repositories\ChannelRepository;

class Controller extends \Webkul\Admin\Http\Controllers\Controller
{
    /**
     * Render mappings and setup instructions in the authenticated dashboard.
     */
    public function index(SettingsRepository $repository)
    {
        $settings = $repository->settings();
        $channels = app(ChannelRepository::class)->with(['locales', 'base_currency'])->all();
        $categories = app(CategoryRepository::class)->all()->sortBy('_lft');
        $attributes = app(AttributeRepository::class)->all()->whereIn('type', ['text', 'textarea', 'select', 'multiselect']);
        $taxonomy = $repository->taxonomy();
        $remainingReferences = app(UpcAllocator::class)->remainingReferences($settings);
        $feedUrl = $settings['token'] ? route('erosallure.google.feed', $settings['token']) : '';

        return view('erosallure.admin.google-shopping', compact('settings', 'channels', 'categories', 'attributes', 'taxonomy', 'feedUrl', 'remainingReferences'));
    }

    /**
     * Validate mappings against real catalog attributes and Google's official taxonomy.
     */
    public function save(Request $request, SettingsRepository $repository)
    {
        $taxonomy = array_map('strval', array_keys($repository->taxonomy()));
        $codes = app(AttributeRepository::class)->all()->whereIn('type', ['text', 'textarea', 'select', 'multiselect'])->pluck('code')->all();
        $data = $request->validate([
            'enabled' => 'required|boolean', 'channel_id' => 'required|integer|exists:channels,id',
            'locale' => 'required|string|exists:locales,code', 'base_url' => ['required', 'url:http,https', 'max:2000'],
            'default_category' => ['nullable', Rule::in($taxonomy)],
            'category_map' => 'present|array', 'category_map.*' => ['nullable', Rule::in($taxonomy)],
            'attribute_map' => ['required', 'array:'.implode(',', array_keys($repository->mappings()))],
            'attribute_map.*' => ['nullable', Rule::in($codes)],
            'attribute_map.title' => ['required', Rule::in($codes)], 'attribute_map.description' => ['required', Rule::in($codes)],
            'rotate_token' => 'sometimes|boolean',
            'upc_enabled' => 'sometimes|boolean', 'upc_prefix' => 'nullable|string|max:10',
            'upc_first' => 'nullable|integer|min:0', 'upc_last' => 'nullable|integer|min:0',

        ]);
        app(UpcAllocator::class)->validateRange(array_replace($repository->settings(), $data));
        $parts = parse_url($data['base_url']);
        abort_if(
            isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment']),
            422,
            trans('erosallure-google.base-url-error')
        );
        $channel = app(ChannelRepository::class)->findOrFail($data['channel_id']);
        abort_unless($channel->base_currency->code === 'USD' && $channel->locales->contains('code', $data['locale']), 422, trans('erosallure-google.channel-error'));
        $validIds = app(CategoryRepository::class)->all()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $data['category_map'] = array_intersect_key(array_filter($data['category_map']), array_flip($validIds));
        $data['attribute_map'] = array_replace($repository->mappings(), $data['attribute_map']);
        $data['base_url'] = rtrim($data['base_url'], '/');
        $repository->saveSettings($data);
        session()->flash('success', trans('erosallure-google.saved'));

        return redirect()->route('admin.marketing.google_shopping.index');
    }

    /**
     * Inspect current data without modifying products or publishing to Google.
     */
    public function validateFeed(SettingsRepository $repository, Feed $feed)
    {
        $report = $feed->build($repository->settings());
        @unlink($report['path']);
        unset($report['path']);

        return response()->json($report);
    }

    /**
     * Download the latest catalog data for manual Merchant Center uploads.
     */
    public function download(SettingsRepository $repository, Feed $feed)
    {
        $report = $feed->build($repository->settings());

        return response()->download($report['path'], 'erosallure-google-us.xml', ['Content-Type' => 'application/xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex, nofollow'])->deleteFileAfterSend();
    }

    /**
     * Serve fresh data to Merchant Center scheduled fetches using a revocable secret URL.
     */
    public function fetch(string $token, SettingsRepository $repository, Feed $feed)
    {
        $settings = $repository->settings();
        abort_unless(
            $settings['enabled']
            && $settings['token']
            && hash_equals($settings['token'], $token),
            404
        );
        $report = $feed->build($settings);

        return response()->file($report['path'], ['Content-Type' => 'application/xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex, nofollow'])->deleteFileAfterSend();
    }
}
