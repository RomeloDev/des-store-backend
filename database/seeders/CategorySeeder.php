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
            ['name' => 'Appliances', 'parent_id' => null, 'icon' => 'category_icons/refrigerator.svg']
        );

        DB::table('categories')->updateOrInsert(
            ['slug' => 'motorcycle'],
            ['name' => 'Motorcycle', 'parent_id' => null, 'icon' => 'category_icons/person-cycling.svg']
        );

        DB::table('categories')->updateOrInsert(
            ['slug' => 'e-bikes'],
            ['name' => 'E-Bikes', 'parent_id' => null]
        );

        $appliancesId = DB::table('categories')
            ->where('slug', 'appliances')
            ->value('id');

        DB::table('categories')->updateOrInsert(
            ['slug' => 'air-conditioning'],
            ['name' => 'Air Conditioning', 'parent_id' => $appliancesId, 'icon' => 'category_icons/air-vent.svg'],
        );

        DB::table('categories')->updateOrInsert(
            ['slug' => 'laundry'],
            ['name' => 'Laundry', 'parent_id' => $appliancesId, 'icon' => 'category_icons/washing-machine.svg']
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

        $laundryId = DB::table('categories')
            ->where('slug', 'laundry')
            ->value('id');

        DB::table('categories')->updateOrInsert(
            ['slug' => 'washer-and-dryer'],
            ['name' => 'Washer & Dryer', 'parent_id' => $laundryId],
        );

        $washerAndDryerId = DB::table('categories')
            ->where('slug', 'washer-and-dryer')
            ->value('id');

        DB::table('categories')->updateOrInsert(
            ['slug' => 'single-tub'],
            ['name' => 'Single Tub', 'parent_id' => $washerAndDryerId],
        );

        DB::table('categories')->updateOrInsert(
            ['slug' => 'twin-tub'],
            ['name' => 'Twin Tub', 'parent_id' => $washerAndDryerId],
        );

        DB::table('categories')->updateOrInsert(
            ['slug' => 'fully-automatic'],
            ['name' => 'Fully Automatic', 'parent_id' => $washerAndDryerId],
        );

        // Motorcycle subcategories
        $motorcycleId = DB::table('categories')
            ->where('slug', 'motorcycle')
            ->value('id');

        $motocycleSubCategories = [
            ['slug' => 'yamaha', 'name' => 'Yamaha'],
            ['slug' => 'suzuki', 'name' => 'Suzuki'],
            ['slug' => 'kawasaki', 'name' => 'Kawasaki'],
            ['slug' => 'honda', 'name' => 'Honda'],
        ];

        foreach ($motocycleSubCategories as $subcategory) {
            DB::table('categories')->updateOrInsert(
                ['slug' => $subcategory['slug']],
                ['name' => $subcategory['name'], 'parent_id' => $motorcycleId]
            );
        }
    }
}
