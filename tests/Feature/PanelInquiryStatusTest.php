<?php

use App\Models\User;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $product = ProductFactory::new()->published()->create(['kind' => 'motorcycle']);
    $this->inquiryId = DB::table('inquiries')->insertGetId([
        'product_id' => $product->id,
        'customer_name' => 'Test Shopper',
        'customer_phone' => '09000000000',
        'status' => 'new',
    ]);
    $this->endpoint = "/api/v1/panel/inquiries/{$this->inquiryId}/status";
});

it('updates an inquiry to an allowed status', function (string $from, string $to, string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');
    DB::table('inquiries')->where('id', $this->inquiryId)->update(['status' => $from]);

    $this->patchJson($this->endpoint, ['status' => $to])
        ->assertOk()
        ->assertExactJson(['data' => ['id' => $this->inquiryId, 'status' => $to]]);

    $this->assertDatabaseHas('inquiries', ['id' => $this->inquiryId, 'status' => $to]);
})->with([
    'new to contacted' => ['new', 'contacted', 'staff'],
    'new to closed' => ['new', 'closed', 'admin'],
    'contacted to closed' => ['contacted', 'closed', 'staff'],
]);

it('succeeds when retrying the saved status and preserves the update timestamp', function (string $target): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $expected = ['data' => ['id' => $this->inquiryId, 'status' => $target]];

    $this->patchJson($this->endpoint, ['status' => $target])->assertOk()->assertExactJson($expected);
    $updatedAt = DB::table('inquiries')->where('id', $this->inquiryId)->value('updated_at');

    $this->travel(1)->minutes();
    $this->patchJson($this->endpoint, ['status' => $target])->assertOk()->assertExactJson($expected);
    $this->assertDatabaseHas('inquiries', [
        'id' => $this->inquiryId,
        'status' => $target,
        'updated_at' => $updatedAt,
    ]);
})->with(['contacted', 'closed']);

it('rejects moving a closed inquiry back to contacted', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    DB::table('inquiries')->where('id', $this->inquiryId)->update(['status' => 'closed']);

    $this->patchJson($this->endpoint, ['status' => 'contacted'])->assertConflict();

    $this->assertDatabaseHas('inquiries', ['id' => $this->inquiryId, 'status' => 'closed']);
});

it('returns not found when updating a missing inquiry', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->patchJson('/api/v1/panel/inquiries/999999/status', ['status' => 'contacted'])->assertNotFound();
});

it('rejects a status that cannot be set through the endpoint', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->patchJson($this->endpoint, ['status' => 'new'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
});

it('requires authentication to update inquiries', function (): void {
    $this->patchJson($this->endpoint, ['status' => 'contacted'])->assertUnauthorized();
});

it('requires inquiry update permission', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'content_creator']), 'web');

    $this->patchJson($this->endpoint, ['status' => 'contacted'])->assertForbidden();
    $this->assertDatabaseHas('inquiries', ['id' => $this->inquiryId, 'status' => 'new']);
});
