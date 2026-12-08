<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('branches')->updateOrInsert(
            ['slug' => 'bohol'],
            ['name' => 'Bohol Branch', 'city' => 'Tagbilaran City', 'province' => 'Bohol', 'is_active' => true]
        );
        DB ::table('branches')->updateOrInsert(
            ['slug' => 'cebu'],
            ['name' => 'Cebu Branch', 'city' => 'Cebu City', 'province' => 'Cebu', 'is_active' => true]
        );
    }
}
