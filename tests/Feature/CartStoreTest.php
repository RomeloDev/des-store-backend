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

it('reads only the current guest cart and scopes item changes to it', function (): void {
    $base = '/api/v1/storefront/cart';
    $item = $this->postJson("$base/items", $this->payload)->assertOk()->json('data.items.0.id');
    $this->getJson($base)->assertOk()->assertJsonPath('data.items.0.id', $item)
        ->assertJsonMissingPath('data.guest_token_hash');

    $this->withHeader('X-Guest-Cart-Token', str_repeat('b', 64));
    $this->getJson($base)->assertOk()->assertJsonPath('data.items', []);
    $this->postJson("$base/items", $this->payload)->assertOk();
    $this->deleteJson("$base/items/$item")->assertNotFound();
    $this->patchJson("$base/items/$item", ['quantity' => 2])->assertNotFound();

    $this->withHeader('X-Guest-Cart-Token', $this->token);
    $this->patchJson("$base/items/$item", ['quantity' => 0])->assertUnprocessable();
    $this->patchJson("$base/items/$item", ['quantity' => 4])->assertConflict();
    $this->patchJson("$base/items/$item", ['quantity' => 3])->assertOk()->assertJsonPath('data.item_count', 3);
    $this->deleteJson("$base/items/$item")->assertOk()->assertJsonPath('data.items', []);
    $this->postJson("$base/items", [...$this->payload, 'branch_slug' => 'bohol'])->assertOk()
        ->assertJsonPath('data.branch.slug', 'bohol');
});

it('applies and removes a valid coupon and rejects an unknown code', function (): void {
    $base = '/api/v1/storefront/cart';
    DB::table('coupons')->insert(['code' => 'DEMO100', 'amount_centavos' => 10000, 'is_active' => true]);
    $this->postJson("$base/items", $this->payload)->assertOk();
    $this->putJson("$base/coupon", ['code' => 'WRONG'])->assertUnprocessable();
    $this->putJson("$base/coupon", ['code' => ' demo100 '])->assertOk()
        ->assertJsonPath('data.coupon.code', 'DEMO100')
        ->assertJsonPath('data.discount_centavos', 10000)
        ->assertJsonPath('data.total_centavos', 115000);
    $this->deleteJson("$base/coupon")->assertOk()
        ->assertJsonPath('data.coupon', null)
        ->assertJsonPath('data.total_centavos', 125000);
});

it('rejects a stale quote and places a cash on delivery order only once', function (): void {
    $base = '/api/v1/storefront/cart';
    $quote = $this->postJson("$base/items", $this->payload)->assertOk()->json('data.quote');
    $input = [
        'customer_name' => 'Test Shopper',
        'phone' => '09000000000',
        'delivery_address' => 'Test address',
        'quote' => $quote,
    ];

    $this->product->update(['price_centavos' => 130000]);
    $this->postJson("$base/checkout", $input)->assertConflict();
    $this->assertDatabaseCount('orders', 0);

    $input['quote'] = $this->getJson($base)->assertOk()->json('data.quote');
    $reference = $this->postJson("$base/checkout", $input)->assertOk()->json('data.reference');
    expect($reference)->toBeString();
    $this->postJson("$base/checkout", $input)->assertOk()->assertJsonPath('data.reference', $reference);
    $this->getJson($base)->assertOk()->assertJsonPath('data.items', []);
    $this->postJson("$base/items", $this->payload)->assertGone();
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseHas('orders', ['reference' => $reference, 'total_centavos' => 130000, 'payment_method' => 'cash_on_delivery']);
    $this->assertDatabaseHas('branch_inventory', [
        'product_id' => $this->product->id, 'branch_id' => $this->cebu->id, 'quantity' => 2,
    ]);
});

it('keeps the cart and rejects checkout when stock is gone', function (): void {
    $base = '/api/v1/storefront/cart';
    $quote = $this->postJson("$base/items", $this->payload)->assertOk()->json('data.quote');
    DB::table('branch_inventory')->where('branch_id', $this->cebu->id)->update(['quantity' => 0]);
    $this->postJson("$base/checkout", [
        'customer_name' => 'Test Shopper', 'phone' => '09000000000',
        'delivery_address' => 'Test address', 'quote' => $quote,
    ])->assertConflict();
    $this->getJson($base)->assertOk()->assertJsonPath('data.can_checkout', false)
        ->assertJsonPath('data.items.0.available_quantity', 0);
    $this->assertDatabaseCount('orders', 0);
});
