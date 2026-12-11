<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProductImageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $sharp_af_t522cm = Product::where('slug', 'sharp-af-t522cm')->firstOrFail();

        $sharpProductImage = [
            [
                'path' => '/storage/products/sharp-af-t522cm.png',
                'alt_text' => 'Sharp AF-T522CM Window Type Air Conditioner',
                'sort_order' => 0,
            ],
            [
                'path' => '/storage/products/sharp-af-t522cm-With-ICC-42.png',
                'alt_text' => 'Sharp AF-T522CM Window Type Air Conditioner with ICC-42',
                'sort_order' => 1,
            ]
        ];

        $honda_ww160st = Product::where('slug', 'honda-ww160st')->firstOrFail();

        $motorcyleProductImage = [
            [
                'path' => '/storage/products/PCX-STANDARD-Premier-Red-Metallic.png',
                'alt_text' => 'Honda PCX160 (Roadsync) Standard Model in Premier Red Metallic',
                'sort_order' => 0,
            ],
        ];

        foreach ($sharpProductImage as $image) {
            $sharp_af_t522cm->images()->updateOrCreate(
                ['path' => $image['path']],
                [
                    'alt_text' => $image['alt_text'],
                    'sort_order' => $image['sort_order'],
                ],
            );
        }

        foreach ($motorcyleProductImage as $image) {
            $honda_ww160st->images()->updateOrCreate(
                ['path' => $image['path']],
                [
                    'alt_text' => $image['alt_text'],
                    'sort_order' => $image['sort_order'],
                ],
            );
        }
    }
}
