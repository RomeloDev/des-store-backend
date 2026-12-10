<?php

use Database\Factories\HomepageSlideFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('groups published slides by slot and exposes their public fields', function (): void {
    config(['filesystems.disks.public.url' => 'https://assets.example.test/storage']);

    $wide = HomepageSlideFactory::new()->published()->create([
        'title' => 'Shop appliance best sellers',
        'image_path' => 'homepage/best-sellers.webp',
        'alt_text' => 'Featured home appliances',
        'link_url' => 'https://desstrongmotors.com/best-seller/',
    ]);
    $square = HomepageSlideFactory::new()->published()->create([
        'slot' => 'square',
        'title' => 'Browse air conditioners',
        'image_path' => 'homepage/air-conditioning.jpg',
        'link_url' => '/categories/air-conditioning',
    ]);

    $this->getJson('/api/v1/storefront/homepage-slides')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                'wide' => [[
                    'id' => $wide->id,
                    'title' => 'Shop appliance best sellers',
                    'image_url' => 'https://assets.example.test/storage/homepage/best-sellers.webp',
                    'alt_text' => 'Featured home appliances',
                    'link_url' => 'https://desstrongmotors.com/best-seller/',
                ]],
                'square' => [[
                    'id' => $square->id,
                    'title' => 'Browse air conditioners',
                    'image_url' => 'https://assets.example.test/storage/homepage/air-conditioning.jpg',
                    'alt_text' => null,
                    'link_url' => '/categories/air-conditioning',
                ]],
            ],
        ]);
});

it('orders slides by sort order and breaks ties by id', function (): void {
    $last = HomepageSlideFactory::new()->published()->create(['sort_order' => 2]);
    $first = HomepageSlideFactory::new()->published()->create(['sort_order' => 1]);
    $second = HomepageSlideFactory::new()->published()->create(['sort_order' => 1]);

    $response = $this->getJson('/api/v1/storefront/homepage-slides')
        ->assertOk()
        ->assertJsonCount(3, 'data.wide');

    expect(array_column($response->json('data.wide'), 'id'))
        ->toBe([$first->id, $second->id, $last->id]);
});

it('excludes drafts when a slot contains published slides', function (): void {
    HomepageSlideFactory::new()->create(['title' => 'Unpublished banner']);
    $published = HomepageSlideFactory::new()->published()->create();

    $this->getJson('/api/v1/storefront/homepage-slides')
        ->assertOk()
        ->assertJsonCount(1, 'data.wide')
        ->assertJsonPath('data.wide.0.id', $published->id)
        ->assertJsonMissing(['title' => 'Unpublished banner']);
});

it('returns an empty array for a slot with no published slides', function (string $slot, string $otherSlot): void {
    HomepageSlideFactory::new()->create(['slot' => $otherSlot]);
    HomepageSlideFactory::new()->published()->create(['slot' => $slot]);

    $this->getJson('/api/v1/storefront/homepage-slides')
        ->assertOk()
        ->assertJsonCount(1, "data.{$slot}")
        ->assertJsonPath("data.{$otherSlot}", []);
})->with([
    'empty square slot' => ['wide', 'square'],
    'empty wide slot' => ['square', 'wide'],
]);

it('returns both empty slots when there are no slides', function (): void {
    $this->getJson('/api/v1/storefront/homepage-slides')
        ->assertOk()
        ->assertExactJson(['data' => ['wide' => [], 'square' => []]]);
});
