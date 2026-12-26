<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-26 10:00:00');
    $this->user = User::factory()->create(['base_currency' => 'NGN', 'timezone' => 'Africa/Lagos']);
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN', 'balance' => 0]);
    Sanctum::actingAs($this->user);
});

function wrapRow(string $date, float $amount, array $attributes = []): Transaction
{
    return Transaction::factory()->create($attributes + [
        'user_id' => test()->user->id, 'account_id' => test()->account->id, 'category_id' => null, 'type' => 'expense',
        'amount' => $amount, 'currency' => 'NGN', 'description' => 'Something', 'transaction_date' => $date,
    ]);
}

test('a year with nothing in it has nothing to say', function () {
    $this->getJson('/api/v1/wrap')->assertOk()
        ->assertJsonPath('data.year', 2026)
        ->assertJsonPath('data.currency', 'NGN')
        ->assertJsonPath('data.transactionCount', 0)
        ->assertJsonPath('data.keptPercentage', null)
        ->assertJsonPath('data.biggestMonth', null)
        ->assertJsonPath('data.quietestMonth', null)
        ->assertJsonPath('data.biggestPurchase', null)
        ->assertJsonPath('data.favouritePlace', null)
        ->assertJsonPath('data.busiestWeekday', null)
        ->assertJsonPath('data.previousYear', null)
        ->assertJsonPath('data.noSpendDays', 0)
        ->assertJsonCount(12, 'data.months');
});

test('totals count confirmed income and spending less refunds, and nothing else', function () {
    wrapRow('2026-01-05', 1000, ['type' => 'income']);
    wrapRow('2026-01-06', 700);
    wrapRow('2026-01-07', 100, ['type' => 'refund']);
    wrapRow('2026-01-08', 5000, ['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => 'held']);
    wrapRow('2026-01-09', 300, ['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => 'unconfirmed']);
    wrapRow('2026-01-10', 9000, ['type' => 'transfer', 'transfer_direction' => 'out']);
    wrapRow('2025-12-31', 400);
    // Dated after today.
    wrapRow('2026-12-30', 400);

    $this->getJson('/api/v1/wrap?year=2026')->assertOk()
        ->assertJsonPath('data.transactionCount', 3)
        ->assertJsonPath('data.income', 1000)
        ->assertJsonPath('data.spent', 600)
        ->assertJsonPath('data.kept', 400)
        ->assertJsonPath('data.keptPercentage', 40)
        ->assertJsonPath('data.months.0', ['month' => '2026-01', 'income' => 1000, 'spent' => 600])
        ->assertJsonPath('data.unconfirmed', ['count' => 1, 'total' => 300]);
});

test('it runs up to today until the year ends in the user’s timezone', function () {
    $this->getJson('/api/v1/wrap')->assertJsonPath('data.isComplete', false)->assertJsonPath('data.to', '2026-12-26');

    // Already January in Lagos.
    $this->travelTo('2026-12-31 23:30:00');
    $this->getJson('/api/v1/wrap?year=2026')->assertJsonPath('data.isComplete', true)->assertJsonPath('data.to', '2026-12-31');
    $this->getJson('/api/v1/wrap')->assertJsonPath('data.year', 2027);
});

test('a year to come, or a currency we do not know, is refused', function () {
    $this->getJson('/api/v1/wrap?year=2027')->assertUnprocessable()->assertJsonStructure(['errors' => ['year']]);
    $this->getJson('/api/v1/wrap?currency=XYZ')->assertUnprocessable()->assertJsonStructure(['errors' => ['currency']]);
});

test('one currency at a time, naming the others', function () {
    $usd = Account::factory()->for($this->user)->create(['currency' => 'USD']);
    wrapRow('2026-02-01', 500);
    wrapRow('2026-02-01', 20, ['account_id' => $usd->id, 'currency' => 'USD']);

    $this->getJson('/api/v1/wrap')->assertJsonPath('data.spent', 500)->assertJsonPath('data.otherCurrencies', ['USD']);
    $this->getJson('/api/v1/wrap?currency=USD')->assertJsonPath('data.spent', 20)->assertJsonPath('data.otherCurrencies', ['NGN']);
});

test('only a whole month can be the quietest', function () {
    // Started mid-January, and December isn't over.
    wrapRow('2026-01-20', 10);
    wrapRow('2026-02-10', 300);
    wrapRow('2026-03-10', 900);
    wrapRow('2026-12-10', 20);

    $this->getJson('/api/v1/wrap')
        ->assertJsonPath('data.biggestMonth', ['month' => '2026-03', 'spent' => 900])
        ->assertJsonPath('data.quietestMonth', ['month' => '2026-02', 'spent' => 300]);
});

test('the top five categories, as shares of everything spent', function () {
    foreach ([600, 200, 100, 50, 30, 20] as $i => $amount) {
        $category = Category::factory()->create(['user_id' => $this->user->id, 'name' => "Category {$i}", 'type' => 'expense']);
        // The last day counts too.
        wrapRow('2026-12-26', $amount, ['category_id' => $category->id]);
    }

    $this->getJson('/api/v1/wrap')->assertJsonCount(5, 'data.topCategories')
        ->assertJsonPath('data.topCategories.0', ['name' => 'Category 0', 'amount' => 600, 'count' => 1, 'percentage' => 60])
        ->assertJsonPath('data.topCategories.4.name', 'Category 4');
});

test('the biggest purchase is the biggest one kept', function () {
    $returned = wrapRow('2026-04-01', 5000, ['description' => 'TV']);
    wrapRow('2026-04-09', 5000, ['type' => 'refund', 'refund_of_id' => $returned->id]);
    $phone = wrapRow('2026-05-01', 3000, ['description' => 'Phone']);
    wrapRow('2026-05-02', 500, ['type' => 'refund', 'refund_of_id' => $phone->id]);
    wrapRow('2026-06-01', 2000, ['description' => 'Flight']);

    $this->getJson('/api/v1/wrap')->assertJsonPath('data.biggestPurchase', [
        'description' => 'Phone', 'amount' => 2500, 'date' => '2026-05-01', 'category' => null,
    ]);
});

test('the favourite place is somewhere chosen: not a fee, a bill or a passing visit', function () {
    foreach (range(1, 6) as $i) {
        wrapRow('2026-04-0'.$i, 50, ['description' => 'NIP TRANSFER CHARGE']);
        wrapRow('2026-05-0'.$i, 900, ['description' => 'Netflix', 'is_recurring' => true]);
    }
    wrapRow('2026-06-01', 10, ['description' => 'Cinema']);
    wrapRow('2026-06-02', 10, ['description' => 'Cinema']);
    $this->getJson('/api/v1/wrap')->assertJsonPath('data.favouritePlace', null);

    // The same shop, with another reference each time.
    foreach (['POS/SHOPRITE LEKKI/001', 'POS/SHOPRITE LEKKI/002', 'Shoprite Lekki', 'Shoprite Lekki'] as $description) {
        wrapRow('2026-07-01', 100, ['description' => $description]);
    }
    $this->getJson('/api/v1/wrap')->assertJsonPath('data.favouritePlace', ['name' => 'Shoprite Lekki', 'count' => 4, 'total' => 400]);
});

test('no-spend days count from the first transaction', function () {
    wrapRow('2026-12-20', 100, ['type' => 'income']);
    wrapRow('2026-12-22', 100);
    wrapRow('2026-12-22', 50);
    // 20 to 26 December is seven days, one of them with spending.
    $this->getJson('/api/v1/wrap')->assertJsonPath('data.noSpendDays', 6)
        // A Tuesday.
        ->assertJsonPath('data.busiestWeekday', ['weekday' => 2, 'spent' => 150, 'count' => 2]);
});

test('goals count what went in this year', function () {
    $goal = $this->user->goals()->create(['name' => 'Emergency fund', 'target_amount' => 500, 'current_amount' => 500, 'currency' => 'NGN', 'is_completed' => true, 'is_active' => true]);
    foreach ([['2025-11-01', 200], ['2026-03-01', 400], ['2026-04-01', -100]] as [$date, $amount]) {
        $goal->contributions()->create(['user_id' => $this->user->id, 'amount' => $amount, 'contribution_date' => $date]);
    }

    $this->getJson('/api/v1/wrap')->assertJsonPath('data.goals', ['saved' => 300, 'reached' => ['Emergency fund']]);
});

test('last year is compared over the same days, once there is a year of it', function () {
    wrapRow('2025-01-10', 400);
    // Later in the year than today is.
    wrapRow('2025-12-28', 5000);
    wrapRow('2026-03-01', 500);
    $this->getJson('/api/v1/wrap')->assertJsonPath('data.previousYear', ['spent' => 400, 'changePercentage' => 25]);

    // Started last June: nothing fair to compare with.
    Transaction::whereDate('transaction_date', '2025-01-10')->update(['transaction_date' => '2025-06-10']);
    $this->getJson('/api/v1/wrap')->assertJsonPath('data.previousYear', null);
});

test('it is the user’s own, and needs a login', function () {
    $other = User::factory()->create();
    Transaction::factory()->create(['user_id' => $other->id, 'account_id' => Account::factory()->for($other)->create(['currency' => 'NGN'])->id, 'transaction_date' => '2026-05-01']);
    $this->getJson('/api/v1/wrap')->assertJsonPath('data.transactionCount', 0);

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/wrap')->assertUnauthorized();
});
