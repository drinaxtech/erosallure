<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Place the original category section before the original product row. */
    public function up(): void
    {
        $this->swap(5, 4);
    }

    /** Restore the original ordering when the two sections still occupy these positions. */
    public function down(): void
    {
        $this->swap(4, 5);
    }

    /** Preserve merchant reordering and unpublished section positions. */
    private function swap(int $categories, int $products): void
    {
        DB::transaction(function () use ($categories, $products) {
            $query = DB::table('theme_sections')
                ->where('channel_id', DB::table('channels')->select('id')->where('code', 'default'))
                ->where('theme_code', 'default')
                ->whereIn('sort_order', [$categories, $products]);
            $rows = $query->lockForUpdate()->get();
            $grid = $rows->firstWhere('name', 'ErosAllure: collection story 2');
            $rail = $rows->firstWhere('name', 'ErosAllure: new discoveries');

            if ($rows->count() !== 2
                || (int) ($grid->sort_order ?? 0) !== $categories
                || (int) ($rail->sort_order ?? 0) !== $products
                || $grid->draft_sort_order !== null
                || $rail->draft_sort_order !== null
            ) {
                return;
            }

            DB::table('theme_sections')->where('id', $grid->id)->update(['sort_order' => $products]);
            DB::table('theme_sections')->where('id', $rail->id)->update(['sort_order' => $categories]);
        });
    }
};
