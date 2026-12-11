<?php

use Database\Factories\CategoryFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns Air Conditioning and only its direct children under data', function (): void {
    config(['filesystems.disks.public.url' => 'https://assets.example.test/storage']);

    $airConditioning = CategoryFactory::new()->create([
        'name' => 'Air Conditioning',
        'slug' => 'air-conditioning',
        'icon' => 'category_icons/air-vent.svg',
    ]);
    $windowType = CategoryFactory::new()->create([
        'name' => 'Window Type',
        'slug' => 'window-type',
        'parent_id' => $airConditioning->id,
    ]);
    CategoryFactory::new()->create([
        'name' => 'Split Type',
        'slug' => 'split-type',
        'parent_id' => $airConditioning->id,
    ]);
    CategoryFactory::new()->create(['slug' => 'window-subcategory', 'parent_id' => $windowType->id]);
    CategoryFactory::new()->create(['slug' => 'laundry']);

    $response = $this->getJson('/api/v1/storefront/categories/air-conditioning')
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['id', 'name', 'slug', 'icon', 'children' => ['*' => ['name', 'slug']]]])
        ->assertJsonPath('data.id', $airConditioning->id)
        ->assertJsonPath('data.name', 'Air Conditioning')
        ->assertJsonPath('data.slug', 'air-conditioning')
        ->assertJsonPath('data.icon', 'https://assets.example.test/storage/category_icons/air-vent.svg');

    expect(collect($response->json('data.children'))->sortBy('slug')->values()->all())->toBe([
        ['name' => 'Split Type', 'slug' => 'split-type'],
        ['name' => 'Window Type', 'slug' => 'window-type'],
    ]);
});

it('returns an empty children array for Window Type', function (): void {
    $parent = CategoryFactory::new()->create(['slug' => 'air-conditioning']);
    $windowType = CategoryFactory::new()->create([
        'name' => 'Window Type',
        'slug' => 'window-type',
        'parent_id' => $parent->id,
    ]);

    $this->getJson('/api/v1/storefront/categories/window-type')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                'id' => $windowType->id,
                'name' => 'Window Type',
                'slug' => 'window-type',
                'icon' => null,
                'children' => [],
            ],
        ]);
});

it('returns 404 for an unknown category detail slug', function (): void {
    $this->getJson('/api/v1/storefront/categories/missing-category')
        ->assertNotFound();
});
