<?php

use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->reviewPayload = [
        'content' => 'The air conditioner works well.',
        'rating' => 5,
        'reviewer_name' => 'Demo Reviewer',
        'reviewer_email' => 'reviewer@example.test',
    ];
});

it('keeps the saved reviewer email out of the submission and public list', function (): void {
    $product = ProductFactory::new()->published()->create();
    $url = "/api/v1/storefront/products/{$product->slug}/reviews";

    $created = $this->postJson($url, $this->reviewPayload)
        ->assertCreated()
        ->assertJsonMissingPath('data.reviewer_email');

    $reviewId = $created->json('data.id');
    $this->assertDatabaseHas('reviews', [
        'id' => $reviewId,
        'product_id' => $product->id,
        'reviewer_email' => $this->reviewPayload['reviewer_email'],
    ]);

    $this->getJson($url)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $reviewId)
        ->assertJsonPath('data.0.reviewer_name', 'Demo Reviewer')
        ->assertJsonMissingPath('data.0.reviewer_email');
});

it('returns 404 when listing reviews on an unpublished product', function (string $status): void {
    $product = ProductFactory::new()->create(['status' => $status]);

    $this->getJson("/api/v1/storefront/products/{$product->slug}/reviews")->assertNotFound();
})->with(['draft', 'archived']);

it('returns 404 and saves no review when submitting to an unpublished product', function (string $status): void {
    $product = ProductFactory::new()->create(['status' => $status]);

    $this->postJson("/api/v1/storefront/products/{$product->slug}/reviews", $this->reviewPayload)
        ->assertNotFound();

    $this->assertDatabaseCount('reviews', 0);
})->with(['draft', 'archived']);

it('keeps catalog reads separate from the review submission allowance', function (): void {
    $product = ProductFactory::new()->published()->create();
    $url = "/api/v1/storefront/products/{$product->slug}/reviews";

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->getJson('/api/v1/storefront/categories')->assertOk();
    }

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson($url, $this->reviewPayload)->assertCreated();
    }

    $this->postJson($url, $this->reviewPayload)->assertTooManyRequests();
    $this->getJson('/api/v1/storefront/categories')->assertOk();
    $this->assertDatabaseCount('reviews', 10);
});
