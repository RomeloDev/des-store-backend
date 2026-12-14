<?php

use App\Models\User;
use Database\Factories\BranchFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('requires authentication to list panel inventory', function (): void {
    $this->getJson('/api/v1/panel/inventory')->assertUnauthorized();
});

it('forbids accounts without inventory management permission', function (?string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');

    $this->getJson('/api/v1/panel/inventory')->assertForbidden();
})->with([
    'content creator' => ['content_creator'],
    'no panel role' => [null],
]);

it('allows staff and admins to list inventory and prevents caching', function (string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');

    $response = $this->getJson('/api/v1/panel/inventory')
        ->assertOk()
        ->assertJsonPath('data', []);

    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
})->with(['staff', 'admin']);

it('filters by branch and returns the saved product and branch names', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $cebu = BranchFactory::new()->create(['name' => 'Cebu Branch']);
    $bohol = BranchFactory::new()->create(['name' => 'Bohol Branch']);
    $product = ProductFactory::new()->create(['name' => 'Sharp Window Type AC']);

    $cebuInventoryId = DB::table('branch_inventory')->insertGetId([
        'branch_id' => $cebu->id,
        'product_id' => $product->id,
        'quantity' => 0,
    ]);
    DB::table('branch_inventory')->insert([
        'branch_id' => $bohol->id,
        'product_id' => $product->id,
        'quantity' => 7,
    ]);

    $this->getJson('/api/v1/panel/inventory')
        ->assertOk()
        ->assertJsonPath('total', 2);

    $this->getJson("/api/v1/panel/inventory?branch_id={$cebu->id}")
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data', [[
            'id' => $cebuInventoryId,
            'product_id' => $product->id,
            'product_name' => 'Sharp Window Type AC',
            'branch_id' => $cebu->id,
            'branch_name' => 'Cebu Branch',
            'quantity' => 0,
        ]]);
});

it('rejects an invalid branch filter', function (string $branchId): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->getJson("/api/v1/panel/inventory?branch_id=$branchId")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['branch_id']);
})->with([
    'unknown branch' => ['999999'],
    'non-integer branch' => ['Cebu'],
    'empty branch' => [''],
]);

it('keeps the selected branch when following inventory pagination links', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $branch = BranchFactory::new()->create();
    $otherBranch = BranchFactory::new()->create();
    $products = ProductFactory::new()->count(21)->create();

    $inventoryIds = [];
    foreach ($products as $product) {
        $inventoryIds[] = DB::table('branch_inventory')->insertGetId([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'updated_at' => '2026-01-01 12:00:00',
        ]);
    }

    DB::table('branch_inventory')->insert([
        'branch_id' => $otherBranch->id,
        'product_id' => $products->first()->id,
        'quantity' => 10,
        'updated_at' => '2026-01-02 12:00:00',
    ]);

    $firstPage = $this->getJson("/api/v1/panel/inventory?branch_id={$branch->id}")
        ->assertOk()
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 20)
        ->assertJsonPath('total', 21)
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('data.0.id', $inventoryIds[20])
        ->assertJsonPath('data.19.id', $inventoryIds[1]);

    $nextPage = $firstPage->json('next_page_url');
    expect($nextPage)->toContain("branch_id={$branch->id}");

    $secondPage = $this->getJson($nextPage)
        ->assertOk()
        ->assertJsonPath('current_page', 2)
        ->assertJsonPath('total', 21)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $inventoryIds[0])
        ->assertJsonPath('data.0.branch_id', $branch->id)
        ->assertJsonPath('next_page_url', null);

    expect($secondPage->json('prev_page_url'))->toContain("branch_id={$branch->id}");
});
