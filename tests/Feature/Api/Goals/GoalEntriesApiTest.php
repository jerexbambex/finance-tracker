<?php

use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\User;
use App\Notifications\GoalAchievedNotification;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
    // The starting amount is dated today; entries below are dated after it so they list first.
    $this->travelTo('2026-12-10');
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);

    $this->goal = $this->postJson('/api/v1/goals', [
        'name' => 'Emergency fund',
        'targetAmount' => 1000,
        'currency' => 'NGN',
        'startingAmount' => 400,
    ])->assertCreated()->json('data');
});

function firstEntryId(array $goal): string
{
    return Goal::find($goal['id'])->contributions()->first()->id;
}

test('a withdrawal lowers progress and is listed as a withdrawal', function () {
    $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 150, 'date' => '2026-12-31', 'note' => 'Car repair'])
        ->assertCreated()
        ->assertJsonPath('data.currentAmount', 250)
        ->assertJsonPath('data.contributions.0.type', 'withdrawal')
        ->assertJsonPath('data.contributions.0.amount', -150)
        ->assertJsonPath('data.contributions.0.note', 'Car repair')
        ->assertJsonPath('data.contributions.1.type', 'deposit');
});

test('a withdrawal can\'t take out more than the goal holds', function () {
    $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 400.01, 'date' => '2026-12-31'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    expect(Goal::find($this->goal['id'])->current_amount)->toEqual(400);
});

test('withdrawing from a completed goal un-completes it', function () {
    $this->postJson("/api/v1/goals/{$this->goal['id']}/contributions", ['amount' => 600, 'date' => '2026-12-30'])
        ->assertJsonPath('data.isCompleted', true);

    $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 100, 'date' => '2026-12-31'])
        ->assertJsonPath('data.isCompleted', false)
        ->assertJsonPath('data.currentAmount', 900);
});

test('an entry can be corrected, keeping its direction', function () {
    $entry = firstEntryId($this->goal);

    $this->putJson("/api/v1/goals/{$this->goal['id']}/contributions/{$entry}", ['amount' => 1000, 'date' => '2026-10-02', 'note' => 'Fixed'])
        ->assertOk()
        ->assertJsonPath('data.currentAmount', 1000)
        ->assertJsonPath('data.isCompleted', true)
        ->assertJsonPath('data.contributions.0.date', '2026-10-02')
        ->assertJsonPath('data.contributions.0.note', 'Fixed');

    Notification::assertSentTo($this->user, GoalAchievedNotification::class);

    $withdrawal = $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 100, 'date' => '2026-12-31'])
        ->json('data.contributions.0.id');

    $this->putJson("/api/v1/goals/{$this->goal['id']}/contributions/{$withdrawal}", ['amount' => 300, 'date' => '2026-12-31'])
        ->assertOk()
        ->assertJsonPath('data.currentAmount', 700)
        ->assertJsonPath('data.contributions.0.amount', -300);
});

test('a correction can\'t take the goal below zero', function () {
    $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 300, 'date' => '2026-12-31']);
    $deposit = GoalContribution::where('goal_id', $this->goal['id'])->where('amount', '>', 0)->first();

    $this->putJson("/api/v1/goals/{$this->goal['id']}/contributions/{$deposit->id}", ['amount' => 200, 'date' => '2026-10-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

test('an entry can be deleted', function () {
    $withdrawal = $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 100, 'date' => '2026-12-31'])
        ->json('data.contributions.0.id');

    $this->deleteJson("/api/v1/goals/{$this->goal['id']}/contributions/{$withdrawal}")
        ->assertOk()
        ->assertJsonPath('data.currentAmount', 400)
        ->assertJsonCount(1, 'data.contributions');
});

test('a deposit that withdrawals depend on can\'t be deleted', function () {
    $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 100, 'date' => '2026-12-31']);
    $deposit = GoalContribution::where('goal_id', $this->goal['id'])->where('amount', '>', 0)->first();

    $this->deleteJson("/api/v1/goals/{$this->goal['id']}/contributions/{$deposit->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('contribution');

    expect(Goal::find($this->goal['id'])->current_amount)->toEqual(300);
});

test('another user\'s goal or entry is not found', function () {
    $other = User::factory()->create();
    $theirs = Goal::create(['user_id' => $other->id, 'name' => 'X', 'target_amount' => 10, 'currency' => 'USD']);
    $theirEntry = GoalContribution::create(['goal_id' => $theirs->id, 'user_id' => $other->id, 'amount' => 5, 'contribution_date' => '2026-11-01']);

    $this->postJson("/api/v1/goals/{$theirs->id}/withdrawals", ['amount' => 1, 'date' => '2026-11-02'])->assertNotFound();
    $this->putJson("/api/v1/goals/{$theirs->id}/contributions/{$theirEntry->id}", ['amount' => 1, 'date' => '2026-11-02'])->assertNotFound();
    $this->deleteJson("/api/v1/goals/{$theirs->id}/contributions/{$theirEntry->id}")->assertNotFound();

    // Their entry through my goal is not found either.
    $this->putJson("/api/v1/goals/{$this->goal['id']}/contributions/{$theirEntry->id}", ['amount' => 1, 'date' => '2026-11-02'])->assertNotFound();
    $this->deleteJson("/api/v1/goals/{$this->goal['id']}/contributions/{$theirEntry->id}")->assertNotFound();

    expect($theirEntry->fresh())->not->toBeNull();
});

test('a withdrawal can\'t come before the money it takes out', function () {
    // The starting amount of 400 is dated 2026-12-10.
    $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 100, 'date' => '2026-12-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 100, 'date' => '2026-12-10'])->assertCreated();
});

test('a deposit can\'t be moved after a withdrawal it paid for', function () {
    $this->postJson("/api/v1/goals/{$this->goal['id']}/withdrawals", ['amount' => 300, 'date' => '2026-12-20']);
    $deposit = GoalContribution::where('goal_id', $this->goal['id'])->where('amount', '>', 0)->first();

    $this->putJson("/api/v1/goals/{$this->goal['id']}/contributions/{$deposit->id}", ['amount' => 400, 'date' => '2026-12-25'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    $this->putJson("/api/v1/goals/{$this->goal['id']}/contributions/{$deposit->id}", ['amount' => 400, 'date' => '2026-12-19'])->assertOk();
});
