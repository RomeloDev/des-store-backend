<?php

use App\Models\User;
use Database\Factories\BranchFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('requires authentication to list panel orders', function (): void {
    $this->getJson('/api/v1/panel/orders')->assertUnauthorized();
});

it('forbids users without permission to view orders', function (?string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');

    $this->getJson('/api/v1/panel/orders')->assertForbidden();
})->with([
    'content creator' => ['content_creator'],
    'no panel role' => [null],
]);

it('allows users with permission to view orders and prevents caching', function (string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');

    $response = $this->getJson('/api/v1/panel/orders')
        ->assertOk()
        ->assertJsonPath('data', []);

    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
})->with([
    'staff' => ['staff'],
    'admin' => ['admin'],
]);

it('paginates order summaries newest first with a stable order for matching dates', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $branch = BranchFactory::new()->create(['name' => 'Cebu Branch']);

    $references = [];
    for ($number = 1; $number <= 21; $number++) {
        $cartId = DB::table('carts')->insertGetId([
            'branch_id' => $branch->id,
            'guest_token_hash' => hash('sha256', "panel-order-cart-$number"),
            'expires_at' => now()->addDay(),
        ]);
        $references[$number] = (string) Str::ulid();

        DB::table('orders')->insert([
            'cart_id' => $cartId,
            'branch_id' => $branch->id,
            'reference' => $references[$number],
            'status' => 'pending',
            'customer_name' => 'Fixture Customer',
            'phone' => '09000000000',
            'delivery_address' => 'Fixture address',
            'items' => '[]',
            'subtotal_centavos' => 125000,
            'discount_centavos' => 0,
            'total_centavos' => 125000,
            'created_at' => $number === 1 ? '2026-01-02 12:00:00' : '2026-01-01 12:00:00',
        ]);
    }

    $firstPage = $this->getJson('/api/v1/panel/orders')
        ->assertOk()
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 20)
        ->assertJsonPath('total', 21)
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('data.0.reference', $references[1])
        ->assertJsonPath('data.1.reference', $references[21])
        ->assertJsonPath('data.19.reference', $references[3]);

    expect($firstPage->json('data.0'))->toHaveCount(5)->toMatchArray([
        'reference' => $references[1],
        'branch_name' => 'Cebu Branch',
        'status' => 'pending',
        'total_centavos' => 125000,
        'created_at' => '2026-01-02 12:00:00',
    ]);

    $this->getJson('/api/v1/panel/orders?page=2')
        ->assertOk()
        ->assertJsonPath('current_page', 2)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.reference', $references[2]);
});
