<?php

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\User;

function makeRecurringAccount(User $user): Account
{
    return Account::create(['user_id' => $user->id, 'name' => 'Checking', 'type' => 'checking', 'balance' => 0, 'currency' => 'USD', 'is_active' => true]);
}

it('renders the edit page for a recurring transaction the user owns', function () {
    $user = User::factory()->create();
    $account = makeRecurringAccount($user);
    $recurring = $user->recurringTransactions()->create([
        'account_id' => $account->id,
        'type' => 'expense',
        'amount' => 9.99,
        'description' => 'Netflix',
        'frequency' => 'monthly',
        'next_due_date' => now()->addDay(),
        'is_active' => true,
    ]);

    $this->actingAs($user)->get("/recurring-transactions/{$recurring->id}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('recurring-transactions/Edit')
            ->where('recurringTransaction.id', $recurring->id)
        );
});

it('updates a recurring transaction', function () {
    $user = User::factory()->create();
    $account = makeRecurringAccount($user);
    $recurring = $user->recurringTransactions()->create([
        'account_id' => $account->id,
        'type' => 'expense',
        'amount' => 9.99,
        'description' => 'Netflix',
        'frequency' => 'monthly',
        'next_due_date' => now()->addDay(),
        'is_active' => true,
    ]);

    $this->actingAs($user)->put("/recurring-transactions/{$recurring->id}", [
        'account_id' => $account->id,
        'type' => 'expense',
        'amount' => '15.00',
        'description' => 'Netflix Premium',
        'frequency' => 'monthly',
        'next_due_date' => now()->addWeek()->toDateString(),
    ])->assertRedirect('/recurring-transactions');

    expect($recurring->fresh()->description)->toBe('Netflix Premium')
        ->and($recurring->fresh()->amount)->toEqual(15.0);
});

it('rejects editing another users recurring transaction', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    $account = makeRecurringAccount($other);
    $theirs = $other->recurringTransactions()->create([
        'account_id' => $account->id,
        'type' => 'expense',
        'amount' => 9.99,
        'description' => 'Netflix',
        'frequency' => 'monthly',
        'next_due_date' => now()->addDay(),
        'is_active' => true,
    ]);

    $this->actingAs($me)->get("/recurring-transactions/{$theirs->id}/edit")->assertForbidden();
});

test('the list switch pauses and resumes a schedule', function () {
    $user = User::factory()->create();
    $account = Account::create(['user_id' => $user->id, 'name' => 'Checking', 'type' => 'checking', 'balance' => 0, 'currency' => 'EUR', 'is_active' => true]);
    $recurring = RecurringTransaction::create([
        'user_id' => $user->id,
        'account_id' => $account->id,
        'type' => 'expense',
        'amount' => 52,
        'description' => 'Gym',
        'frequency' => 'weekly',
        'next_due_date' => now()->addDays(3)->toDateString(),
        'is_active' => true,
    ]);

    $this->actingAs($user)->patch("/recurring-transactions/{$recurring->id}/toggle")->assertRedirect();
    expect($recurring->fresh()->is_active)->toBeFalse();

    $this->actingAs($user)->patch("/recurring-transactions/{$recurring->id}/toggle");
    expect($recurring->fresh()->is_active)->toBeTrue();

    $this->actingAs($user)->get('/recurring-transactions')
        ->assertInertia(fn ($page) => $page
            ->where('recurringTransactions.0.monthly_equivalent', 225.33)
            ->where('recurringTransactions.0.account.currency', 'EUR')
        );
});

test('another user cannot toggle a schedule', function () {
    $owner = User::factory()->create();
    $account = Account::create(['user_id' => $owner->id, 'name' => 'Checking', 'type' => 'checking', 'balance' => 0, 'currency' => 'USD', 'is_active' => true]);
    $recurring = RecurringTransaction::create([
        'user_id' => $owner->id, 'account_id' => $account->id, 'type' => 'expense', 'amount' => 5,
        'description' => 'X', 'frequency' => 'monthly', 'next_due_date' => now()->toDateString(), 'is_active' => true,
    ]);

    $this->actingAs(User::factory()->create())
        ->patch("/recurring-transactions/{$recurring->id}/toggle")
        ->assertForbidden();
    expect($recurring->fresh()->is_active)->toBeTrue();
});
