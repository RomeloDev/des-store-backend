<?php

use App\Models\User;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('requires authentication to list panel inquiries', function (): void {
    $this->getJson('/api/v1/panel/inquiries')->assertUnauthorized();
});

it('forbids accounts without permission to view inquiries', function (?string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');

    $this->getJson('/api/v1/panel/inquiries')->assertForbidden();
})->with([
    'content creator' => ['content_creator'],
    'no panel role' => [null],
]);

it('allows staff and admins to list inquiries without caching', function (string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');

    $response = $this->getJson('/api/v1/panel/inquiries')
        ->assertOk()
        ->assertJsonPath('data', []);

    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
})->with(['staff', 'admin']);

it('returns the saved inquiry status, contact details, and product fields', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $product = ProductFactory::new()->published()->create([
        'kind' => 'motorcycle',
        'name' => 'Test Motorcycle',
        'slug' => 'test-motorcycle',
    ]);
    $id = DB::table('inquiries')->insertGetId([
        'product_id' => $product->id,
        'customer_name' => 'Test Shopper',
        'customer_email' => 'shopper@example.test',
        'customer_phone' => null,
        'message' => 'Can I see this model at the showroom?',
        'status' => 'contacted',
        'created_at' => '2026-01-01 12:00:00',
    ]);

    $response = $this->getJson('/api/v1/panel/inquiries')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $row = $response->json('data.0');
    ksort($row);
    expect($row)->toBe([
        'created_at' => '2026-01-01 12:00:00',
        'customer_email' => 'shopper@example.test',
        'customer_name' => 'Test Shopper',
        'customer_phone' => null,
        'id' => $id,
        'message' => 'Can I see this model at the showroom?',
        'product_name' => 'Test Motorcycle',
        'product_slug' => 'test-motorcycle',
        'status' => 'contacted',
    ]);
});

it('paginates inquiries newest first with a stable order for matching dates', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $product = ProductFactory::new()->published()->create(['kind' => 'bajaj']);
    $ids = [];
    for ($number = 1; $number <= 21; $number++) {
        $ids[$number] = DB::table('inquiries')->insertGetId([
            'product_id' => $product->id,
            'customer_name' => "Fixture Shopper $number",
            'customer_phone' => '09000000000',
            'created_at' => $number === 1 ? '2026-01-02 12:00:00' : '2026-01-01 12:00:00',
        ]);
    }

    $firstPage = $this->getJson('/api/v1/panel/inquiries')
        ->assertOk()
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 20)
        ->assertJsonPath('total', 21)
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('data.0.id', $ids[1])
        ->assertJsonPath('data.1.id', $ids[21])
        ->assertJsonPath('data.19.id', $ids[3]);

    $nextPage = $firstPage->json('next_page_url');
    expect($nextPage)->toContain('page=2');
    $this->getJson($nextPage)
        ->assertOk()
        ->assertJsonPath('current_page', 2)
        ->assertJsonPath('last_page', 2)
        ->assertJsonPath('next_page_url', null)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ids[2]);
});
