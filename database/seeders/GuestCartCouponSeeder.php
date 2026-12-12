<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GuestCartCouponSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('coupons')->updateOrInsert(
            ['code' => 'DEMO100'],
            ['amount_centavos' => 10000, 'is_active' => true],
        );
    }
}
