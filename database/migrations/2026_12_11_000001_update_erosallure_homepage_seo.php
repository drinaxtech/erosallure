<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The audited English channel values and their replacements.
     */
    private const COPY = [
        'meta_title' => [
            'Adult Toys & Intimate Wellness | ErosAllure US',
            'Adult Toys & Sexual Wellness – Discreet US Delivery',
        ],
        'meta_description' => [
            'Explore adult toys, personal massagers and intimate wellness essentials at ErosAllure. Discreet packaging and delivery within the United States. Adults 18+.',
            'Shop vibrators, massagers, couples’ toys and intimate essentials. Plain outer packaging, US delivery and a clear return policy. Adults 18+.',
        ],
    ];

    /**
     * Update the English homepage fields that still contain the audited copy.
     */
    public function up(): void
    {
        $this->replaceCopy(0, 1);
    }

    /**
     * Restore the previous copy only where the replacement is still present.
     */
    public function down(): void
    {
        $this->replaceCopy(1, 0);
    }

    /**
     * Preserve the channel's other metadata and any independent editorial changes.
     */
    private function replaceCopy(int $from, int $to): void
    {
        DB::transaction(function () use ($from, $to) {
            $translation = DB::table('channel_translations')
                ->where('channel_id', DB::table('channels')->select('id')->where('code', 'default'))
                ->where('locale', 'en');

            $stored = $translation->lockForUpdate()->value('home_seo');

            if ($stored === null) {
                return;
            }

            $original = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
            $updated = $original;

            foreach (self::COPY as $key => $values) {
                if (($original[$key] ?? null) === $values[$from]) {
                    $updated[$key] = $values[$to];
                }
            }

            if ($updated !== $original) {
                $translation->update(['home_seo' => json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
        });
    }
};
