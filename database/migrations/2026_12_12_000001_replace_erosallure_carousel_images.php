<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    private const SECTION_ID = 1;

    private const IMAGES = [
        ['image' => 'themes/default/sections/1/erosallure-hero-intimacy.avif', 'alt' => 'Burgundy and purple personal massagers on clear display stands.'],
        ['image' => 'themes/default/sections/1/erosallure-hero-together.avif', 'alt' => 'Purple couples massager with a white remote control.'],
        ['image' => 'themes/default/sections/1/erosallure-hero-discreet.avif', 'alt' => 'Plain cardboard shipping box with a discreet packaging label.'],
    ];

    /** Replace only the three published images of the requested carousel. */
    public function up(): void
    {
        foreach (self::IMAGES as $image) {
            if (! Storage::exists($image['image'])) {
                throw new \RuntimeException('Missing carousel asset: '.$image['image']);
            }
        }

        DB::transaction(function () {
            $section = DB::table('theme_sections')
                ->where('id', self::SECTION_ID)
                ->where('theme_code', 'default')
                ->where('type', 'image_carousel')
                ->lockForUpdate()->first();

            if (! $section) {
                throw new \RuntimeException('Section 1 is not a default-theme image carousel.');
            }

            $rows = DB::table('theme_section_translations')
                ->where('section_id', self::SECTION_ID)->lockForUpdate()->get();

            if ($rows->isEmpty()) {
                throw new \RuntimeException('Carousel has no translated settings.');
            }

            foreach ($rows as $row) {
                $options = json_decode((string) $row->options, true, 512, JSON_THROW_ON_ERROR);

                if (! is_array($options['images'] ?? null) || count($options['images']) !== count(self::IMAGES)) {
                    throw new \RuntimeException('Expected exactly three published slides for locale '.$row->locale.'. No carousel data was changed.');
                }

                $originals = [];
                $index = 0;
                foreach ($options['images'] as &$slide) {
                    if (! is_array($slide) || ! is_string($slide['image'] ?? null) || trim($slide['image']) === '') {
                        throw new \RuntimeException('Invalid published slide for locale '.$row->locale.'.');
                    }
                    $oldPath = $slide['image'];
                    if (isset($originals[$oldPath])) {
                        throw new \RuntimeException('Duplicate published image for locale '.$row->locale.'.');
                    }
                    $replacement = self::IMAGES[$index++];
                    $originals[$oldPath] = $replacement;
                    $slide = array_replace($slide, $replacement);
                }
                unset($slide);

                $updates = ['options' => json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];

                // Keep unpublished copy, links and custom images. Only replace exact old published references.
                if ($row->draft_options !== null) {
                    $draft = json_decode((string) $row->draft_options, true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($draft['images'] ?? null)) {
                        $changed = false;
                        foreach ($draft['images'] as &$slide) {
                            if (is_array($slide) && is_string($slide['image'] ?? null) && isset($originals[$slide['image']])) {
                                $replacement = $originals[$slide['image']];
                                if ($slide['image'] !== $replacement['image'] || ($slide['alt'] ?? null) !== $replacement['alt']) {
                                    $slide = array_replace($slide, $replacement);
                                    $changed = true;
                                }
                            }
                        }
                        unset($slide);
                        if ($changed) {
                            $updates['draft_options'] = json_encode($draft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                        }
                    }
                }

                DB::table('theme_section_translations')->where('section_id', self::SECTION_ID)
                    ->where('locale', $row->locale)->update($updates);
            }
        });
    }

    /** Old images/alt text may be merchant-defined; restore from a database backup instead of guessing. */
    public function down(): void
    {
        throw new \RuntimeException('Restore the original section 1 translation options from your pre-migration database backup to reverse this content migration.');
    }
};
