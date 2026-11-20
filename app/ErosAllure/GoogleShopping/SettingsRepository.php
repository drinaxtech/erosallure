<?php

namespace App\ErosAllure\GoogleShopping;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Core\Eloquent\Repository;
use Webkul\Product\Contracts\Product;

class SettingsRepository extends Repository
{
    /**
     * Resolve the installed product contract.
     */
    public function model(): string
    {
        return Product::class;
    }

    /**
     * Define supported Google attributes and their safe native defaults.
     */
    public function mappings(): array
    {
        return ['title' => 'name', 'description' => 'description', 'brand' => '', 'gtin' => '', 'mpn' => '', 'color' => 'color', 'size' => 'size', 'material' => '', 'pattern' => '', 'gender' => '', 'age_group' => ''];
    }

    /**
     * Read the single US feed profile without generating new secrets on reads.
     */
    public function settings(): array
    {
        $value = DB::table('ea_google_settings')->where('key', 'profile')->value('value');

        return array_replace([
            'upc_enabled' => false, 'upc_prefix' => '', 'upc_first' => null, 'upc_last' => null,
            'enabled' => false, 'token' => '', 'channel_id' => core()->getDefaultChannel()->id,
            'locale' => 'en', 'base_url' => rtrim(config('app.url'), '/'),
            'category_map' => [], 'attribute_map' => $this->mappings(), 'default_category' => '',
        ], $value ? json_decode($value, true, 32, JSON_THROW_ON_ERROR) : []);
    }

    /**
     * Save validated settings and rotate a feed secret only on explicit request.
     */
    public function saveSettings(array $data): void
    {
        $settings = array_replace($this->settings(), $data);

        if (empty($settings['token']) || ! empty($data['rotate_token'])) {
            $settings['token'] = Str::random(64);
        }

        unset($settings['rotate_token']);
        DB::table('ea_google_settings')->upsert([['key' => 'profile', 'value' => json_encode($settings, JSON_THROW_ON_ERROR)]], ['key'], ['value']);
    }

    /**
     * Read the bundled official taxonomy without external requests during checkout or exports.
     */
    public function taxonomy(): array
    {
        $categories = [];

        foreach (file(resource_path('erosallure/google-taxonomy.en-US.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (preg_match('/^(\d+) - (.+)$/', $line, $match)) {
                $categories[$match[1]] = $match[2];
            }
        }

        return $categories;
    }
}
