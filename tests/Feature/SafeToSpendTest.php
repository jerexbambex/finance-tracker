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

function recurringBill(Account $account, float $amount, string $due, string $frequency = 'monthly', string $type = 'expense', ?Category $category = null): RecurringTransaction
{
    return RecurringTransaction::create([
        'user_id' => $account->user_id, 'account_id' => $account->id, 'type' => $type,
        'amount' => $amount, 'description' => 'Bill', 'frequency' => $frequency,
        'next_due_date' => $due, 'is_active' => true, 'category_id' => $category?->id,
    ]);
}

function reminderBill(User $user, float $amount, string $due, bool $completed = false, ?Category $category = null, string $title = 'Reminder'): void
{
    Reminder::create([
        'user_id' => $user->id, 'title' => $title, 'amount' => $amount,
        'due_date' => $due, 'is_completed' => $completed, 'category_id' => $category?->id,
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

function spendCategory(User $user, string $name): Category
{
    return Category::create(['name' => $name.' '.uniqid(), 'type' => 'expense', 'is_active' => true, 'user_id' => $user->id]);
}

/** A budget for November 2026 in NGN, for [category] or a new one. */
function monthBudget(User $user, float $amount, array $attrs = [], ?Category $category = null): Category
{
    $category ??= spendCategory($user, 'Food');
    Budget::create($attrs + [
        'user_id' => $user->id, 'category_id' => $category->id, 'amount' => $amount, 'currency' => 'NGN',
        'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 11,
    ]);

    return $category;
}

test('nothing to show without an account in the main currency', function () {
    spendAccount($this->user, ['currency' => 'USD', 'balance' => 1000]);
    monthBudget($this->user, 50000);

    expect((new SafeToSpend)->for($this->user))->toBeNull();
});

test("the month's budget less what's spent, less what the bills still due hold back, spread over the days left", function () {
    $checking = spendAccount($this->user, ['balance' => 999999]); // the balance plays no part
    $rent = monthBudget($this->user, 120000);
    $food = monthBudget($this->user, 180000);
    recorded($this->user, 'income', 50000, '2026-11-01');           // income plays no part
    recorded($this->user, 'expense', 100000, '2026-11-05', null, ['category_id' => $food->id]);
    recorded($this->user, 'refund', 2000, '2026-11-06', null, ['category_id' => $food->id]);   // takes back spending
    recorded($this->user, 'expense', 70000, '2026-10-26');           // last month

    recurringBill($checking, 120000, '2026-11-28', 'monthly', 'expense', $rent);
    recurringBill($checking, 5000, '2026-12-01');                    // next month: not a bill yet
    reminderBill($this->user, 700, '2026-11-15');                    // overdue and unpaid: a bill
    reminderBill($this->user, 300, '2026-11-22', true);              // already paid: not a bill

    $result = (new SafeToSpend)->for($this->user);

    // 300,000 budget − 98,000 spent = 202,000 left; 120,700 held for bills.
    expect($result['budget'])->toEqual(300000)
        ->and($result['spent'])->toEqual(98000)
        ->and($result['left'])->toEqual(202000)
        ->and($result['bills_total'])->toEqual(120700)
        ->and($result['set_aside'])->toEqual(120700)
        ->and($result['available'])->toEqual(81300)
        ->and($result['days_left'])->toBe(11)
        ->and($result['per_day'])->toEqual(round(81300 / 11, 2))
        ->and($result)->not->toHaveKeys(['income', 'balance', 'limited_by'])
        ->and(collect($result['bills'])->firstWhere('due_date', '2026-11-15')['overdue'])->toBeTrue()
        ->and($result['bills'][0])->toHaveKeys(['name', 'amount', 'set_aside', 'due_date', 'overdue'])
        ->and($result['bills'][0])->not->toHaveKey('category_id');
});

test("without a budget for the month there's nothing safe to spend, but the bills are listed", function () {
    $checking = spendAccount($this->user);
    recorded($this->user, 'income', 100000, '2026-11-01');
    recorded($this->user, 'expense', 4000, '2026-11-02');
    recurringBill($checking, 20000, '2026-11-25');
    monthBudget($this->user, 50000, ['period_month' => 10]);            // last month
    monthBudget($this->user, 50000, ['currency' => 'USD']);             // another currency
    monthBudget($this->user, 50000, ['period_type' => 'yearly', 'period_month' => null]);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['budget'])->toBeNull()
        ->and($result['left'])->toBeNull()
        ->and($result['available'])->toBeNull()
        ->and($result['per_day'])->toBeNull()
        ->and($result['spent'])->toEqual(4000)
        ->and($result['bills_total'])->toEqual(20000)
        ->and($result['set_aside'])->toEqual(0)
        ->and($result['bills'][0]['set_aside'])->toEqual(0);
});

test('a bill holds back no more than its category has left: one recorded by hand is not taken off twice', function () {
    $rent = monthBudget($this->user, 120000);
    monthBudget($this->user, 80000);
    // Paid by hand, in its category, without marking the reminder paid.
    recorded($this->user, 'expense', 120000, '2026-11-03', null, ['category_id' => $rent->id]);
    reminderBill($this->user, 120000, '2026-11-05', false, $rent, 'Rent');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['left'])->toEqual(80000)
        ->and($result['bills_total'])->toEqual(120000)
        ->and($result['set_aside'])->toEqual(0)
        ->and($result['available'])->toEqual(80000)
        ->and($result['bills'][0])->toMatchArray(['name' => 'Rent', 'amount' => 120000.0, 'set_aside' => 0.0]);
});

test('part of a bill recorded already holds back the rest', function () {
    $rent = monthBudget($this->user, 120000);
    recorded($this->user, 'expense', 50000, '2026-11-03', null, ['category_id' => $rent->id]);
    reminderBill($this->user, 120000, '2026-11-25', false, $rent);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['set_aside'])->toEqual(70000)
        ->and($result['available'])->toEqual(0);
});

test("a category's bills share what it has left, the earliest due first", function () {
    spendAccount($this->user);
    $utilities = monthBudget($this->user, 30000);
    reminderBill($this->user, 15000, '2026-11-27', false, $utilities, 'Electricity');
    reminderBill($this->user, 20000, '2026-11-24', false, $utilities, 'DSTV');

    $result = (new SafeToSpend)->for($this->user);

    expect(array_column($result['bills'], 'set_aside', 'name'))->toEqual(['DSTV' => 20000, 'Electricity' => 10000])
        ->and($result['set_aside'])->toEqual(30000)
        ->and($result['available'])->toEqual(0);
});

test('a bill with no category, or in one without a budget, is held back in full', function () {
    $checking = spendAccount($this->user);
    monthBudget($this->user, 100000);
    recurringBill($checking, 8000, '2026-11-25');                                                     // no category
    reminderBill($this->user, 3000, '2026-11-26', false, spendCategory($this->user, 'Gym'));          // no budget

    $result = (new SafeToSpend)->for($this->user);

    expect($result['set_aside'])->toEqual(11000)
        ->and($result['available'])->toEqual(89000);
});

test('an opening balance, an adjustment or a transfer is not spending', function () {
    $checking = spendAccount($this->user);
    $savings = spendAccount($this->user, ['type' => 'savings']);
    monthBudget($this->user, 10000);
    recorded($this->user, 'opening', 400000, '2026-11-01', $checking);
    recorded($this->user, 'adjustment', 25000, '2026-11-02', $checking);
    recorded($this->user, 'adjustment', 5000, '2026-11-03', $checking, ['transfer_direction' => 'out']);
    recorded($this->user, 'transfer', 30000, '2026-11-04', $checking, ['transfer_direction' => 'out']);
    recorded($this->user, 'transfer', 30000, '2026-11-04', $savings, ['transfer_direction' => 'in']);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['spent'])->toEqual(0)
        ->and($result['available'])->toEqual(10000);
});

test('counts spending on every account in the main currency, and none in another', function () {
    $card = spendAccount($this->user, ['type' => 'credit_card']);
    $dollars = spendAccount($this->user, ['currency' => 'USD']);
    monthBudget($this->user, 50000);
    recorded($this->user, 'expense', 8000, '2026-11-03', $card);
    recorded($this->user, 'expense', 400, '2026-11-04', $dollars);

    $result = (new SafeToSpend)->for($this->user);

    expect($result['spent'])->toEqual(8000)
        ->and($result['available'])->toEqual(42000);
});

test('counts every occurrence of a frequent bill before month end', function () {
    $checking = spendAccount($this->user);
    monthBudget($this->user, 1000);
    recurringBill($checking, 100, '2026-11-21', 'weekly'); // 21st and 28th

    $result = (new SafeToSpend)->for($this->user);

    expect($result['bills_total'])->toEqual(200)
        ->and($result['set_aside'])->toEqual(200)
        ->and($result['available'])->toEqual(800);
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

test('bills can take it below zero, and then nothing a day', function () {
    $checking = spendAccount($this->user);
    monthBudget($this->user, 10000);
    recorded($this->user, 'expense', 5000, '2026-11-02');
    recurringBill($checking, 8000, '2026-11-25');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['left'])->toEqual(5000)
        ->and($result['available'])->toEqual(-3000)
        ->and($result['per_day'])->toEqual(0);
});

test('over budget, it is below zero and nothing a day', function () {
    monthBudget($this->user, 10000);
    recorded($this->user, 'income', 100000, '2026-11-01');
    recorded($this->user, 'expense', 15000, '2026-11-05');

    $result = (new SafeToSpend)->for($this->user);

    expect($result['left'])->toEqual(-5000)
        ->and($result['available'])->toEqual(-5000)
        ->and($result['per_day'])->toEqual(0);
});

test('a due date paid already is not a bill, before the schedule moves on', function () {
    $checking = spendAccount($this->user);
    monthBudget($this->user, 5000);
    $rent = recurringBill($checking, 1000, '2026-11-20', 'weekly'); // the 20th and the 27th
    recorded($this->user, 'expense', 1000, '2026-11-20', $checking, [
        'description' => 'Rent', 'recurring_transaction_id' => $rent->id, 'bill_due_date' => '2026-11-20',
    ]);

    $result = (new SafeToSpend)->for($this->user);

    // The one paid is in this month's spending instead.
    expect($result['bills_total'])->toEqual(1000)
        ->and($result['spent'])->toEqual(1000)
        ->and($result['available'])->toEqual(3000)
        ->and(array_column($result['bills'], 'due_date'))->toBe(['2026-11-27']);
});

test('the dashboard exposes it', function () {
    spendAccount($this->user);
    monthBudget($this->user, 500);

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('safeToSpend.available', 500)->where('safeToSpend.currency', 'NGN'));
});

test('the API has it in camelCase', function () {
    $checking = spendAccount($this->user);
    monthBudget($this->user, 500);
    recorded($this->user, 'expense', 100, '2026-11-01');
    recurringBill($checking, 150, '2026-11-25');
    Sanctum::actingAs($this->user);

    $this->getJson('/api/v1/dashboard')->assertOk()
        ->assertJsonPath('data.safeToSpend.budget', 500)
        ->assertJsonPath('data.safeToSpend.spent', 100)
        ->assertJsonPath('data.safeToSpend.left', 400)
        ->assertJsonPath('data.safeToSpend.billsTotal', 150)
        ->assertJsonPath('data.safeToSpend.setAside', 150)
        ->assertJsonPath('data.safeToSpend.available', 250)
        ->assertJsonPath('data.safeToSpend.bills.0.setAside', 150)
        ->assertJsonMissingPath('data.safeToSpend.income')
        ->assertJsonMissingPath('data.safeToSpend.limitedBy')
        ->assertJsonMissingPath('data.safeToSpend.balance');
});
