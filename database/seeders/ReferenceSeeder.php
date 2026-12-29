<?php

namespace Database\Seeders;

use App\Support\ReferenceSeed;
use Illuminate\Database\Seeder;

/**
 * Fills the five dropdown catalogues. Runs on its own so a database can get its
 * pickers without re-seeding customers and systems.
 */
class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        ReferenceSeed::run();
    }
}
