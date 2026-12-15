<?php

use Database\Factories\BranchFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('saves a new inquiry for a published vehicle with one contact method', function (string $kind, array $contact): void {
    $product = ProductFactory::new()->published()->create(['kind' => $kind]);
    $branch = BranchFactory::new()->create();
    $stock = ['product_id' => $product->id, 'branch_id' => $branch->id, 'quantity' => 0];
    DB::table('branch_inventory')->insert($stock);

    $response = $this->postJson('/api/v1/storefront/inquiries', [
        'product_slug' => $product->slug,
        'customer_name' => 'Test Shopper',
        'message' => 'Is this model available for a showroom visit?',
        ...$contact,
    ])->assertCreated();

    $id = $response->json('data.id');
    expect($id)->toBeInt();
    $response->assertExactJson(['data' => ['id' => $id]]);
    $this->assertDatabaseHas('inquiries', [
        'id' => $id,
        'product_id' => $product->id,
        'customer_name' => 'Test Shopper',
        'customer_email' => $contact['customer_email'] ?? null,
        'customer_phone' => $contact['customer_phone'] ?? null,
        'message' => 'Is this model available for a showroom visit?',
        'status' => 'new',
    ]);
    $this->assertDatabaseHas('branch_inventory', $stock);
})->with([
    'motorcycle by email' => ['motorcycle', ['customer_email' => 'shopper@example.test']],
    'Bajaj by phone' => ['bajaj', ['customer_phone' => '+639000000000']],
]);

it('rejects invalid inquiry fields before inserting a row', function (array $overrides, array $errors): void {
    $product = ProductFactory::new()->published()->create(['kind' => 'motorcycle']);

    $this->postJson('/api/v1/storefront/inquiries', [
        'product_slug' => $product->slug,
        'customer_name' => 'Test Shopper',
        'customer_email' => 'shopper@example.test',
        ...$overrides,
    ])->assertUnprocessable()->assertJsonValidationErrors($errors);

    $this->assertDatabaseCount('inquiries', 0);
})->with([
    'missing slug' => [['product_slug' => null], ['product_slug']],
    'blank name' => [['customer_name' => ' '], ['customer_name']],
    'long name' => [['customer_name' => str_repeat('a', 101)], ['customer_name']],
    'no contact method' => [['customer_email' => null, 'customer_phone' => null], ['customer_email', 'customer_phone']],
    'invalid email' => [['customer_email' => 'not-an-email'], ['customer_email']],
    'overlong email' => [['customer_email' => str_repeat('a', 62).'@'.str_repeat('b', 40).'.test'], ['customer_email']],
    'invalid phone' => [['customer_email' => null, 'customer_phone' => 'not-a-phone'], ['customer_phone']],
    'long message' => [['message' => str_repeat('a', 1001)], ['message']],
]);

it('rejects ineligible and unknown products', function (?string $kind, string $status): void {
    $slug = $kind === null
        ? 'unknown-vehicle'
        : ProductFactory::new()->create(['kind' => $kind, 'status' => $status])->slug;

    $this->postJson('/api/v1/storefront/inquiries', [
        'product_slug' => $slug,
        'customer_name' => 'Test Shopper',
        'customer_phone' => '09000000000',
    ])->assertNotFound();

    $this->assertDatabaseCount('inquiries', 0);
})->with([
    'appliance' => ['appliance', 'published'],
    'e-bike' => ['e_bike', 'published'],
    'draft motorcycle' => ['motorcycle', 'draft'],
    'archived Bajaj' => ['bajaj', 'archived'],
    'unknown slug' => [null, 'published'],
]);

it('limits repeat inquiries for the same email and keeps catalog reads available', function (): void {
    $product = ProductFactory::new()->published()->create(['kind' => 'motorcycle']);
    $payload = [
        'product_slug' => $product->slug,
        'customer_name' => 'Test Shopper',
        'customer_email' => 'shopper@example.test',
    ];

    $this->getJson('/api/v1/storefront/categories')->assertOk();
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson('/api/v1/storefront/inquiries', $payload)->assertCreated();
    }

    $this->postJson('/api/v1/storefront/inquiries', $payload)
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
    $this->getJson('/api/v1/storefront/categories')->assertOk();
    $this->assertDatabaseCount('inquiries', 10);
});

it('caps inquiries from the same IP across different emails', function (): void {
    $product = ProductFactory::new()->published()->create(['kind' => 'bajaj']);
    $payload = ['product_slug' => $product->slug, 'customer_name' => 'Test Shopper'];

    for ($attempt = 1; $attempt <= 30; $attempt++) {
        $this->postJson('/api/v1/storefront/inquiries', [
            ...$payload, 'customer_email' => "shopper$attempt@example.test",
        ])->assertCreated();
    }

    $this->postJson('/api/v1/storefront/inquiries', [
        ...$payload, 'customer_email' => 'another-shopper@example.test',
    ])->assertTooManyRequests();
    $this->assertDatabaseCount('inquiries', 30);
});
