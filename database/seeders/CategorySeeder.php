<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('categories')->updateOrInsert(
            ['slug' => 'appliances'],
            ['name' => 'Appliances', 'parent_id' => null]
        );

        DB::table('categories')->updateOrInsert(
            ['slug' => 'motorcycle'],
            ['name' => 'Motorcycle', 'parent_id' => null]
        );

        $appliancesId = DB::table('categories')
            ->where('slug', 'appliances')
            ->value('id');

        DB::table('categories')->updateOrInsert(
            ['slug' => 'air-conditioning'],
            ['name' => 'Air Conditioning', 'parent_id' => $appliancesId],
        );

        DB::table('categories')->updateOrInsert(
            ['slug' => 'laundry'],
            ['name' => 'Laundry', 'parent_id' => $appliancesId]
        );

        $airconditioningId = DB::table('categories')
            ->where('slug', 'air-conditioning')
            ->value('id');

        DB::table('categories')->updateOrInsert(
            ['slug' => 'window-type'],
            ['name' => 'Window Type', 'parent_id' => $airconditioningId],
        );

        DB::table('categories')->updateOrInsert(
            ['slug' => 'split-type'],
            ['name' => 'Split Type', 'parent_id' => $airconditioningId],
        );
    }
}
