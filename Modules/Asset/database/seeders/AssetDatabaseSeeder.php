<?php

namespace Modules\Asset\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Asset\Models\AssetCategory;

class AssetDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (['Furniture', 'Electronics', 'Computers & IT Equipment', 'Vehicles', 'Building & Fixtures', 'Lab Equipment', 'Sports Equipment'] as $name) {
            AssetCategory::firstOrCreate(['name' => $name]);
        }
    }
}
