<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('requires authentication to list panel users', function (): void {
    $this->getJson('/api/v1/panel/users')->assertUnauthorized();
});

it('forbids users without permission to manage users', function (?string $role): void {
    $this->actingAs(User::factory()->create(['role' => $role]), 'web');

    $this->getJson('/api/v1/panel/users')->assertForbidden();
})->with([
    'staff' => ['staff'],
    'content creator' => ['content_creator'],
    'no panel role' => [null],
]);

it('allows admins to list users, exposes only safe fields, and prevents caching', function (): void {
    $admin = User::factory()->create([
        'name' => 'Admin User',
        'email' => 'admin@example.com',
        'role' => 'admin',
    ]);
    $this->actingAs($admin, 'web');

    $response = $this->getJson('/api/v1/panel/users')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonCount(1, 'data');

    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect($response->json('data.0'))
        ->toHaveCount(5)
        ->toMatchArray([
            'id' => $admin->id,
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'role' => 'admin',
        ])
        ->not->toHaveKeys(['password', 'remember_token']);
});

it('paginates users newest first with a stable order for matching dates', function (): void {
    $admin = User::factory()->create([
        'role' => 'admin',
        'created_at' => '2026-01-01 12:00:00',
    ]);
    $this->actingAs($admin, 'web');

    $newest = User::factory()->create(['created_at' => '2026-01-02 12:00:00']);
    $sameDay = User::factory()->count(19)->create(['created_at' => '2026-01-01 12:00:00']);

    $firstPage = $this->getJson('/api/v1/panel/users')
        ->assertOk()
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 20)
        ->assertJsonPath('total', 21)
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('data.0.id', $newest->id)
        ->assertJsonPath('data.1.id', $sameDay->last()->id);

    expect($firstPage->json('data.19.id'))->toBe($sameDay->first()->id);

    $this->getJson('/api/v1/panel/users?page=2')
        ->assertOk()
        ->assertJsonPath('current_page', 2)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $admin->id);
});

it('filters panel users by role and preserves the filter across pagination', function (string $role): void {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin, 'web');

    $target = User::factory()->create(['role' => $role]);
    User::factory()->create(['role' => $role === 'staff' ? 'content_creator' : 'staff']);

    $expectedTotal = $role === 'admin' ? 2 : 1;

    $response = $this->getJson("/api/v1/panel/users?role=$role")
        ->assertOk()
        ->assertJsonPath('total', $expectedTotal)
        ->assertJsonCount($expectedTotal, 'data');

    expect(array_column($response->json('data'), 'id'))->toContain($target->id);
})->with(['admin', 'staff', 'content_creator']);

it('preserves the role filter in both pagination directions', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'admin']), 'web');
    User::factory()->count(21)->create(['role' => 'staff']);

    $firstPage = $this->getJson('/api/v1/panel/users?role=staff')
        ->assertOk()
        ->assertJsonPath('total', 21)
        ->assertJsonCount(20, 'data');

    $secondPage = $this->getJson('/api/v1/panel/users?role=staff&page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.role', 'staff');

    expect($firstPage->json('next_page_url'))->toContain('role=staff');
    expect($secondPage->json('prev_page_url'))->toContain('role=staff');
});

it('rejects an invalid role filter', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'admin']), 'web');

    $this->getJson('/api/v1/panel/users?role=invalid')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);
});

it('checks user permission before validating the role filter', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->getJson('/api/v1/panel/users?role=invalid')->assertForbidden();
});
