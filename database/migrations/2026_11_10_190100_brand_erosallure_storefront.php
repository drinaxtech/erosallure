<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Install editable ErosAllure content while recording every changed database row.
     */
    public function up(): void
    {
        $channel = DB::table('channels')->where('code', 'default')->first()
            ?? DB::table('channels')->orderBy('id')->first();

        if (! $channel) {
            return;
        }

        if (! Schema::hasTable('erosallure_branding_backups')) {
            Schema::create('erosallure_branding_backups', function (Blueprint $table) {
                $table->id();
                $table->string('table_name');
                $table->text('row_key');
                $table->longText('original')->nullable();
                $table->longText('applied');
            });
        } elseif (DB::table('erosallure_branding_backups')->exists()) {
            return;
        }

        DB::transaction(function () use ($channel) {
            $content = json_decode(file_get_contents(database_path('data/erosallure.json')), true, 512, JSON_THROW_ON_ERROR);
            $locales = DB::table('channel_locales')->join('locales', 'locales.id', '=', 'channel_locales.locale_id')
                ->where('channel_id', $channel->id)->pluck('locales.code')->push('en')->unique()->all();

            $this->pages($channel, $locales, $content['pages']);
            $this->sections($channel, $locales, $content);
            $this->brand($channel, $locales);
        });
    }

    /**
     * Restore only unchanged migration output, preserving subsequent administrator edits.
     */
    public function down(): void
    {
        if (! Schema::hasTable('erosallure_branding_backups')) {
            return;
        }

        DB::transaction(function () {
            $backups = DB::table('erosallure_branding_backups')->orderByDesc('id')->get();
            $editedPages = [];
            $editedSections = [];

            foreach ($backups as $backup) {
                $key = json_decode($backup->row_key, true, 512, JSON_THROW_ON_ERROR);
                $current = (array) DB::table($backup->table_name)->where($key)->first();

                if ($current == json_decode($backup->applied, true, 512, JSON_THROW_ON_ERROR)) {
                    continue;
                }

                if (isset($key['cms_page_id'])) {
                    $editedPages[] = $key['cms_page_id'];
                } elseif ($backup->table_name === 'cms_pages') {
                    $editedPages[] = $key['id'];
                }

                if (isset($key['section_id'])) {
                    $editedSections[] = $key['section_id'];
                } elseif ($backup->table_name === 'theme_sections') {
                    $editedSections[] = $key['id'];
                }
            }

            foreach ($backups as $backup) {
                $key = json_decode($backup->row_key, true, 512, JSON_THROW_ON_ERROR);
                $current = DB::table($backup->table_name)->where($key)->first();
                $applied = json_decode($backup->applied, true, 512, JSON_THROW_ON_ERROR);
                $pageId = $key['cms_page_id'] ?? ($backup->table_name === 'cms_pages' ? $key['id'] : null);
                $sectionId = $key['section_id'] ?? ($backup->table_name === 'theme_sections' ? $key['id'] : null);

                if (
                    (array) $current != $applied
                    || in_array($pageId, $editedPages, true)
                    || in_array($sectionId, $editedSections, true)
                ) {
                    continue;
                }

                if ($backup->original !== null) {
                    DB::table($backup->table_name)->where($key)->update(json_decode($backup->original, true, 512, JSON_THROW_ON_ERROR));
                } else {
                    DB::table($backup->table_name)->where($key)->delete();
                }
            }
        });

        Schema::dropIfExists('erosallure_branding_backups');
    }

    /**
     * Create every footer destination and update existing pages by slug, without fixed IDs.
     */
    protected function pages(object $channel, array $locales, array $pages): void
    {
        foreach ($pages as $page) {
            $existing = DB::table('cms_page_translations')->join('cms_page_channels', 'cms_page_channels.cms_page_id', '=', 'cms_page_translations.cms_page_id')
                ->where('cms_page_channels.channel_id', $channel->id)->where('url_key', $page['slug'])->first();

            $id = $existing?->cms_page_id ?? $this->insert('cms_pages', ['layout' => null, 'created_at' => now(), 'updated_at' => now()]);
            $this->apply('cms_page_channels', ['cms_page_id' => $id, 'channel_id' => $channel->id], []);

            foreach ($locales as $locale) {
                $this->apply('cms_page_translations', ['cms_page_id' => $id, 'locale' => $locale, 'url_key' => $page['slug']], [
                    'page_title' => $page['title'],
                    'html_content' => $page['html'],
                    'meta_title' => $page['meta_title'],
                    'meta_description' => $page['description'],
                    'meta_keywords' => '',
                ]);
            }
        }
    }

    /**
     * Replace default demo sections with editable content and SVG carousel assets.
     */
    protected function sections(object $channel, array $locales, array $content): void
    {
        $sections = DB::table('theme_sections')->where('channel_id', $channel->id)
            ->where(fn ($query) => $query->where('theme_code', 'default')->orWhereNull('theme_code'))
            ->orderBy('sort_order')->get();
        $staticIndex = 0;

        foreach ($sections as $section) {
            $options = null;
            $name = $section->name;

            if ($section->type === 'image_carousel') {
                $options = ['images' => array_map(function ($slide) use ($section) {
                    $path = 'themes/default/sections/'.$section->id.'/erosallure-'.$slide['image'];
                    Storage::put($path, file_get_contents(public_path('erosallure/carousel/'.$slide['image'])));
                    $slide['image'] = $path;

                    return $slide;
                }, $content['slides'])];
                $name = 'ErosAllure: featured collection';
            } elseif ($section->type === 'footer_links') {
                $options = ['column_1' => [], 'column_2' => []];

                foreach ($content['pages'] as $index => $page) {
                    $column = $index < 6 ? 'column_1' : 'column_2';
                    $options[$column][] = ['title' => $page['title'], 'url' => 'page/'.$page['slug']];
                }

                $name = 'ErosAllure: customer care links';
            } elseif ($section->type === 'services_content') {
                $options = ['services' => $content['services']];
                $name = 'ErosAllure: shopping with confidence';
            } elseif (
                $section->type === 'static_content'
                && isset($content['static'][$staticIndex])
            ) {
                $options = ['html' => $content['static'][$staticIndex], 'css' => ''];
                $name = 'ErosAllure: collection story '.++$staticIndex;
            } elseif (in_array($section->type, ['product_carousel', 'category_carousel'])) {
                foreach ($locales as $locale) {
                    $row = DB::table('theme_section_translations')->where('section_id', $section->id)->where('locale', $locale)->first();
                    $existing = json_decode($row?->options ?? '{}', true) ?? [];
                    $existing['title'] = $section->type === 'product_carousel' ? 'Explore ErosAllure' : 'Find your kind of pleasure';
                    $this->sectionTranslation($section->id, $locale, $existing);
                }
            }

            if ($options !== null) {
                $this->apply('theme_sections', ['id' => $section->id], ['name' => $name, 'updated_at' => now()]);

                foreach ($locales as $locale) {
                    $this->sectionTranslation($section->id, $locale, $options);
                }
            }
        }

        foreach (['image_carousel', 'footer_links', 'services_content'] as $type) {
            if (! $sections->contains('type', $type)) {
                $id = $this->insert('theme_sections', ['type' => $type, 'name' => 'ErosAllure '.$type, 'theme_code' => 'default', 'channel_id' => $channel->id, 'sort_order' => $type === 'image_carousel' ? 1 : 99, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $options = $type === 'services_content' ? ['services' => $content['services']] : [];

                if ($type === 'footer_links') {
                    $links = array_map(fn ($page) => ['title' => $page['title'], 'url' => 'page/'.$page['slug']], $content['pages']);
                    $options = ['column_1' => array_slice($links, 0, 6), 'column_2' => array_slice($links, 6)];
                } elseif ($type === 'image_carousel') {
                    $options = ['images' => array_map(function ($slide) use ($id) {
                        $path = 'themes/default/sections/'.$id.'/erosallure-'.$slide['image'];
                        Storage::put($path, file_get_contents(public_path('erosallure/carousel/'.$slide['image'])));
                        $slide['image'] = $path;

                        return $slide;
                    }, $content['slides'])];
                }

                foreach ($locales as $locale) {
                    $this->sectionTranslation($id, $locale, $options);
                }
            }
        }

        if (! $sections->contains('type', 'product_carousel')) {
            $id = $this->insert('theme_sections', ['type' => 'product_carousel', 'name' => 'ErosAllure: new discoveries', 'theme_code' => 'default', 'channel_id' => $channel->id, 'sort_order' => 4, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

            foreach ($locales as $locale) {
                $this->sectionTranslation($id, $locale, ['title' => 'New discoveries', 'filters' => ['sort' => 'created_at-desc', 'limit' => 8]]);
            }
        }
    }

    /**
     * Store published copy and clear stale demo drafts for the same section and locale.
     */
    protected function sectionTranslation(int $id, string $locale, array $options): void
    {
        $this->apply('theme_section_translations', ['section_id' => $id, 'locale' => $locale], ['options' => json_encode($options), 'draft_options' => null]);
    }

    /**
     * Set channel branding, search metadata and truthful promotional text.
     */
    protected function brand(object $channel, array $locales): void
    {
        foreach (['logo.png', 'favicon.ico'] as $file) {
            Storage::put('channel/'.$channel->id.'/erosallure-'.$file, file_get_contents(public_path('erosallure/brand/'.$file)));
        }

        $this->apply('channels', ['id' => $channel->id], ['logo' => 'channel/'.$channel->id.'/erosallure-logo.png', 'favicon' => 'channel/'.$channel->id.'/erosallure-favicon.ico', 'updated_at' => now()]);

        foreach ($locales as $locale) {
            $this->apply('channel_translations', ['channel_id' => $channel->id, 'locale' => $locale], [
                'name' => 'ErosAllure',
                'description' => 'Adult toys and intimate wellness essentials. United States delivery in discreet packaging.',
                'home_seo' => json_encode(['meta_title' => 'Adult Toys & Intimate Wellness | ErosAllure US', 'meta_description' => 'Explore adult toys, personal massagers and intimate wellness essentials at ErosAllure. Discreet packaging and delivery within the United States. Adults 18+.', 'meta_keywords' => '']),
                'updated_at' => now(),
            ]);
        }

        $values = [
            'general.content.header_offer.title' => 'Discreet packaging · United States delivery · Adults 18+',
            'general.content.header_offer.redirection_title' => 'Delivery details',
            'general.content.header_offer.redirection_link' => 'page/shipping-policy',
            'general.content.footer.copyright_content' => '',
            'catalog.rich_snippets.products.enable' => '1',
            'catalog.rich_snippets.products.show_sku' => '1',
            'catalog.rich_snippets.products.show_images' => '1',
            'catalog.rich_snippets.products.show_offers' => '1',
            'catalog.rich_snippets.products.show_ratings' => '1',
            'catalog.rich_snippets.categories.enable' => '1',
            'general.general.breadcrumbs.shop' => '1',
        ];

        foreach ($values as $code => $value) {
            $rows = DB::table('core_config')->where('code', $code)
                ->where(fn ($query) => $query->where('channel_code', $channel->code)->orWhereNull('channel_code'))->get();

            if ($rows->isEmpty()) {
                $this->apply('core_config', ['code' => $code, 'channel_code' => $channel->code, 'locale_code' => null], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                foreach ($rows as $row) {
                    $this->apply('core_config', ['id' => $row->id], ['value' => $value, 'updated_at' => now()]);
                }
            }
        }
    }

    /**
     * Update or insert one row and retain both its original and resulting values.
     */
    protected function apply(string $table, array $key, array $values): void
    {
        $original = DB::table($table)->where($key)->first();
        DB::table($table)->updateOrInsert($key, $values);
        $this->backup($table, $key, $original);
    }

    /**
     * Allocate a database-generated identity for a new parent record.
     */
    protected function insert(string $table, array $values): int
    {
        $id = DB::table($table)->insertGetId($values);
        $this->backup($table, ['id' => $id], null);

        return $id;
    }

    /**
     * Keep rollback data in the database without touching unrelated content or files.
     */
    protected function backup(string $table, array $key, ?object $original): void
    {
        DB::table('erosallure_branding_backups')->insert([
            'table_name' => $table,
            'row_key' => json_encode($key),
            'original' => $original ? json_encode($original) : null,
            'applied' => json_encode(DB::table($table)->where($key)->first()),
        ]);
    }
};
