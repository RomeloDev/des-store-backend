<?php

use App\Models\User;
use Database\Factories\BranchFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->webhookUrl = 'http://localhost:5678/webhook/vehicle-inquiry-draft';
    config([
        'services.n8n.webhook_url' => $this->webhookUrl,
        'services.n8n.webhook_secret' => 'test-webhook-secret',
    ]);
    Http::preventStrayRequests();

    $this->product = ProductFactory::new()->published()->create([
        'kind' => 'motorcycle',
        'name' => 'Demo Motorcycle',
        'slug' => 'demo-motorcycle',
    ]);
    $this->message = 'Is this motorcycle available?';
    $this->id = DB::table('inquiries')->insertGetId([
        'product_id' => $this->product->id,
        'customer_name' => 'Demo Shopper',
        'customer_email' => 'shopper@example.test',
        'customer_phone' => '+639123456789',
        'message' => $this->message,
        'status' => 'new',
    ]);
    $this->endpoint = "/api/v1/panel/inquiries/{$this->id}/draft";
    $this->draft = [
        'inquiry_id' => $this->id,
        'summary' => 'The shopper asks about motorcycle availability.',
        'draft_reply' => 'Our staff can help verify availability.',
        'staff_notes' => ['Verify current vehicle availability.'],
    ];
});

it('generates a draft from the stored inquiry even when vehicle stock is zero', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $branch = BranchFactory::new()->create();
    DB::table('branch_inventory')->insert([
        'branch_id' => $branch->id, 'product_id' => $this->product->id, 'quantity' => 0,
    ]);
    $before = DB::table('inquiries')->where('id', $this->id)->first();
    Http::fake([$this->webhookUrl => Http::response([...$this->draft, 'extra' => 'ignored'])]);

    $response = $this->postJson($this->endpoint, ['message' => 'Ignored input'])
        ->assertOk()
        ->assertExactJson(['data' => $this->draft]);

    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === $this->webhookUrl
        && $request->hasHeader('Content-Type', 'application/json')
        && $request->hasHeader('Accept', 'application/json')
        && $request->hasHeader('X-Webhook-Secret', 'test-webhook-secret')
        && $request->data() === [
            'id' => $this->id,
            'product_name' => 'Demo Motorcycle',
            'product_slug' => 'demo-motorcycle',
            'status' => 'new',
            'message' => $this->message,
        ]);
    $this->assertDatabaseCount('inquiries', 1);
    $this->assertEquals($before, DB::table('inquiries')->where('id', $this->id)->first());
    $this->assertDatabaseHas('branch_inventory', ['branch_id' => $branch->id, 'product_id' => $this->product->id, 'quantity' => 0]);
});

it('redacts contact details in the message and accepts an empty notes array', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'admin']), 'web');
    DB::table('inquiries')->where('id', $this->id)->update([
        'message' => 'Demo shopper: email alternate@example.test or call +63 912-345-6789.',
    ]);
    $draft = [...$this->draft, 'staff_notes' => []];
    Http::fake([$this->webhookUrl => Http::response($draft)]);

    $this->postJson($this->endpoint)->assertOk()->assertExactJson(['data' => $draft]);
    Http::assertSent(fn (Request $request): bool => $request['message'] === '[redacted]: email [redacted] or call [redacted].');
});

it('requires authentication before generating a draft', function (): void {
    $this->postJson($this->endpoint)->assertUnauthorized();
    Http::assertNothingSent();
});

it('requires permission to view inquiries', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'content_creator']), 'web');

    $this->postJson($this->endpoint)->assertForbidden();
    Http::assertNothingSent();
});

it('returns not found for a missing inquiry', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');

    $this->postJson('/api/v1/panel/inquiries/999999/draft')->assertNotFound();
    Http::assertNothingSent();
});

it('rejects ineligible inquiries without calling the webhook', function (array $changes): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    DB::table('inquiries')->where('id', $this->id)->update($changes);

    $this->postJson($this->endpoint)->assertUnprocessable();
    Http::assertNothingSent();
})->with([
    'contacted' => [['status' => 'contacted']],
    'closed' => [['status' => 'closed']],
    'null message' => [['message' => null]],
    'empty message' => [['message' => '']],
    'whitespace message' => [['message' => " \n\t "]],
]);

it('returns a generic error without calling n8n when configuration is missing', function (string $setting): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    config([$setting => null]);

    $this->postJson($this->endpoint)->assertStatus(502)
        ->assertExactJson(['message' => 'Could not generate an inquiry draft. Try again later.']);
    Http::assertNothingSent();
})->with(['services.n8n.webhook_url', 'services.n8n.webhook_secret']);

it('handles connection failure without retrying', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $attempts = 0;
    Http::fake([$this->webhookUrl => function () use (&$attempts) {
        $attempts++;

        return Http::failedConnection();
    }]);

    $this->postJson($this->endpoint)->assertStatus(502)
        ->assertExactJson(['message' => 'Could not generate an inquiry draft. Try again later.']);
    expect($attempts)->toBe(1);
});

it('hides unsuccessful webhook responses', function (int $status): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    Http::fake([$this->webhookUrl => Http::response(['message' => 'Private upstream details'], $status)]);

    $this->postJson($this->endpoint)->assertStatus(502)
        ->assertExactJson(['message' => 'Could not generate an inquiry draft. Try again later.']);
    Http::assertSentCount(1);
})->with([302, 500]);

it('rejects malformed and mismatched webhook responses', function (callable $responseBody): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    Http::fake([$this->webhookUrl => Http::response($responseBody($this->draft))]);

    $this->postJson($this->endpoint)->assertStatus(502)
        ->assertExactJson(['message' => 'Could not generate an inquiry draft. Try again later.']);
    $this->assertDatabaseHas('inquiries', ['id' => $this->id, 'status' => 'new']);
})->with([
    'invalid JSON' => [fn (array $draft) => '<html>Invalid response</html>'],
    'wrapped array' => [fn (array $draft) => [$draft]],
    'missing ID' => [fn (array $draft) => array_diff_key($draft, ['inquiry_id' => true])],
    'mismatched ID' => [fn (array $draft) => [...$draft, 'inquiry_id' => $draft['inquiry_id'] + 1]],
    'string ID' => [fn (array $draft) => [...$draft, 'inquiry_id' => (string) $draft['inquiry_id']]],
    'missing summary' => [fn (array $draft) => array_diff_key($draft, ['summary' => true])],
    'non-string summary' => [fn (array $draft) => [...$draft, 'summary' => 10]],
    'blank summary' => [fn (array $draft) => [...$draft, 'summary' => " \t"]],
    'missing draft reply' => [fn (array $draft) => array_diff_key($draft, ['draft_reply' => true])],
    'non-string draft reply' => [fn (array $draft) => [...$draft, 'draft_reply' => ['not text']]],
    'blank draft reply' => [fn (array $draft) => [...$draft, 'draft_reply' => '']],
    'missing notes' => [fn (array $draft) => array_diff_key($draft, ['staff_notes' => true])],
    'notes object' => [fn (array $draft) => [...$draft, 'staff_notes' => new stdClass]],
    'non-string note' => [fn (array $draft) => [...$draft, 'staff_notes' => [10]]],
]);

it('limits draft requests per user', function (): void {
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    Http::fake([$this->webhookUrl => Http::response($this->draft)]);

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->postJson($this->endpoint)->assertOk();
    }

    $this->postJson($this->endpoint)->assertTooManyRequests()->assertHeader('Retry-After');
    Http::assertSentCount(6);

    $this->app['auth']->forgetGuards();
    $this->actingAs(User::factory()->create(['role' => 'staff']), 'web');
    $this->postJson($this->endpoint)->assertOk();
});
