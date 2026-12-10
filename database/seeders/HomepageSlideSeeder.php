<?php

namespace Database\Seeders;

use App\Models\HomepageSlide;
use Illuminate\Database\Seeder;

class HomepageSlideSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        HomepageSlide::updateOrCreate(
            ['slot' => 'wide', 'image_path' => 'homepage/best-sellers.webp'],
            [
                'title' => 'Shop appliance best sellers',
                'link_url' => 'https://desstrongmotors.com/best-seller/',
                'sort_order' => 0,
                'is_published' => true,
            ],
        );

        HomepageSlide::updateOrCreate(
            ['slot' => 'square', 'image_path' => 'homepage/square_sample_slide.jpg'],
            [
                'title' => 'Sample Square Slide',
                'link_url' => '/categories/air-conditioning',
                'sort_order' => 0,
                'is_published' => true,
            ],
        );
    }
}
