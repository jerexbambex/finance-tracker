<?php

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\Reminder;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-18 09:00:00');
    $this->user = User::factory()->create(['timezone' => 'Africa/Lagos', 'base_currency' => 'NGN']);
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    Sanctum::actingAs($this->user);
});

function billReminder(User $user, array $attributes = []): Reminder
{
    return $user->reminders()->create(['title' => 'DSTV', 'amount' => 24500, 'due_date' => '2026-12-20', 'is_recurring' => true, 'frequency' => 'monthly', ...$attributes]);
}

function billSchedule(User $user, Account $account, array $attributes = []): RecurringTransaction
{
    return RecurringTransaction::create([
        'user_id' => $user->id, 'account_id' => $account->id, 'type' => 'expense', 'amount' => 4400,
        'description' => 'Netflix', 'frequency' => 'monthly', 'next_due_date' => '2026-12-20', 'is_active' => true, ...$attributes,
    ]);
}

function billExpense(Account $account, array $attributes = []): array
{
    return ['accountId' => $account->id, 'type' => 'expense', 'amount' => 24500, 'description' => 'DSTV', 'date' => '2026-12-18', ...$attributes];
}

test('an expense added with its reminder pays it once, and a retry gets the first payment back', function () {
    $reminder = billReminder($this->user);

    $id = $this->postJson('/api/v1/transactions', billExpense($this->account, ['reminderId' => $reminder->id]))
        ->assertCreated()
        ->assertJsonPath('data.reminderId', $reminder->id)
        ->assertJsonPath('data.billDueDate', '2026-12-20')
        ->json('data.id');

    expect($reminder->fresh()->is_completed)->toBeTrue()
        // A monthly reminder gets its next due date.
        ->and($this->user->reminders()->where('is_completed', false)->value('due_date')->toDateString())->toBe('2027-01-20');

    $this->getJson("/api/v1/reminders/{$reminder->id}")->assertJsonPath('data.paymentId', $id);

    // Sent again (a timeout, a double tap): nothing new, and the answer names the payment.
    $this->postJson('/api/v1/transactions', billExpense($this->account, ['reminderId' => $reminder->id]))
        ->assertStatus(409)
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('message', 'This bill is already paid: DSTV on 18 Dec 2026.');

    expect(Transaction::count())->toBe(1)
        ->and($this->user->reminders()->count())->toBe(2);
});

test('a saved expense can be recorded as the bill it paid, and asking again changes nothing', function () {
    $reminder = billReminder($this->user);
    $id = $this->postJson('/api/v1/transactions', billExpense($this->account, ['description' => 'POS/WEB PMT MULTICHOICE']))->json('data.id');

    $this->postJson("/api/v1/transactions/{$id}/bill", ['reminderId' => $reminder->id])
        ->assertOk()
        ->assertJsonPath('data.reminderId', $reminder->id);
    $this->postJson("/api/v1/transactions/{$id}/bill", ['reminderId' => $reminder->id])->assertOk();

    expect($reminder->fresh()->is_completed)->toBeTrue()
        ->and($this->user->reminders()->count())->toBe(2);

    // Another expense for the same reminder is refused.
    $other = $this->postJson('/api/v1/transactions', billExpense($this->account))->json('data.id');
    $this->postJson("/api/v1/transactions/{$other}/bill", ['reminderId' => $reminder->id])
        ->assertStatus(409)
        ->assertJsonPath('data.id', $id);
});

test('only an expense pays a reminder, and only the user\'s own bills', function () {
    $reminder = billReminder($this->user);
    $theirs = billReminder(User::factory()->create());

    $this->postJson('/api/v1/transactions', billExpense($this->account, ['type' => 'income', 'reminderId' => $reminder->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reminderId' => 'A bill is paid with an expense.']);
    $this->postJson('/api/v1/transactions', billExpense($this->account, ['reminderId' => $theirs->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('reminderId');

    expect(Transaction::count())->toBe(0)
        ->and($reminder->fresh()->is_completed)->toBeFalse();
});

test('an edit cannot change which bill a transaction pays', function () {
    $reminder = billReminder($this->user);
    $id = $this->postJson('/api/v1/transactions', billExpense($this->account, ['reminderId' => $reminder->id]))->json('data.id');

    $this->putJson("/api/v1/transactions/{$id}", billExpense($this->account, ['reminderId' => billReminder($this->user)->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('reminderId');

    // A plain edit keeps the link.
    $this->putJson("/api/v1/transactions/{$id}", billExpense($this->account, ['amount' => 25000]))
        ->assertOk()
        ->assertJsonPath('data.reminderId', $reminder->id);
});

test('paying a schedule by hand moves it on, so the daily job does not record it too', function () {
    $schedule = billSchedule($this->user, $this->account);

    $this->postJson('/api/v1/transactions', billExpense($this->account, ['amount' => 4400, 'description' => 'Netflix', 'recurringTransactionId' => $schedule->id]))
        ->assertCreated()
        ->assertJsonPath('data.recurringTransactionId', $schedule->id)
        ->assertJsonPath('data.billDueDate', '2026-12-20');

    expect($schedule->fresh()->next_due_date->toDateString())->toBe('2027-01-20');

    $this->travelTo('2026-12-20 00:05:00');
    $this->artisan('transactions:process-recurring')->assertExitCode(0);

    expect(Transaction::count())->toBe(1);
});

test('a schedule cannot take a payment from before its due date came round', function () {
    // The job recorded 20 Dec and moved on; a payment on the 21st is that one again, not January's.
    $schedule = billSchedule($this->user, $this->account, ['next_due_date' => '2027-01-20']);

    $this->postJson('/api/v1/transactions', billExpense($this->account, ['amount' => 4400, 'description' => 'Netflix', 'date' => '2026-12-21', 'recurringTransactionId' => $schedule->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['recurringTransactionId' => "Netflix isn't due until 20 Jan 2027. Its earlier payment is already recorded."]);

    expect(Transaction::count())->toBe(0)
        ->and($schedule->fresh()->next_due_date->toDateString())->toBe('2027-01-20');
});

test('the daily job records each due date once and says which', function () {
    $schedule = billSchedule($this->user, $this->account, ['next_due_date' => '2026-12-18']);

    $this->artisan('transactions:process-recurring')->assertExitCode(0);

    $auto = Transaction::sole();
    expect($auto->recurring_transaction_id)->toBe($schedule->id)
        ->and($auto->bill_due_date->toDateString())->toBe('2026-12-18')
        ->and($auto->description)->toBe('Netflix (Auto)');

    // A due date someone already recorded is skipped; the schedule still moves on.
    $schedule->update(['next_due_date' => '2026-12-18']);
    $this->artisan('transactions:process-recurring')->assertExitCode(0);

    expect(Transaction::count())->toBe(1)
        ->and($schedule->fresh()->next_due_date->toDateString())->toBe('2027-01-18');
});

test('bill matches offer the bill a new expense may pay, and one already recorded', function () {
    $dstv = billReminder($this->user, ['title' => 'DSTV Premium']);
    $netflix = billSchedule($this->user, $this->account, ['next_due_date' => '2027-01-20']);
    Transaction::create([
        'user_id' => $this->user->id, 'account_id' => $this->account->id, 'type' => 'expense', 'amount' => 4400,
        'currency' => 'NGN', 'description' => 'Netflix (Auto)', 'transaction_date' => '2026-12-17', 'is_recurring' => true,
        'recurring_transaction_id' => $netflix->id, 'bill_due_date' => '2026-12-17',
    ]);

    // The bank's wording, the bill's amount, two days before it's due.
    $this->getJson('/api/v1/transactions/bill-matches?'.http_build_query(['type' => 'expense', 'amount' => 24500, 'date' => '2026-12-18', 'description' => 'POS/WEB PMT MULTICHOICE']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', ['kind' => 'reminder', 'id' => $dstv->id, 'title' => 'DSTV Premium', 'amount' => 24500, 'dueDate' => '2026-12-20', 'recordedAs' => null]);

    // Netflix typed by hand a day after the schedule recorded it.
    $this->getJson('/api/v1/transactions/bill-matches?'.http_build_query(['type' => 'expense', 'amount' => 4400, 'date' => '2026-12-18', 'description' => 'NETFLIX.COM']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kind', 'recurring')
        ->assertJsonPath('data.0.dueDate', '2026-12-17')
        ->assertJsonPath('data.0.recordedAs.description', 'Netflix (Auto)');

    // A different shop and amount: nothing.
    $this->getJson('/api/v1/transactions/bill-matches?'.http_build_query(['type' => 'expense', 'amount' => 3000, 'date' => '2026-12-18', 'description' => 'Shoprite Lekki']))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('a reminder lists the expenses that may already be its payment', function () {
    $reminder = billReminder($this->user);
    $make = fn (array $a) => Transaction::create([
        'user_id' => $this->user->id, 'account_id' => $this->account->id, 'type' => 'expense', 'currency' => 'NGN', ...$a,
    ]);
    $imported = $make(['amount' => 24500, 'description' => 'POS/WEB PMT MULTICHOICE', 'transaction_date' => '2026-12-21']);
    $make(['amount' => 24500, 'description' => 'Shoprite', 'transaction_date' => '2026-12-28']); // too far for amount alone
    $make(['amount' => 9000, 'description' => 'Fuel', 'transaction_date' => '2026-12-20']);
    $paid = $make(['amount' => 24500, 'description' => 'DSTV', 'transaction_date' => '2026-12-19']);
    $paid->forceFill(['reminder_id' => billReminder($this->user, ['due_date' => '2026-11-20'])->id])->save();

    $this->getJson("/api/v1/reminders/{$reminder->id}/matches")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $imported->id)
        ->assertJsonPath('data.0.account.name', $this->account->name);
});

test('deleting a bill keeps its payment', function () {
    $reminder = billReminder($this->user);
    $id = $this->postJson('/api/v1/transactions', billExpense($this->account, ['reminderId' => $reminder->id]))->json('data.id');

    $this->deleteJson("/api/v1/reminders/{$reminder->id}")->assertOk();

    expect(Transaction::find($id)->reminder_id)->toBeNull();
});

test('a statement row that is a bill payment already recorded is shown, skipped, and can be imported anyway', function () {
    Storage::fake('local');
    $schedule = billSchedule($this->user, $this->account, ['next_due_date' => '2026-12-17']);
    $this->artisan('transactions:process-recurring'); // "Netflix (Auto)", 18 Dec
    $elsewhere = Account::factory()->for($this->user)->create(['currency' => 'NGN']);

    $csv = fn () => UploadedFile::fake()->createWithContent('gtbank.csv', implode("\n", [
        'Date,Description,Amount',
        '2026-12-19,NETFLIX.COM LAGOS,-4400',
        '2026-12-19,Shoprite Lekki,-4500',
    ]));
    $upload = fn () => $this->post('/api/v1/statements', ['file' => $csv()], ['Accept' => 'application/json'])->json('data.statementId');

    $id = $upload();
    $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $this->account->id])
        ->assertOk()
        ->assertJsonPath('data.summary.valid', 1)
        ->assertJsonPath('data.summary.duplicates', 0)
        ->assertJsonPath('data.summary.billPayments', 1)
        ->assertJsonPath('data.rows.0.duplicate', true)
        ->assertJsonPath('data.rows.0.billPayment', ['description' => 'Netflix (Auto)', 'date' => '2026-12-18']);

    // Another account never had it recorded: nothing to skip there.
    $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $elsewhere->id])
        ->assertJsonPath('data.summary.billPayments', 0);

    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => $this->account->id])
        ->assertOk()
        ->assertJsonPath('data.imported', 1)
        ->assertJsonPath('data.skipped', 1)
        ->assertJsonPath('data.billPayments', 1);
    expect($this->account->transactions()->where('description', 'NETFLIX.COM LAGOS')->exists())->toBeFalse();

    $id = $upload();
    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => $this->account->id, 'importBillPayments' => true])
        ->assertOk()
        ->assertJsonPath('data.imported', 1); // Shoprite is a duplicate now
    expect($this->account->transactions()->where('description', 'NETFLIX.COM LAGOS')->exists())->toBeTrue()
        ->and($schedule->payments()->count())->toBe(1);
});
