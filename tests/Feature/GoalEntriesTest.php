<?php

use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->user = User::factory()->create();
    $this->goal = Goal::create(['user_id' => $this->user->id, 'name' => 'Trip', 'target_amount' => 1000, 'currency' => 'USD']);
    $this->deposit = GoalContribution::create(['goal_id' => $this->goal->id, 'user_id' => $this->user->id, 'amount' => 400, 'contribution_date' => '2026-11-01']);
});

it('withdraws from a goal', function () {
    $this->actingAs($this->user)
        ->post("/goals/{$this->goal->id}/withdraw", ['amount' => '150', 'contribution_date' => '2026-12-01'])
        ->assertRedirect('/goals');

    expect($this->goal->fresh()->current_amount)->toEqual(250);
});

it('refuses to withdraw more than the goal holds', function () {
    $this->actingAs($this->user)
        ->post("/goals/{$this->goal->id}/withdraw", ['amount' => '500', 'contribution_date' => '2026-12-01'])
        ->assertSessionHasErrors('amount');

    expect($this->goal->fresh()->current_amount)->toEqual(400);
});

it('corrects an entry', function () {
    $this->actingAs($this->user)
        ->put("/goals/{$this->goal->id}/contributions/{$this->deposit->id}", ['amount' => '450', 'contribution_date' => '2026-11-02', 'note' => 'Fixed'])
        ->assertRedirect('/goals');

    expect($this->goal->fresh()->current_amount)->toEqual(450)
        ->and($this->deposit->fresh()->note)->toBe('Fixed');
});

it('deletes an entry', function () {
    $this->actingAs($this->user)
        ->delete("/goals/{$this->goal->id}/contributions/{$this->deposit->id}")
        ->assertRedirect('/goals');

    expect($this->goal->fresh()->current_amount)->toEqual(0);
});

it('refuses to delete a deposit that withdrawals depend on', function () {
    $this->actingAs($this->user)->post("/goals/{$this->goal->id}/withdraw", ['amount' => '100', 'contribution_date' => '2026-12-01']);

    $this->actingAs($this->user)
        ->delete("/goals/{$this->goal->id}/contributions/{$this->deposit->id}")
        ->assertSessionHasErrors('contribution');

    expect($this->deposit->fresh())->not->toBeNull();
});

it('deletes a goal with its entries', function () {
    $this->actingAs($this->user)->delete("/goals/{$this->goal->id}")->assertRedirect('/goals');

    expect(Goal::find($this->goal->id))->toBeNull()
        ->and(GoalContribution::find($this->deposit->id))->toBeNull();
});

it('lists each goal\'s entries on the goals page', function () {
    $this->actingAs($this->user)->get('/goals')
        ->assertInertia(fn ($page) => $page
            ->where('goals.0.contributions.0.id', $this->deposit->id)
            ->where('goals.0.contributions.0.amount', 400));
});

it('won\'t touch another user\'s goal entries', function () {
    $intruder = User::factory()->create();

    $this->actingAs($intruder)->post("/goals/{$this->goal->id}/withdraw", ['amount' => '1', 'contribution_date' => '2026-12-01'])->assertForbidden();
    $this->actingAs($intruder)->delete("/goals/{$this->goal->id}/contributions/{$this->deposit->id}")->assertForbidden();
});
