<?php

namespace App\ErosAllure\Catalog;

use Webkul\Installer\Database\Seeders\DatabaseSeeder;

class InstallerSeeder extends DatabaseSeeder
{
    /** Fresh installations create the channel after migrations have run. */
    public function run($parameters = [])
    {
        parent::run($parameters);
        app(DepartmentInstaller::class)->install();
    }
}
