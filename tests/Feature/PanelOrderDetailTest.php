<?php

use App\Models\User;
use Database\Factories\BranchFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('lets staff see saved delivery details and checkout prices after catalog changes', function (): void {
    $branch = BranchFactory::new()->create(['name' => 'Cebu Branch']);
    $product = ProductFactory::new()->published()->create([
        'name' => 'Original Appliance',
        'price_centavos' => 62500,
    ]);
    DB::table('branch_inventory')->insert([
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'quantity' => 3,
    ]);

    $guestHeaders = ['X-Guest-Cart-Token' => str_repeat('a', 64)];
    $quote = $this->postJson('/api/v1/storefront/cart/items', [
        'product_slug' => $product->slug,
        'branch_slug' => $branch->slug,
        'quantity' => 2,
    ], $guestHeaders)->assertOk()->json('data.quote');

    $reference = $this->postJson('/api/v1/storefront/cart/checkout', [
        'customer_name' => 'Order Detail Shopper',
        'phone' => '09000000000',
        'delivery_address' => 'Fixture delivery address',
        'quote' => $quote,
    ], $guestHeaders)->assertOk()->json('data.reference');

    $product->update(['name' => 'Renamed Appliance', 'price_centavos' => 75000]);
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $response = $this->getJson("/api/v1/panel/orders/$reference")
        ->assertOk()
        ->assertJsonPath('data.reference', $reference)
        ->assertJsonPath('data.branch_name', 'Cebu Branch')
        ->assertJsonPath('data.customer_name', 'Order Detail Shopper')
        ->assertJsonPath('data.phone', '09000000000')
        ->assertJsonPath('data.delivery_address', 'Fixture delivery address')
        ->assertJsonPath('data.items', [[
            'name' => 'Original Appliance',
            'quantity' => 2,
            'unit_price_centavos' => 62500,
            'subtotal_centavos' => 125000,
        ]]);

    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
});

it('requires authentication to view a panel order', function (): void {
    $reference = Str::ulid();

    $this->getJson("/api/v1/panel/orders/$reference")->assertUnauthorized();
});

it('denies users without permission before looking up the order', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'content_creator']), 'web');
    $reference = Str::ulid();

    $this->getJson("/api/v1/panel/orders/$reference")->assertForbidden();
});

it('returns not found for unmatched order references', function (string $reference): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->getJson("/api/v1/panel/orders/$reference")->assertNotFound();
})->with([
    'unknown valid reference' => ['01K00000000000000000000000'],
    'malformed reference' => ['invalid-reference'],
]);
