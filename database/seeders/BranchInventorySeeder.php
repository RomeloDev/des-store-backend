<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BranchInventorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $boholBranchId = DB::table('branches')
            ->where('slug', 'bohol')
            ->value('id');

        $cebuBranchId = DB::table('branches')
            ->where('slug', 'cebu')
            ->value('id');

        DB::table('branch_inventory')->updateOrInsert(
            ['product_id' => 1, 'branch_id' => $boholBranchId],
            ['quantity' => 10]
        );
        DB::table('branch_inventory')->updateOrInsert(
            ['product_id' => 1, 'branch_id' => $cebuBranchId],
            ['quantity' => 20]
        );
        DB::table('branch_inventory')->updateOrInsert(
            ['product_id' => 5, 'branch_id' => $boholBranchId],
            ['quantity' => 24]
        );
    }
}
