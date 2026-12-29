<?php

namespace Database\Seeders;

use App\Support\CatalogueSeed;
use Illuminate\Database\Seeder;

/**
 * Fills the two catalogues the panels are built from: the 376 chemical names
 * and the 47 water-quality parameters. Runs on its own so a database can get
 * its pickers without re-seeding customers and systems.
 */
class CatalogueSeeder extends Seeder
{
    public function run(): void
    {
        CatalogueSeed::run();
    }
}
