<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Goal;
use App\Models\RecurringTransaction;
use App\Models\Reminder;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Realistic demo data for the seeded admin: three full months plus the
 * current month of everyday money, in two currencies, with a credit card,
 * transfers, budgets, goals, recurring schedules and bill reminders.
 *
 * Amounts are in dollars (the models store cents). Balances are never set
 * directly: opening balances and transfers go through transactions so the
 * TransactionObserver keeps every account consistent, as the app does.
 * Amounts vary by month from fixed tables, so runs are reproducible.
 */
class TestDataSeeder extends Seeder
{
    private User $user;

    /** @var array<string, Category> */
    private array $categories = [];

    public function run(): void
    {
        $user = User::where('email', 'admin@example.com')->first();

        // Skip users that already have data so a re-run never doubles it.
        if (! $user || $user->accounts()->exists()) {
            return;
        }

        $this->user = $user;
        $this->categories = Category::whereNull('user_id')->get()->keyBy('name')->all();

        DB::transaction(function () {
            $today = now()->startOfDay();
            $start = $today->copy()->startOfMonth()->subMonths(3);

            $checking = $this->account('Main Checking', 'checking', 'USD', 3200, $start);
            $savings = $this->account('High-Yield Savings', 'savings', 'USD', 8500, $start);
            $card = $this->account('Visa Card', 'credit_card', 'USD', 0, $start);
            $euro = $this->account('Euro Account', 'checking', 'EUR', 640, $start);

            for ($m = 0; $m < 4; $m++) {
                $month = $start->copy()->addMonths($m);
                $on = fn (int $day) => $month->copy()->day(min($day, $month->daysInMonth));
                $v = fn (array $values) => $values[$m % count($values)];

                // Income
                $this->tx($checking, 'Salary', 'income', 2250, 'Paycheck — Northwind Ltd', $on(1), $today);
                $this->tx($checking, 'Salary', 'income', 2250, 'Paycheck — Northwind Ltd', $on(15), $today);
                if ($m % 2 === 1) {
                    $this->tx($checking, 'Freelance', 'income', $v([0, 380, 0, 520]), 'Website project invoice', $on(22), $today);
                }

                // Fixed costs from checking
                $this->tx($checking, 'Housing', 'expense', 1650, 'Rent', $on(2), $today);
                $this->tx($checking, 'Housing', 'expense', $v([96.40, 118.75, 142.10, 131.55]), 'Electricity & water', $on(8), $today);
                $this->tx($checking, 'Insurance', 'expense', 84, 'Car insurance', $on(10), $today);

                // Everyday spending on the card
                foreach ([4, 11, 18, 25] as $i => $day) {
                    $this->tx($card, 'Food & Dining', 'expense', $v([[86.20, 64.15, 102.80, 71.45], [93.60, 58.90, 111.25, 77.30], [79.85, 68.40, 97.10, 84.95], [101.30, 62.75, 88.60, 73.20]])[$i], 'Groceries — FreshMart', $on($day), $today);
                }
                foreach ([[6, 'Lunch with team', [24.50, 31.20, 18.75, 27.90]], [13, 'Thai Garden', [42.80, 38.60, 51.40, 46.15]], [27, 'Coffee & pastries', [12.60, 9.80, 14.25, 11.40]]] as [$day, $what, $amounts]) {
                    $this->tx($card, 'Food & Dining', 'expense', $amounts[$m], $what, $on($day), $today);
                }
                $this->tx($card, 'Transportation', 'expense', $v([46.30, 51.85, 39.90, 48.70]), 'Fuel — Shell', $on(9), $today);
                $this->tx($card, 'Transportation', 'expense', $v([42.10, 37.65, 49.20, 44.80]), 'Fuel — Shell', $on(23), $today);
                $this->tx($card, 'Transportation', 'expense', 30, 'Transit pass top-up', $on(3), $today);
                $this->tx($card, 'Entertainment', 'expense', 15.49, 'Netflix', $on(6), $today);
                $this->tx($card, 'Entertainment', 'expense', 10.99, 'Spotify', $on(14), $today);
                $this->tx($card, 'Personal Care', 'expense', 39, 'Gym membership', $on(3), $today);
                $this->tx($card, 'Shopping', 'expense', $v([64.99, 129.50, 42.00, 88.25]), $v(['Running shoes', 'Winter jacket', 'Books', 'Kitchen supplies']), $on(19), $today);
                if ($m === 2) {
                    $this->tx($card, 'Healthcare', 'expense', 45, 'Pharmacy', $on(16), $today);
                }

                // Spending in euros
                $this->tx($euro, 'Food & Dining', 'expense', $v([18.40, 22.90, 15.60, 26.30]), 'Café Lumière', $on(7), $today);
                $this->tx($euro, 'Transportation', 'expense', $v([32.00, 28.50, 35.20, 30.80]), 'Train tickets', $on(20), $today);

                // Moving money: pay off the card, put some aside
                $this->transfer($checking, $card, $v([610, 645, 595, 655]), 'Visa card payment', $on(21), $today);
                $this->transfer($checking, $savings, 400, 'Monthly savings', $on(16), $today);
            }

            $this->budgets($today);
            $this->goals($today);
            $this->schedules($checking, $card, $today);
        });
    }

    private function account(string $name, string $type, string $currency, float $opening, Carbon $date): Account
    {
        $account = Account::create([
            'user_id' => $this->user->id,
            'name' => $name,
            'type' => $type,
            'balance' => 0,
            'currency' => $currency,
            'is_active' => true,
        ]);

        if ($opening > 0) {
            $account->transactions()->create([
                'user_id' => $this->user->id,
                'type' => 'opening',
                'amount' => $opening,
                'currency' => $currency,
                'description' => 'Opening balance',
                'transaction_date' => $date,
            ]);
        }

        return $account;
    }

    private function tx(Account $account, string $category, string $type, float $amount, string $description, Carbon $date, Carbon $today): void
    {
        if ($amount <= 0 || $date->gt($today)) {
            return;
        }

        Transaction::create([
            'user_id' => $this->user->id,
            'account_id' => $account->id,
            'category_id' => $this->categories[$category]->id,
            'type' => $type,
            'amount' => $amount,
            'currency' => $account->currency,
            'description' => $description,
            'transaction_date' => $date,
        ]);
    }

    private function transfer(Account $from, Account $to, float $amount, string $description, Carbon $date, Carbon $today): void
    {
        if ($date->gt($today)) {
            return;
        }

        $group = (string) Str::uuid();
        foreach ([[$from, 'out'], [$to, 'in']] as [$account, $direction]) {
            Transaction::create([
                'user_id' => $this->user->id,
                'account_id' => $account->id,
                'type' => 'transfer',
                'transfer_group_id' => $group,
                'transfer_direction' => $direction,
                'amount' => $amount,
                'currency' => $account->currency,
                'description' => $description,
                'transaction_date' => $date,
            ]);
        }
    }

    private function budgets(Carbon $today): void
    {
        // Food runs close to its limit and Shopping goes over, so the
        // warning states have something to show.
        foreach (['Housing' => 1800, 'Food & Dining' => 650, 'Transportation' => 220, 'Entertainment' => 40, 'Shopping' => 75] as $category => $amount) {
            Budget::create([
                'user_id' => $this->user->id,
                'category_id' => $this->categories[$category]->id,
                'amount' => $amount,
                'currency' => 'USD',
                'period_type' => 'monthly',
                'period_year' => $today->year,
                'period_month' => $today->month,
                'is_active' => true,
            ]);
        }
    }

    private function goals(Carbon $today): void
    {
        foreach ([
            ['Emergency fund', 'Six months of essential costs', 15000, 8900, 14, 'Savings'],
            ['Trip to Japan', 'Two weeks in spring', 4500, 1650, 9, 'Travel'],
            ['New laptop', null, 1800, 1800, 2, 'Technology'],
        ] as [$name, $description, $target, $saved, $months, $category]) {
            Goal::create([
                'user_id' => $this->user->id,
                'name' => $name,
                'description' => $description,
                'target_amount' => $target,
                'current_amount' => $saved,
                'currency' => 'USD',
                'target_date' => $today->copy()->addMonths($months),
                'category' => $category,
                'is_completed' => $saved >= $target,
                'is_active' => true,
            ]);
        }
    }

    private function schedules(Account $checking, Account $card, Carbon $today): void
    {
        $next = fn (int $day) => $today->day < $day
            ? $today->copy()->day($day)
            : $today->copy()->addMonthNoOverflow()->day($day);

        foreach ([
            [$checking, 'Salary', 'income', 2250, 'Paycheck — Northwind Ltd', $next(15)],
            [$checking, 'Housing', 'expense', 1650, 'Rent', $next(2)],
            [$card, 'Entertainment', 'expense', 15.49, 'Netflix', $next(6)],
            [$card, 'Personal Care', 'expense', 39, 'Gym membership', $next(3)],
        ] as [$account, $category, $type, $amount, $description, $due]) {
            RecurringTransaction::create([
                'user_id' => $this->user->id,
                'account_id' => $account->id,
                'category_id' => $this->categories[$category]->id,
                'type' => $type,
                'amount' => $amount,
                'description' => $description,
                'frequency' => 'monthly',
                'next_due_date' => $due,
                'is_active' => true,
            ]);
        }

        foreach ([
            ['Electricity bill', 'Housing', 130, 3, true, 'monthly', false],
            ['Car insurance renewal', 'Insurance', 1008, 18, true, 'yearly', false],
            ['Dentist appointment', 'Healthcare', 60, -2, false, null, false],
            ['Phone bill', 'Miscellaneous', 45, -6, true, 'monthly', true],
        ] as [$title, $category, $amount, $inDays, $recurring, $frequency, $done]) {
            Reminder::create([
                'user_id' => $this->user->id,
                'category_id' => $this->categories[$category]->id,
                'title' => $title,
                'amount' => $amount,
                'due_date' => $today->copy()->addDays($inDays),
                'is_recurring' => $recurring,
                'frequency' => $frequency,
                'is_completed' => $done,
                'completed_at' => $done ? $today->copy()->addDays($inDays) : null,
            ]);
        }
    }
}
