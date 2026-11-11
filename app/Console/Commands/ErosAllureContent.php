<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ErosAllureContent extends Command
{
    /**
     * Command signature for installations seeded after the branding migration.
     */
    protected $signature = 'erosallure:install-content';

    /**
     * Description shown in the command list.
     */
    protected $description = 'Install ErosAllure content once after a fresh Bagisto installation.';

    /**
     * Apply branded content once, preserving any later administrator edits.
     */
    public function handle(): int
    {
        if (Schema::hasTable('erosallure_branding_backups') && DB::table('erosallure_branding_backups')->exists()) {
            $this->info('ErosAllure content is already installed. Edit pages in CMS and sections in Appearance.');

            return self::SUCCESS;
        }

        if (! DB::table('channels')->exists()) {
            $this->error('Finish installing and seeding Bagisto before installing ErosAllure content.');

            return self::FAILURE;
        }

        $migration = require database_path('migrations/2026_11_10_190100_brand_erosallure_storefront.php');
        $migration->up();
        $this->call('optimize:clear');
        $this->info('ErosAllure pages, sections and branding installed.');

        return self::SUCCESS;
    }
}
