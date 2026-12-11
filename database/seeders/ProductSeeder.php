<?php

namespace Database\Seeders;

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

        $hondaCategoryId = DB::table('categories')
            ->where('slug', 'honda')
            ->value('id');

        $hondaBrandId = DB::table('brands')
            ->where('slug', 'honda')
            ->value('id');

        if ($windowTypeId === null || $splitTypeId === null || $sharpId === null || $panasonicId === null || $hondaCategoryId === null || $hondaBrandId === null) {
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

        DB::table('products')->updateOrInsert(
            ['sku' => 'WW160ST'],
            [
                'category_id' => $hondaCategoryId,
                'brand_id' => $hondaBrandId,
                'kind' => 'motorcycle',
                'slug' => 'honda-ww160st',
                'name' => 'HONDA PCX160 (ROADSYNC)',
                'short_description' => null,
                'price_centavos' => 16110000,
                'compare_at_price_centavos' => null,
                'specifications' => json_encode([
                    [
                        'title' => 'Technical specifications',
                        'rows' => [
                            ['label' => 'Engine Type', 'value' => '4-Stroke, 4-Valve, SOHC, Liquid-Cooled, eSP+'],
                            ['label' => 'Displacement', 'value' => '157cc'],
                            ['label' => 'Bore and Stroke', 'value' => '60.0 x 55.5 mm'],
                            ['label' => 'Compression Ratio', 'value' => '11.0:1'],
                            ['label' => 'Fuel System', 'value' => 'PGM-FI'],
                            ['label' => 'Ignition System', 'value' => 'Fully Transistorized'],
                            ['label' => 'Transmission', 'value' => 'V-Matic Automatic'],
                            ['label' => 'Final Drive', 'value' => 'Belt'],
                            ['label' => 'Front Suspension', 'value' => 'Telescopic Fork'],
                            ['label' => 'Rear Suspension', 'value' => 'Twin Shock'],
                            ['label' => 'Front Brake', 'value' => 'Disc'],
                            ['label' => 'Rear Brake', 'value' => 'Disc'],
                            ['label' => 'Front Tire', 'value' => '100/80-14M/C 48P Tubeless'],
                            ['label' => 'Rear Tire', 'value' => '120/70-14M/C 61P Tubeless'],
                            ['label' => 'Type', 'value' => 'Top Load'],
                            ['label' => 'Fuel Tank Capacity', 'value' => '8.1L'],
                            ['label' => 'Overall Length', 'value' => '1,923 mm'],
                            ['label' => 'Overall Width', 'value' => '745 mm'],
                            ['label' => 'Overall Height', 'value' => '1,107 mm'],
                            ['label' => 'Wheelbase', 'value' => '1,313 mm'],
                            ['label' => 'Seat Height', 'value' => '769 mm'],
                            ['label' => 'Curb Weight', 'value' => '131 kg'],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
                'status' => 'published',
            ]
        );
    }
}
