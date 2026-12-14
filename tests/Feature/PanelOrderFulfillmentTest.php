<?php

use App\Models\User;
use Database\Factories\BranchFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

describe('updating a placed order status', function (): void {
    beforeEach(function (): void {
        $branch = BranchFactory::new()->create();
        $product = ProductFactory::new()->published()->create(['price_centavos' => 125000]);
        $this->inventory = ['branch_id' => $branch->id, 'product_id' => $product->id];
        DB::table('branch_inventory')->insert([...$this->inventory, 'quantity' => 5]);

        $secondProduct = ProductFactory::new()->published()->create();
        $this->secondInventory = ['branch_id' => $branch->id, 'product_id' => $secondProduct->id];
        DB::table('branch_inventory')->insert([...$this->secondInventory, 'quantity' => 8]);

        $guestHeaders = ['X-Guest-Cart-Token' => str_repeat('a', 64)];
        $this->postJson('/api/v1/storefront/cart/items', [
            'product_slug' => $product->slug,
            'branch_slug' => $branch->slug,
            'quantity' => 2,
        ], $guestHeaders)->assertOk();
        $quote = $this->postJson('/api/v1/storefront/cart/items', [
            'product_slug' => $secondProduct->slug,
            'branch_slug' => $branch->slug,
            'quantity' => 1,
        ], $guestHeaders)->assertOk()->json('data.quote');

        $this->reference = $this->postJson('/api/v1/storefront/cart/checkout', [
            'customer_name' => 'Fulfillment Fixture',
            'phone' => '09000000000',
            'delivery_address' => 'Fixture address',
            'quote' => $quote,
        ], $guestHeaders)->assertOk()->json('data.reference');
        $this->endpoint = "/api/v1/panel/orders/{$this->reference}/status";
        $this->assertDatabaseHas('branch_inventory', [...$this->inventory, 'quantity' => 3]);

        $this->assertDatabaseHas('branch_inventory', [...$this->secondInventory, 'quantity' => 7]);

        $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    });

    it('fulfills a pending order and keeps the retry from changing stock or the fulfillment timestamp', function (): void {
        $expected = ['data' => ['reference' => $this->reference, 'status' => 'fulfilled']];

        $response = $this->patchJson($this->endpoint, ['status' => 'fulfilled'])
            ->assertOk()
            ->assertExactJson($expected);

        expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
        $this->assertDatabaseHas('orders', ['reference' => $this->reference, 'status' => 'fulfilled']);
        $this->assertDatabaseHas('branch_inventory', [...$this->inventory, 'quantity' => 3]);
        $updatedAt = DB::table('orders')->where('reference', $this->reference)->value('updated_at');

        $this->travel(1)->minutes();
        $this->patchJson($this->endpoint, ['status' => 'fulfilled'])
            ->assertOk()
            ->assertExactJson($expected);

        $this->assertDatabaseHas('orders', [
            'reference' => $this->reference,
            'status' => 'fulfilled',
            'updated_at' => $updatedAt,
        ]);
        $this->assertDatabaseHas('branch_inventory', [...$this->inventory, 'quantity' => 3]);
    });

    it('restores stock to the saved branch exactly once when a pending order is canceled', function (): void {
        $otherBranch = BranchFactory::new()->create();
        $otherInventory = [...$this->inventory, 'branch_id' => $otherBranch->id, 'quantity' => 12];
        DB::table('branch_inventory')->insert($otherInventory);

        $expected = ['data' => ['reference' => $this->reference, 'status' => 'canceled']];
        $response = $this->patchJson($this->endpoint, ['status' => 'canceled'])
            ->assertOk()
            ->assertExactJson($expected);
        expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
        $this->assertDatabaseHas('orders', ['reference' => $this->reference, 'status' => 'canceled']);
        $this->assertDatabaseHas('branch_inventory', [...$this->inventory, 'quantity' => 5]);
        $this->assertDatabaseHas('branch_inventory', [...$this->secondInventory, 'quantity' => 8]);
        $this->assertDatabaseHas('branch_inventory', $otherInventory);

        $this->patchJson($this->endpoint, ['status' => 'canceled'])
            ->assertOk()
            ->assertExactJson($expected);
        $this->assertDatabaseHas('branch_inventory', [...$this->inventory, 'quantity' => 5]);
        $this->assertDatabaseHas('branch_inventory', [...$this->secondInventory, 'quantity' => 8]);
        $this->assertDatabaseHas('branch_inventory', $otherInventory);
    });

    it('rejects cancellation of a fulfilled order', function (): void {
        $this->patchJson($this->endpoint, ['status' => 'fulfilled'])->assertOk();
        $this->patchJson($this->endpoint, ['status' => 'canceled'])->assertConflict();

        $this->assertDatabaseHas('orders', ['reference' => $this->reference, 'status' => 'fulfilled']);
        $this->assertDatabaseHas('branch_inventory', [...$this->inventory, 'quantity' => 3]);
        $this->assertDatabaseHas('branch_inventory', [...$this->secondInventory, 'quantity' => 7]);
    });

    it('rolls back cancellation and earlier stock changes when an inventory row is missing', function (): void {
        DB::table('branch_inventory')->where($this->secondInventory)->delete();

        $this->patchJson($this->endpoint, ['status' => 'canceled'])
            ->assertConflict()
            ->assertJsonPath('message', 'Could not restore branch inventory.');

        $this->assertDatabaseHas('orders', ['reference' => $this->reference, 'status' => 'pending']);
        $this->assertDatabaseHas('branch_inventory', [...$this->inventory, 'quantity' => 3]);
    });

    it('rejects fulfillment of a canceled order and leaves its stock unchanged', function (): void {
        DB::table('orders')->where('reference', $this->reference)->update(['status' => 'canceled']);
        DB::table('branch_inventory')->where($this->inventory)->update(['quantity' => 5]);

        $this->patchJson($this->endpoint, ['status' => 'fulfilled'])->assertConflict();

        $this->assertDatabaseHas('orders', ['reference' => $this->reference, 'status' => 'canceled']);
        $this->assertDatabaseHas('branch_inventory', [...$this->inventory, 'quantity' => 5]);
    });
});

it('requires authentication for fulfillment', function (): void {
    $reference = (string) Str::ulid();

    $this->patchJson("/api/v1/panel/orders/$reference/status", ['status' => 'fulfilled'])
        ->assertUnauthorized();
});

it('requires order update permission for fulfillment', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'content_creator']), 'web');
    $reference = (string) Str::ulid();

    $this->patchJson("/api/v1/panel/orders/$reference/status", ['status' => 'fulfilled'])
        ->assertForbidden();
});

it('rejects unsupported or missing status changes', function (array $payload): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $reference = (string) Str::ulid();

    $this->patchJson("/api/v1/panel/orders/$reference/status", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
})->with([
    'pending is not a supported transition' => [['status' => 'pending']],
    'status is required' => [[]],
]);

it('returns not found for a missing order', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $reference = (string) Str::ulid();

    $this->patchJson("/api/v1/panel/orders/$reference/status", ['status' => 'fulfilled'])
        ->assertNotFound();
});
