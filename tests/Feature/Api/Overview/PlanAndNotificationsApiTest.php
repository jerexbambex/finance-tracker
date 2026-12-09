<?php

use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    Sanctum::actingAs($this->user);
});

test('shows the plan, this month\'s usage and the plans on offer, in major units', function () {
    Plan::query()->update(['is_active' => false]);
    Plan::where('slug', 'free')->update(['is_active' => true, 'pdf_reads_per_month' => 2, 'sort_order' => 1]);
    Plan::create(['name' => 'Test Plus', 'slug' => 'test-plus', 'is_active' => true, 'price_ngn_monthly' => 250000, 'sort_order' => 2]);

    $this->getJson('/api/v1/plan')
        ->assertOk()
        ->assertJsonPath('data.plan.slug', 'free')
        ->assertJsonPath('data.plan.isFree', true)
        ->assertJsonPath('data.usage.statementReads', ['used' => 0, 'limit' => 2])
        ->assertJsonPath('data.currency', 'NGN')
        ->assertJsonPath('data.plans.1.priceMonth', 2500)
        ->assertJsonPath('data.plans.0.isCurrent', true)
        ->assertJsonPath('data.plans.0.features', fn (array $features) => in_array('2 PDF statements a month', $features, true))
        ->assertJsonMissingPath('data.usage.tokens');
});

test('lists notifications and marks them read', function () {
    $notify = fn (User $user) => $user->notifications()->create([
        'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\BudgetExceededNotification', 'data' => ['message' => 'Over budget'],
    ]);
    $notify($this->user);
    $notify($this->user);
    $other = User::factory()->create();
    $notify($other);

    $response = $this->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('pagination.unreadCount', 2)
        ->assertJsonPath('data.0.type', 'BudgetExceededNotification');

    $this->postJson('/api/v1/notifications/'.$response->json('data.0.id').'/read')->assertOk();
    $this->getJson('/api/v1/notifications?unreadOnly=1')->assertJsonCount(1, 'data');

    $this->postJson('/api/v1/notifications/'.$other->notifications()->first()->id.'/read')->assertNotFound();

    $this->postJson('/api/v1/notifications/read-all')->assertOk();
    expect($this->user->unreadNotifications()->count())->toBe(0)
        ->and($other->unreadNotifications()->count())->toBe(1);
});
