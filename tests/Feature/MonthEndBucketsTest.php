<?php

use App\Filament\Widgets\IncomeExpenseTrend;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\BillReminderNotification;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

// Stepping back whole months from the 29th-31st overflows (Dec 31 minus one
// month is "Nov 31", i.e. Dec 1), which used to repeat a month and drop
// another. Month buckets are now counted from the first of the month.

function spendOn(Account $account, string $date, float $amount): void
{
    Transaction::factory()->create([
        'account_id' => $account->id,
        'user_id' => $account->user_id,
        'type' => 'expense',
        'amount' => $amount,
        'transaction_date' => $date,
    ]);
}

test('the reports trend keeps every month on the 31st', function () {
    $this->travelTo('2026-12-31 12:00:00');
    $account = Account::factory()->create(['currency' => 'USD']);
    spendOn($account, '2026-11-15', 20);
    spendOn($account, '2026-12-15', 10);

    $this->actingAs($account->user)->get(route('reports.index'))
        ->assertInertia(fn ($page) => $page
            ->where('monthlyTrends.10.month', 'Nov 2026')
            ->where('monthlyTrends.10.expense.USD', 20)
            ->where('monthlyTrends.11.month', 'Dec 2026')
            ->where('monthlyTrends.11.expense.USD', 10)
        );
});

test('the reports trend includes its oldest month on the 31st', function () {
    $this->travelTo('2026-10-31 12:00:00');
    $account = Account::factory()->create(['currency' => 'USD']);
    spendOn($account, '2025-11-10', 25);

    $this->actingAs($account->user)->get(route('reports.index'))
        ->assertInertia(fn ($page) => $page
            ->where('monthlyTrends.0.month', 'Nov 2025')
            ->where('monthlyTrends.0.expense.USD', 25)
        );
});

test('the dashboard trend keeps every month on the 31st', function () {
    $this->travelTo('2026-12-31 12:00:00');
    $account = Account::factory()->create(['currency' => 'USD']);
    spendOn($account, '2026-11-15', 20);
    spendOn($account, '2026-12-15', 10);

    $this->actingAs($account->user)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('monthlyTrend.4.month', 'Nov')
            ->where('monthlyTrend.4.expense.USD', 20)
            ->where('monthlyTrend.5.month', 'Dec')
            ->where('monthlyTrend.5.expense.USD', 10)
        );
});

test('the admin income and expense trend works on SQLite and on the 31st', function () {
    $this->travelTo('2026-12-31 12:00:00');
    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $account = Account::factory()->create(['currency' => 'USD']);
    spendOn($account, '2026-11-15', 20);
    spendOn($account, '2026-12-15', 10);

    $widget = Livewire::test(IncomeExpenseTrend::class, ['filter' => 'USD'])->assertOk()->instance();
    $data = (fn () => $this->getData())->call($widget);

    expect($data['labels'][4])->toBe('Nov 2026')
        ->and($data['labels'][5])->toBe('Dec 2026')
        ->and($data['datasets'][1]['data'][4])->toEqual(20)
        ->and($data['datasets'][1]['data'][5])->toEqual(10);
});

test('bill reminders are sent for bills due today', function () {
    Notification::fake();
    $this->travelTo('2026-12-04 09:00:00');
    $user = User::factory()->create();

    $due = fn (string $title, string $date) => $user->reminders()->create([
        'title' => $title,
        'due_date' => $date,
        'is_recurring' => false,
    ]);
    $due('Rent', '2026-12-04');
    $due('Phone', '2026-12-07');
    $due('Missed', '2026-12-03');
    $due('Later', '2026-12-08');

    $this->artisan('reminders:send')->assertSuccessful();

    $sent = collect(Notification::sent($user, BillReminderNotification::class))
        ->map(fn ($notification) => $notification->reminder->title)
        ->sort()
        ->values()
        ->all();

    expect($sent)->toBe(['Phone', 'Rent']);
});
