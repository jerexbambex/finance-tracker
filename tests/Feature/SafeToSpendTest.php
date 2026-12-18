<?php

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Reminder;
use App\Models\Transaction;
use App\Models\User;
use App\Services\SafeToSpend;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-11-20 09:00:00'); // 11 days left including today
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
});

function spendAccount(User $user, array $attrs = []): Account
{
    return Account::factory()->create($attrs + ['user_id' => $user->id, 'currency' => 'NGN', 'type' => 'checking']);
}

function recurringBill(Account $account, float $amount, string $due, string $frequency = 'monthly', string $type = 'expense'): RecurringTransaction
{
    return RecurringTransaction::create([
        'user_id' => $account->user_id, 'account_id' => $account->id, 'type' => $type,
        'amount' => $amount, 'description' => 'Bill', 'frequency' => $frequency,
        'next_due_date' => $due, 'is_active' => true,
    ]);
}

function reminderBill(User $user, float $amount, string $due, bool $completed = false): void
{
    Reminder::create([
        'user_id' => $user->id, 'title' => 'Reminder', 'amount' => $amount,
        'due_date' => $due, 'is_completed' => $completed,
    ]);
}

test('nothing to show without a spending account in the main currency', function () {
    spendAccount($this->user, ['type' => 'savings', 'balance' => 1000]);
    spendAccount($this->user, ['currency' => 'USD', 'balance' => 1000]);

    expect((new SafeToSpend)->for($this->user))->toBeNull();
});

test('subtracts bills due by month end from checking and cash, spread over the days left', function () {
    $checking = spendAccount($this->user, ['balance' => 100000]);
    spendAccount($this->user, ['type' => 'cash', 'balance' => 10000]);
    spendAccount($this->user, ['type' => 'savings', 'balance' => 999999]); // not spendable

    recurringBill($checking, 20000, '2026-11-25');        // counted
    recurringBill($checking, 5000, '2026-12-01');         // next month: not counted
    reminderBill($this->user, 1000, '2026-11-28');        // counted
    reminderBill($this->user, 700, '2026-11-15');         // overdue and unpaid: counted
    reminderBill($this->user, 300, '2026-11-22', true);   // already paid: not counted

    $result = (new SafeToSpend)->for($this->user);

    expect($result['balance'])->toEqual(110000)
        ->and($result['bills_total'])->toEqual(21700)
        ->and($result['available'])->toEqual(88300)
        ->and($result['days_left'])->toBe(11)
        ->and($result['per_day'])->toEqual(round(88300 / 11, 2))
        ->and(collect($result['bills'])->firstWhere('due_date', '2026-11-15')['overdue'])->toBeTrue();
});

test('counts every occurrence of a frequent bill before month end', function () {
    $checking = spendAccount($this->user, ['balance' => 10000]);
    recurringBill($checking, 100, '2026-11-21', 'weekly'); // 21st and 28th

    expect((new SafeToSpend)->for($this->user)['bills_total'])->toEqual(200);
});

test('ignores recurring income and bills paid from other accounts', function () {
    $checking = spendAccount($this->user, ['balance' => 10000]);
    $card = spendAccount($this->user, ['type' => 'credit_card']);
    recurringBill($checking, 5000, '2026-11-25', 'monthly', 'income');
    recurringBill($card, 3000, '2026-11-25');

    expect((new SafeToSpend)->for($this->user)['bills_total'])->toEqual(0);
});

test('a reminder for the same bill as a recurring expense is counted once', function () {
    $checking = spendAccount($this->user, ['balance' => 10000]);
    recurringBill($checking, 2500, '2026-11-25');
    reminderBill($this->user, 2500, '2026-11-24'); // same bill, a day apart
    reminderBill($this->user, 2500, '2026-11-01'); // same amount but weeks earlier: a different bill

    expect((new SafeToSpend)->for($this->user)['bills_total'])->toEqual(5000);
});

test('per-day is zero, not negative, when bills exceed the balance', function () {
    $checking = spendAccount($this->user, ['balance' => 1000]);
    recurringBill($checking, 4000, '2026-11-25');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['available'])->toEqual(-3000)->and($result['per_day'])->toEqual(0);
});

function monthBudget(User $user, float $amount, array $attrs = []): void
{
    $category = Category::create(['name' => 'Food '.uniqid(), 'type' => 'expense', 'is_active' => true, 'user_id' => $user->id]);
    Budget::create($attrs + [
        'user_id' => $user->id, 'category_id' => $category->id, 'amount' => $amount, 'currency' => 'NGN',
        'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 11,
    ]);
}

/** Spent from an NGN card, so the spending accounts' balance stays as set. */
function spent(User $user, float $amount, string $date, string $type = 'expense'): void
{
    $card = Account::firstWhere(['user_id' => $user->id, 'type' => 'credit_card'])
        ?? spendAccount($user, ['type' => 'credit_card']);
    Transaction::create([
        'user_id' => $user->id, 'account_id' => $card->id, 'type' => $type, 'amount' => $amount,
        'currency' => 'NGN', 'description' => 'Spent', 'transaction_date' => $date,
    ]);
}

test('without a budget for the month it is the money after bills', function () {
    $checking = spendAccount($this->user, ['balance' => 100000]);
    recurringBill($checking, 20000, '2026-11-25');
    monthBudget($this->user, 50000, ['period_month' => 10]);            // last month
    monthBudget($this->user, 50000, ['currency' => 'USD']);             // another currency
    monthBudget($this->user, 50000, ['period_type' => 'yearly', 'period_month' => null]);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['budget'])->toBeNull()
        ->and($result['limited_by'])->toBe('balance')
        ->and($result['available'])->toEqual(80000);
});

test("the month's budget less what's spent and the bills, when that's smaller", function () {
    $checking = spendAccount($this->user, ['balance' => 100000]);
    recurringBill($checking, 20000, '2026-11-25');
    monthBudget($this->user, 30000);
    monthBudget($this->user, 20000);
    spent($this->user, 10000, '2026-11-05');
    spent($this->user, 1000, '2026-11-06', 'refund');   // takes back spending
    spent($this->user, 99999, '2026-10-31');            // last month

    $result = (new SafeToSpend)->for($this->user);

    // 50,000 budget − 9,000 spent − 20,000 bills = 21,000, less than 80,000 of money after bills.
    expect($result['budget'])->toEqual(['total' => 50000, 'spent' => 9000, 'left' => 21000])
        ->and($result['limited_by'])->toBe('budget')
        ->and($result['available'])->toEqual(21000)
        ->and($result['per_day'])->toEqual(round(21000 / 11, 2))
        ->and($result['balance'])->toEqual(100000)
        ->and($result['bills_total'])->toEqual(20000);
});

test('the money after bills, when the budget leaves more', function () {
    spendAccount($this->user, ['balance' => 30000]);
    monthBudget($this->user, 200000);
    spent($this->user, 10000, '2026-11-05');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['limited_by'])->toBe('balance')
        ->and($result['available'])->toEqual(30000)
        ->and($result['budget']['left'])->toEqual(190000);
});

test('over budget, it is below zero and nothing a day', function () {
    spendAccount($this->user, ['balance' => 100000]);
    monthBudget($this->user, 10000);
    spent($this->user, 15000, '2026-11-05');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['limited_by'])->toBe('budget')
        ->and($result['available'])->toEqual(-5000)
        ->and($result['per_day'])->toEqual(0);
});

test('a due date paid already is not a bill, before the schedule moves on', function () {
    $checking = spendAccount($this->user, ['balance' => 100000]);
    $rent = recurringBill($checking, 1000, '2026-11-20', 'weekly'); // the 20th and the 27th
    Transaction::create([
        'user_id' => $this->user->id, 'account_id' => $checking->id, 'type' => 'expense', 'amount' => 1000,
        'currency' => 'NGN', 'description' => 'Rent', 'transaction_date' => '2026-11-20',
        'recurring_transaction_id' => $rent->id, 'bill_due_date' => '2026-11-20',
    ]);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['bills_total'])->toEqual(1000)
        ->and(array_column($result['bills'], 'due_date'))->toBe(['2026-11-27']);
});

test('the dashboard exposes it', function () {
    spendAccount($this->user, ['balance' => 500]);

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('safeToSpend.available', 500)->where('safeToSpend.currency', 'NGN'));
});

test('the API has it in camelCase', function () {
    spendAccount($this->user, ['balance' => 500]);
    monthBudget($this->user, 300);
    Sanctum::actingAs($this->user);

    $this->getJson('/api/v1/dashboard')->assertOk()
        ->assertJsonPath('data.safeToSpend.limitedBy', 'budget')
        ->assertJsonPath('data.safeToSpend.available', 300)
        ->assertJsonPath('data.safeToSpend.budget.left', 300);
});
