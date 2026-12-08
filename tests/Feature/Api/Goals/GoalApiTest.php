<?php

use App\Models\Goal;
use App\Models\User;
use App\Notifications\GoalAchievedNotification;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

function apiGoal(array $overrides = []): array
{
    return test()->postJson('/api/v1/goals', [
        'name' => 'Emergency fund',
        'targetAmount' => 1000,
        'currency' => 'NGN',
        ...$overrides,
    ])->assertCreated()->json('data');
}

test('a starting amount becomes the first contribution', function () {
    $goal = apiGoal(['startingAmount' => 250]);

    expect($goal)->currentAmount->toEqual(250)->percentage->toEqual(25);

    $this->getJson("/api/v1/goals/{$goal['id']}")
        ->assertOk()
        ->assertJsonPath('data.contributions.0.note', 'Starting amount');
});

test('contributing raises progress and completes the goal', function () {
    $goal = apiGoal();

    $this->postJson("/api/v1/goals/{$goal['id']}/contributions", ['amount' => 1000, 'date' => now()->toDateString(), 'note' => 'Bonus'])
        ->assertCreated()
        ->assertJsonPath('data.currentAmount', 1000)
        ->assertJsonPath('data.isCompleted', true)
        ->assertJsonPath('data.contributions.0.note', 'Bonus');

    Notification::assertSentTo($this->user, GoalAchievedNotification::class);
});

test('lowering the target can complete the goal; progress itself can\'t be edited', function () {
    $goal = apiGoal(['startingAmount' => 500]);

    $this->putJson("/api/v1/goals/{$goal['id']}", ['name' => 'Smaller', 'targetAmount' => 400, 'currency' => 'NGN', 'startingAmount' => 9999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('startingAmount');

    $this->putJson("/api/v1/goals/{$goal['id']}", ['name' => 'Smaller', 'targetAmount' => 400, 'currency' => 'NGN'])
        ->assertOk()
        ->assertJsonPath('data.isCompleted', true)
        ->assertJsonPath('data.currentAmount', 500);
});

test('another user\'s goal is not found', function () {
    $theirs = Goal::create(['user_id' => User::factory()->create()->id, 'name' => 'X', 'target_amount' => 10, 'currency' => 'USD']);

    $this->getJson("/api/v1/goals/{$theirs->id}")->assertNotFound();
    $this->postJson("/api/v1/goals/{$theirs->id}/contributions", ['amount' => 5, 'date' => '2026-11-01'])->assertNotFound();
    $this->deleteJson("/api/v1/goals/{$theirs->id}")->assertNotFound();
});

test('lists active goals', function () {
    apiGoal(['name' => 'One']);
    apiGoal(['name' => 'Two']);

    $this->getJson('/api/v1/goals')->assertOk()->assertJsonPath('data.*.name', ['One', 'Two']);
});
