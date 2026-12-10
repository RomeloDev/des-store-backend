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
        $product = Product::where('slug', 'sharp-af-t522cm')->firstOrFail();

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

        foreach ($sharpProductImage as $image) {
            $product->images()->updateOrCreate(
                ['path' => $image['path']],
                [
                    'alt_text' => $image['alt_text'],
                    'sort_order' => $image['sort_order'],
                ],
            );
        }
    }
}
