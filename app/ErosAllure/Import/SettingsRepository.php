<?php

namespace App\ErosAllure\Import;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Eloquent\Repository;
use Webkul\Product\Contracts\Product;

class SettingsRepository extends Repository
{
    /**
     * Reuse the installed catalog contract for this application repository.
     */
    public function model(): string
    {
        return Product::class;
    }

    /**
     * Resolve encrypted overrides and deployment defaults only on the server.
     */
    public function settings(): array
    {
        $stored = DB::table('ea_import_settings')->where('key', 'aliexpress')->value('value');

        return array_replace(config('erosallure-import'), $stored ? json_decode(Crypt::decryptString($stored), true, 20, JSON_THROW_ON_ERROR) : []);
    }

    /**
     * Expose configuration status without returning API credentials.
     */
    public function publicSettings(): array
    {
        $settings = $this->settings();
        $settings['cloudflare_configured'] = filled($settings['cloudflare_key']) && filled($settings['cloudflare_account']);
        $settings['groq_configured'] = filled($settings['groq_key']);
        unset($settings['cloudflare_key'], $settings['groq_key']);

        return $settings;
    }

    /**
     * Preserve blank credential fields unless an explicit removal is requested.
     */
    public function saveSettings(array $input): void
    {
        $settings = $this->settings();

        foreach (['formula', 'rounding', 'cloudflare_account', 'cloudflare_model', 'groq_model'] as $key) {
            if (array_key_exists($key, $input)) {
                $settings[$key] = $input[$key] ?? '';
            }
        }

        foreach (['cloudflare_key', 'groq_key'] as $key) {
            if (! empty($input['clear_'.$key])) {
                $settings[$key] = '';
            } elseif (! empty($input[$key])) {
                $settings[$key] = $input[$key];
            }
        }

        app(PriceFormula::class)->calculate($settings['formula'], ['cost' => 10, 'shipping' => 2, 'rate' => 1], $settings['rounding']);
        DB::table('ea_import_settings')->upsert([
            ['key' => 'aliexpress', 'value' => Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR))],
        ], ['key'], ['value']);
    }
}
