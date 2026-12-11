<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BrandSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('brands')->updateOrInsert(
            ['slug' => 'samsung'],
            ['name' => 'Samsung']
        );
        DB::table('brands')->updateOrInsert(
            ['slug' => 'lg'],
            ['name' => 'LG']
        );
        DB::table('brands')->updateOrInsert(
            ['slug' => 'sharp'],
            ['name' => 'Sharp']
        );
        DB::table('brands')->updateOrInsert(
            ['slug' => 'panasonic'],
            ['name' => 'Panasonic']
        );
        DB::table('brands')->updateOrInsert(
            ['slug' => 'honda'],
            ['name' => 'Honda']
        );
    }
}
