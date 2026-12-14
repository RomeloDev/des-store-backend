<?php

use App\Models\User;
use Database\Factories\BranchFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $product = ProductFactory::new()->create();
    $branch = BranchFactory::new()->create();
    $this->inventoryId = DB::table('branch_inventory')->insertGetId([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'quantity' => 5,
    ]);
    $this->otherInventoryId = DB::table('branch_inventory')->insertGetId([
        'product_id' => $product->id,
        'branch_id' => BranchFactory::new()->create()->id,
        'quantity' => 5,
    ]);
    $this->endpoint = "/api/v1/panel/inventory/{$this->inventoryId}";
});

it('lets staff and admins adjust the selected branch row to zero', function (string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');

    $response = $this->patchJson($this->endpoint, ['expected_quantity' => 5, 'quantity' => 0])
        ->assertNoContent();

    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->assertDatabaseHas('branch_inventory', ['id' => $this->inventoryId, 'quantity' => 0]);
    $this->assertDatabaseHas('branch_inventory', ['id' => $this->otherInventoryId, 'quantity' => 5]);
})->with(['staff', 'admin']);

it('rejects a stale adjustment and preserves the newer quantity', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->patchJson($this->endpoint, ['expected_quantity' => 5, 'quantity' => 8])->assertNoContent();
    $this->patchJson($this->endpoint, ['expected_quantity' => 5, 'quantity' => 6])->assertConflict();
    $this->assertDatabaseHas('branch_inventory', ['id' => $this->inventoryId, 'quantity' => 8]);
});

it('returns not found for an invalid or missing inventory row', function (string $id): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->patchJson("/api/v1/panel/inventory/$id", ['expected_quantity' => 5, 'quantity' => 8])
        ->assertNotFound();
})->with(['999999', '999999999999999999999']);

it('requires authentication to adjust stock', function (): void {
    $this->patchJson($this->endpoint, ['expected_quantity' => 5, 'quantity' => 8])->assertUnauthorized();
    $this->assertDatabaseHas('branch_inventory', ['id' => $this->inventoryId, 'quantity' => 5]);
});

it('requires inventory management permission to adjust stock', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'content_creator']), 'web');

    $this->patchJson($this->endpoint, ['expected_quantity' => 5, 'quantity' => 8])->assertForbidden();
    $this->assertDatabaseHas('branch_inventory', ['id' => $this->inventoryId, 'quantity' => 5]);
});

it('rejects invalid stock adjustments', function (array $payload, string $field): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->patchJson($this->endpoint, $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
    $this->assertDatabaseHas('branch_inventory', ['id' => $this->inventoryId, 'quantity' => 5]);
})->with([
    'missing expected quantity' => [['quantity' => 8], 'expected_quantity'],
    'negative expected quantity' => [['expected_quantity' => -1, 'quantity' => 8], 'expected_quantity'],
    'missing new quantity' => [['expected_quantity' => 5], 'quantity'],
    'negative new quantity' => [['expected_quantity' => 5, 'quantity' => -1], 'quantity'],
    'fractional quantity' => [['expected_quantity' => 5, 'quantity' => 1.5], 'quantity'],
    'unchanged quantity' => [['expected_quantity' => 5, 'quantity' => 5], 'quantity'],
    'quantity above the supported maximum' => [['expected_quantity' => 5, 'quantity' => 2147483648], 'quantity'],
]);
