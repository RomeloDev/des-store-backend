<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $windowTypeId = DB::table('categories')
            ->where('slug', 'window-type')
            ->value('id');

        $splitTypeId = DB::table('categories')
            ->where('slug', 'split-type')
            ->value('id');

        $sharpId = DB::table('brands')
            ->where('slug', 'sharp')
            ->value('id');

        $panasonicId = DB::table('brands')
            ->where('slug', 'panasonic')
            ->value('id');

        if ($windowTypeId === null || $splitTypeId === null || $sharpId === null || $panasonicId === null) {
            throw new \RuntimeException('Seed Window Type, Split Type, Sharp, and Panasonic before running ProductSeeder.');
        }

        DB::table('products')->updateOrInsert(
            ['sku' => 'AF-T522CM'],
            [
                'category_id' => $windowTypeId,
                'brand_id' => $sharpId,
                'kind' => 'appliance',
                'slug' => 'sharp-af-t522cm',
                'name' => 'Sharp Window Type AC | AF-T522CM',
                'short_description' => '0.5 HP Manual Window Type Aircon',
                'price_centavos' => 1082000,
                'specifications' => json_encode([
                    [
                        'title' => 'Technical specifications',
                        'rows' => [
                            ['label' => 'Rated input', 'value' => '510 W'],
                            ['label' => 'Refrigerant', 'value' => 'R32'],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
                'status' => 'published',
            ],
        );

        DB::table('products')->updateOrInsert(
            ['sku' => 'CW-N620JPH'],
            [
                'category_id' => $windowTypeId,
                'brand_id' => $panasonicId,
                'kind' => 'appliance',
                'slug' => 'panasonic-cw-n620jph',
                'name' => 'Panasonic Window Type AC | CW-N620JPH',
                'short_description' => '0.5 HP Standard Window Type Aircon',
                'price_centavos' => 1280500,
                'specifications' => json_encode([
                    [
                        'title' => 'Technical specifications',
                        'rows' => [
                            ['label' => 'Weight', 'value' => '28kg'],
                            ['label' => 'Dimension', 'value' => '66x51x47 cm'],
                            ['label' => 'Aircon Capacity', 'value' => '0.5HP - 0.8HP'],
                            ['label' => 'Aircon Technology', 'value' => 'Manual'],
                            ['label' => 'Other Technology', 'value' => 'Non-Inverter'],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
                'status' => 'published',
            ],
        );

        DB::table('products')->updateOrInsert(
            ['sku' => 'AH-X10BEF'],
            [
                'category_id' => $splitTypeId,
                'brand_id' => $sharpId,
                'kind' => 'appliance',
                'slug' => 'sharp-ah-x10bef',
                'name' => 'Sharp J-Tech Split Type AC | AH-X10BEF',
                'short_description' => '1.0 HP J-Tech Inverter Entry Split Type Aircon',
                'price_centavos' => 3151000,
                'compare_at_price_centavos' => null,
                'specifications' => json_encode([
                    [
                        'title' => 'Technical specifications',
                        'rows' => [
                            ['label' => 'Cooling Capacity (BTU/HR)', 'value' => '9,500kJ'],
                            ['label' => 'Power Input (W)', 'value' => '870W'],
                            ['label' => 'EER (BTU/W)', 'value' => '3.03'],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
                'status' => 'published',
            ]
        );
    }
}
