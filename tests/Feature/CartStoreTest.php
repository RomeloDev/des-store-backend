<?php

use Database\Factories\BranchFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->product = ProductFactory::new()->published()->create(['price_centavos' => 125000]);
    $this->cebu = BranchFactory::new()->create(['name' => 'Cebu', 'slug' => 'cebu']);
    $this->bohol = BranchFactory::new()->create(['name' => 'Bohol', 'slug' => 'bohol']);

    DB::table('branch_inventory')->insert([
        ['product_id' => $this->product->id, 'branch_id' => $this->cebu->id, 'quantity' => 3],
        ['product_id' => $this->product->id, 'branch_id' => $this->bohol->id, 'quantity' => 5],
    ]);

    $this->token = str_repeat('a', 64);
    $this->withHeader('X-Guest-Cart-Token', $this->token);
    $this->payload = [
        'product_slug' => $this->product->slug,
        'branch_slug' => $this->cebu->slug,
        'quantity' => 1,
    ];
});

it('adds the same product twice as one line without changing branch stock', function (): void {
    $first = $this->postJson('/api/v1/storefront/cart/items', $this->payload)
        ->assertOk()
        ->assertJsonPath('data.items.0.quantity', 1);

    $this->postJson('/api/v1/storefront/cart/items', $this->payload)
        ->assertOk()
        ->assertJsonPath('data.branch.slug', 'cebu')
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.id', $first->json('data.items.0.id'))
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.item_count', 2)
        ->assertJsonPath('data.subtotal_centavos', 250000)
        ->assertJsonMissingPath('data.guest_token_hash');

    $this->assertDatabaseCount('carts', 1);
    $this->assertDatabaseCount('cart_items', 1);
    $this->assertDatabaseHas('carts', [
        'branch_id' => $this->cebu->id,
        'guest_token_hash' => hash('sha256', $this->token),
    ]);
    $this->assertDatabaseHas('cart_items', ['product_id' => $this->product->id, 'quantity' => 2]);
    $this->assertDatabaseHas('branch_inventory', [
        'product_id' => $this->product->id,
        'branch_id' => $this->cebu->id,
        'quantity' => 3,
    ]);
});

it('rejects an add when the resulting quantity exceeds selected branch stock', function (): void {
    $twoUnits = [...$this->payload, 'quantity' => 2];
    $this->postJson('/api/v1/storefront/cart/items', $twoUnits)->assertOk();

    $this->postJson('/api/v1/storefront/cart/items', $twoUnits)
        ->assertConflict()
        ->assertJsonPath('message', 'There is not enough stock at the selected branch.');

    $this->assertDatabaseCount('cart_items', 1);
    $this->assertDatabaseHas('cart_items', ['product_id' => $this->product->id, 'quantity' => 2]);
});

it('rolls back a new cart when its first add exceeds selected branch stock', function (): void {
    $this->postJson('/api/v1/storefront/cart/items', [...$this->payload, 'quantity' => 4])
        ->assertConflict();

    $this->assertDatabaseCount('carts', 0);
    $this->assertDatabaseCount('cart_items', 0);
});

it('rejects a different branch while the guest cart has items', function (): void {
    $this->postJson('/api/v1/storefront/cart/items', $this->payload)->assertOk();

    $this->postJson('/api/v1/storefront/cart/items', [...$this->payload, 'branch_slug' => $this->bohol->slug])
        ->assertConflict()
        ->assertJsonPath('message', 'Your cart already uses another branch.');

    $this->assertDatabaseCount('carts', 1);
    $this->assertDatabaseHas('carts', ['branch_id' => $this->cebu->id]);
    $this->assertDatabaseCount('cart_items', 1);
    $this->assertDatabaseHas('cart_items', ['product_id' => $this->product->id, 'quantity' => 1]);
});
