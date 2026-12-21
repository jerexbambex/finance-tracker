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

/** A transaction the user recorded, on their NGN checking account unless another is given. */
function recorded(User $user, string $type, float $amount, string $date, ?Account $account = null, array $attrs = []): void
{
    $account ??= Account::firstWhere(['user_id' => $user->id, 'currency' => 'NGN', 'type' => 'checking'])
        ?? spendAccount($user);
    Transaction::create($attrs + [
        'user_id' => $user->id, 'account_id' => $account->id, 'type' => $type, 'amount' => $amount,
        'currency' => $account->currency, 'description' => ucfirst($type), 'transaction_date' => $date,
    ]);
}

function monthBudget(User $user, float $amount, array $attrs = []): void
{
    $category = Category::create(['name' => 'Food '.uniqid(), 'type' => 'expense', 'is_active' => true, 'user_id' => $user->id]);
    Budget::create($attrs + [
        'user_id' => $user->id, 'category_id' => $category->id, 'amount' => $amount, 'currency' => 'NGN',
        'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 11,
    ]);
}

test('nothing to show without an account in the main currency', function () {
    spendAccount($this->user, ['currency' => 'USD', 'balance' => 1000]);

    expect((new SafeToSpend)->for($this->user))->toBeNull();
});

test("this month's income less spending, less the bills due by month end, spread over the days left", function () {
    $checking = spendAccount($this->user, ['balance' => 999999]); // the balance plays no part
    recorded($this->user, 'income', 150000, '2026-11-01');
    recorded($this->user, 'expense', 40000, '2026-11-05');
    recorded($this->user, 'refund', 1000, '2026-11-06');       // takes back spending
    recorded($this->user, 'income', 500000, '2026-10-25');     // last month
    recorded($this->user, 'expense', 70000, '2026-10-26');     // last month

    recurringBill($checking, 20000, '2026-11-25');        // counted
    recurringBill($checking, 5000, '2026-12-01');         // next month: not counted
    reminderBill($this->user, 1000, '2026-11-28');        // counted
    reminderBill($this->user, 700, '2026-11-15');         // overdue and unpaid: counted
    reminderBill($this->user, 300, '2026-11-22', true);   // already paid: not counted

    $result = (new SafeToSpend)->for($this->user);

    expect($result['income'])->toEqual(150000)
        ->and($result['spent'])->toEqual(39000)
        ->and($result['left'])->toEqual(111000)
        ->and($result['bills_total'])->toEqual(21700)
        ->and($result['limited_by'])->toBe('month')
        ->and($result['available'])->toEqual(89300)
        ->and($result['days_left'])->toBe(11)
        ->and($result['per_day'])->toEqual(round(89300 / 11, 2))
        ->and($result)->not->toHaveKey('balance')
        ->and(collect($result['bills'])->firstWhere('due_date', '2026-11-15')['overdue'])->toBeTrue();
});

test('an opening balance, an adjustment or a transfer is neither income nor spending', function () {
    $checking = spendAccount($this->user);
    $savings = spendAccount($this->user, ['type' => 'savings']);
    recorded($this->user, 'opening', 400000, '2026-11-01', $checking);
    recorded($this->user, 'adjustment', 25000, '2026-11-02', $checking);
    recorded($this->user, 'adjustment', 5000, '2026-11-03', $checking, ['transfer_direction' => 'out']);
    recorded($this->user, 'transfer', 30000, '2026-11-04', $checking, ['transfer_direction' => 'out']);
    recorded($this->user, 'transfer', 30000, '2026-11-04', $savings, ['transfer_direction' => 'in']);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['income'])->toEqual(0)
        ->and($result['spent'])->toEqual(0)
        ->and($result['available'])->toEqual(0);
});

test('counts income and spending on every account in the main currency, and none in another', function () {
    $card = spendAccount($this->user, ['type' => 'credit_card']);
    $dollars = spendAccount($this->user, ['currency' => 'USD']);
    recorded($this->user, 'income', 50000, '2026-11-01');
    recorded($this->user, 'expense', 8000, '2026-11-03', $card);
    recorded($this->user, 'income', 900, '2026-11-03', $dollars);
    recorded($this->user, 'expense', 400, '2026-11-04', $dollars);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['income'])->toEqual(50000)
        ->and($result['spent'])->toEqual(8000)
        ->and($result['available'])->toEqual(42000);
});

test('counts every occurrence of a frequent bill before month end', function () {
    $checking = spendAccount($this->user);
    recurringBill($checking, 100, '2026-11-21', 'weekly'); // 21st and 28th

    expect((new SafeToSpend)->for($this->user)['bills_total'])->toEqual(200);
});

test('bills come from every account in the main currency, but not recurring income or another currency', function () {
    $checking = spendAccount($this->user);
    $card = spendAccount($this->user, ['type' => 'credit_card']);
    $dollars = spendAccount($this->user, ['currency' => 'USD']);
    recurringBill($checking, 5000, '2026-11-25', 'monthly', 'income');
    recurringBill($card, 3000, '2026-11-25');     // spent from the card once paid: counted
    recurringBill($dollars, 20, '2026-11-25');

    expect((new SafeToSpend)->for($this->user)['bills_total'])->toEqual(3000);
});

test('a reminder for the same bill as a recurring expense is counted once', function () {
    $checking = spendAccount($this->user);
    recurringBill($checking, 2500, '2026-11-25');
    reminderBill($this->user, 2500, '2026-11-24'); // same bill, a day apart
    reminderBill($this->user, 2500, '2026-11-01'); // same amount but weeks earlier: a different bill

    expect((new SafeToSpend)->for($this->user)['bills_total'])->toEqual(5000);
});

test("per-day is zero, not negative, when bills are more than what's left this month", function () {
    $checking = spendAccount($this->user);
    recorded($this->user, 'income', 1000, '2026-11-02');
    recurringBill($checking, 4000, '2026-11-25');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['available'])->toEqual(-3000)->and($result['per_day'])->toEqual(0);
});

test("without a budget for the month it is the month's income less spending and bills", function () {
    $checking = spendAccount($this->user);
    recorded($this->user, 'income', 100000, '2026-11-01');
    recurringBill($checking, 20000, '2026-11-25');
    monthBudget($this->user, 50000, ['period_month' => 10]);            // last month
    monthBudget($this->user, 50000, ['currency' => 'USD']);             // another currency
    monthBudget($this->user, 50000, ['period_type' => 'yearly', 'period_month' => null]);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['budget'])->toBeNull()
        ->and($result['limited_by'])->toBe('month')
        ->and($result['available'])->toEqual(80000);
});

test("the month's budget less what's spent and the bills, when that's smaller", function () {
    $checking = spendAccount($this->user);
    recorded($this->user, 'income', 100000, '2026-11-01');
    recurringBill($checking, 20000, '2026-11-25');
    monthBudget($this->user, 30000);
    monthBudget($this->user, 20000);
    recorded($this->user, 'expense', 10000, '2026-11-05');
    recorded($this->user, 'refund', 1000, '2026-11-06');   // takes back spending
    recorded($this->user, 'expense', 99999, '2026-10-31'); // last month

    $result = (new SafeToSpend)->for($this->user);

    // 50,000 budget − 9,000 spent − 20,000 bills = 21,000, less than
    // 100,000 income − 9,000 spent − 20,000 bills = 71,000.
    expect($result['budget'])->toEqual(['total' => 50000, 'spent' => 9000, 'left' => 21000])
        ->and($result['limited_by'])->toBe('budget')
        ->and($result['available'])->toEqual(21000)
        ->and($result['per_day'])->toEqual(round(21000 / 11, 2))
        ->and($result['left'])->toEqual(91000)
        ->and($result['bills_total'])->toEqual(20000);
});

test("the month's income less spending, when the budget leaves more", function () {
    recorded($this->user, 'income', 30000, '2026-11-01');
    monthBudget($this->user, 200000);
    recorded($this->user, 'expense', 10000, '2026-11-05');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['limited_by'])->toBe('month')
        ->and($result['available'])->toEqual(20000)
        ->and($result['budget']['left'])->toEqual(190000);
});

test('over budget, it is below zero and nothing a day', function () {
    recorded($this->user, 'income', 100000, '2026-11-01');
    monthBudget($this->user, 10000);
    recorded($this->user, 'expense', 15000, '2026-11-05');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['limited_by'])->toBe('budget')
        ->and($result['available'])->toEqual(-5000)
        ->and($result['per_day'])->toEqual(0);
});

test('a due date paid already is not a bill, before the schedule moves on', function () {
    $checking = spendAccount($this->user);
    $rent = recurringBill($checking, 1000, '2026-11-20', 'weekly'); // the 20th and the 27th
    recorded($this->user, 'expense', 1000, '2026-11-20', $checking, [
        'description' => 'Rent', 'recurring_transaction_id' => $rent->id, 'bill_due_date' => '2026-11-20',
    ]);

    $result = (new SafeToSpend)->for($this->user);

    // The one paid is in this month's spending instead.
    expect($result['bills_total'])->toEqual(1000)
        ->and($result['spent'])->toEqual(1000)
        ->and(array_column($result['bills'], 'due_date'))->toBe(['2026-11-27']);
});

test('the dashboard exposes it', function () {
    recorded($this->user, 'income', 500, '2026-11-01');

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('safeToSpend.available', 500)->where('safeToSpend.currency', 'NGN'));
});

test('the API has it in camelCase', function () {
    recorded($this->user, 'income', 500, '2026-11-01');
    monthBudget($this->user, 300);
    Sanctum::actingAs($this->user);

    $this->getJson('/api/v1/dashboard')->assertOk()
        ->assertJsonPath('data.safeToSpend.income', 500)
        ->assertJsonPath('data.safeToSpend.left', 500)
        ->assertJsonPath('data.safeToSpend.limitedBy', 'budget')
        ->assertJsonPath('data.safeToSpend.available', 300)
        ->assertJsonPath('data.safeToSpend.budget.left', 300)
        ->assertJsonMissingPath('data.safeToSpend.balance');
});
