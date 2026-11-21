<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Replace supplier branding in existing product copy without changing URLs or sourcing records.
     */
    public function up(): void
    {
        $attributeIds = DB::table('attributes')
            ->whereIn('code', ['description', 'short_description', 'meta_description'])
            ->pluck('id')
            ->all();

        if ($attributeIds) {
            DB::table('product_attribute_values')
                ->select('id', 'text_value')
                ->whereIn('attribute_id', $attributeIds)
                ->whereNotNull('text_value')
                ->chunkById(200, function ($rows): void {
                    foreach ($rows as $row) {
                        $updated = $this->replaceVisibleBrand($row->text_value);

                        if ($updated !== $row->text_value) {
                            DB::table('product_attribute_values')
                                ->where('id', $row->id)
                                ->update(['text_value' => $updated]);
                        }
                    }
                });
        }

        DB::table('product_flat')
            ->select('id', 'description', 'short_description', 'meta_description')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $changes = [];

                    foreach (['description', 'short_description', 'meta_description'] as $column) {
                        if ($row->{$column} === null) {
                            continue;
                        }

                        $updated = $this->replaceVisibleBrand($row->{$column});

                        if ($updated !== $row->{$column}) {
                            $changes[$column] = $updated;
                        }
                    }

                    if ($changes) {
                        $changes['updated_at'] = now();
                        DB::table('product_flat')->where('id', $row->id)->update($changes);
                    }
                }
            });
    }

    /**
     * Retain corrected merchant-facing copy instead of restoring outdated supplier branding.
     */
    public function down(): void
    {
    }

    /**
     * Replace only visible standalone brand text, preserving HTML tags and supplier URLs.
     */
    private function replaceVisibleBrand(string $value): string
    {
        return preg_replace_callback(
            '~<[^>]*>|(?<![\p{L}\p{N}_/.])aliexpress(?![\p{L}\p{N}_/.])~iu',
            static fn (array $matches): string => str_starts_with($matches[0], '<') ? $matches[0] : 'ErosAllure',
            $value
        );
    }
};
