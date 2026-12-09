<?php

/*
 * Balance writes lock the account row (SELECT … FOR UPDATE) before reading
 * it, so two statement imports, or an import and an opening balance change,
 * can't both read the account and then both book the same thing.
 *
 * SQLite has no row locks and the Feature suite wraps every test in one
 * transaction, so this runs only against MySQL, with committed rows, a
 * second session standing in for the other request, and the code under
 * test in its own process:
 *
 *   DB_CONNECTION=mysql DB_DATABASE=<throwaway database> php artisan test tests/Integration
 *
 * It migrates that database from scratch: never point it at real data.
 *
 * Holding the lock alone isn't enough to tell: inserting a transaction
 * checks its account's foreign key, which waits for the lock anyway. What
 * the lock adds is that the reads (duplicates, the existing opening
 * balance) happen after the other session's work is committed. So the
 * other session writes the same thing first, and the test checks it isn't
 * written twice.
 */

use App\Actions\Accounts\SetOpeningBalance;
use App\Actions\Transactions\SaveTransaction;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Statements\StatementImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Row locks need MySQL.');
    }
    // Committed, unlike RefreshDatabase's one transaction per test, so every session sees the rows.
    $this->artisan('migrate:fresh')->assertSuccessful();

    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'CAD', 'balance' => 0]);

    config(['database.connections.mysql_other' => config('database.connections.mysql')]);
    $this->other = DB::connection('mysql_other');
});

afterEach(function () {
    if (isset($this->other)) {
        if ($this->other->transactionLevel() > 0) {
            $this->other->rollBack();
        }
        DB::purge('mysql_other');
    }
});

/** The other session: locks the account and books a row, without committing yet. */
function otherSessionBooks(array $row): void
{
    $other = test()->other;
    $other->beginTransaction();
    $other->table('accounts')->where('id', test()->account->id)->lockForUpdate()->first();
    $other->table('transactions')->insert([
        'id' => (string) Str::uuid7(),
        'user_id' => test()->user->id,
        'account_id' => test()->account->id,
        'currency' => 'CAD',
        'is_recurring' => false,
        'created_at' => now(),
        'updated_at' => now(),
        ...$row,
    ]);
}

/** Runs PHP in a fresh app process, as a second request would, and waits until it is blocked on a lock. */
function startBlocked(string $code): Process
{
    $process = new Process(['php', 'artisan', 'tinker', '--execute', $code], base_path(), [
        'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => config('database.connections.mysql.database'),
    ]);
    $process->start();

    // The other session is done with its statements, so a write or locking
    // read still running is the process, held up by the lock (with it: at
    // the locking read; without it: at its first insert). Its quick plain
    // reads don't count, or the test could go on before it reaches the lock.
    $waiting = fn () => collect(DB::select('SHOW FULL PROCESSLIST'))
        ->contains(fn ($p) => preg_match('/(for update|^insert into `transactions`)/i', (string) $p->Info) === 1);

    $deadline = microtime(true) + 15;
    while (! $waiting()) {
        if (! $process->isRunning() || microtime(true) > $deadline) {
            throw new RuntimeException('Never waited for the lock: '.$process->getOutput().$process->getErrorOutput());
        }
        usleep(50_000);
    }

    return $process;
}

test('an import made while another holds the account sees what that one booked', function () {
    $csv = tempnam(sys_get_temp_dir(), 'lock').'.csv';
    file_put_contents($csv, "Date,Description,Amount\n2026-11-02,Coffee,-4.50\n");

    otherSessionBooks(['type' => 'expense', 'amount' => 450, 'description' => 'Coffee', 'transaction_date' => '2026-11-02']);
    $import = startBlocked(sprintf(
        'echo json_encode(app(%s::class)->import(%s::find(%s), new %s(%s, "bank.csv", null, null, true), %s::find(%s), []));',
        StatementImport::class,
        User::class, var_export($this->user->id, true),
        UploadedFile::class, var_export($csv, true),
        Account::class, var_export($this->account->id, true),
    ));

    $this->other->commit();
    $import->wait();
    @unlink($csv);

    expect($import->isSuccessful())->toBeTrue($import->getErrorOutput())
        ->and(json_decode(trim($import->getOutput()), true))->toMatchArray(['imported' => 0, 'skipped' => 1])
        ->and(Transaction::where('account_id', $this->account->id)->where('description', 'Coffee')->count())->toBe(1);
});

test('an opening balance set while another holds the account changes that one\'s, not a second', function () {
    otherSessionBooks(['type' => 'opening', 'amount' => 5000, 'description' => 'Opening balance', 'transaction_date' => '2026-10-01']);
    $set = startBlocked(sprintf(
        'app(%s::class)->handle(%s::find(%s), 100, "2026-10-31");',
        SetOpeningBalance::class,
        Account::class, var_export($this->account->id, true),
    ));

    $this->other->commit();
    $set->wait();

    expect($set->isSuccessful())->toBeTrue($set->getErrorOutput())
        ->and(Transaction::where('account_id', $this->account->id)->where('type', 'opening')->pluck('amount')->all())->toEqual([100.0]);
});

test('two refunds of one purchase saved at once can\'t give back more than it cost', function () {
    $purchase = Transaction::create([
        'user_id' => $this->user->id, 'account_id' => $this->account->id, 'type' => 'expense',
        'amount' => 100, 'currency' => 'CAD', 'description' => 'Shoes', 'transaction_date' => '2026-11-10',
    ]);

    // The other request: holds the purchase and books a 70 refund of it.
    $this->other->beginTransaction();
    $this->other->table('transactions')->where('id', $purchase->id)->lockForUpdate()->first();
    $this->other->table('transactions')->insert([
        'id' => (string) Str::uuid7(), 'user_id' => $this->user->id, 'account_id' => $this->account->id,
        'type' => 'refund', 'amount' => 7000, 'currency' => 'CAD', 'description' => 'Part refund',
        'transaction_date' => '2026-11-20', 'refund_of_id' => $purchase->id, 'is_recurring' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $refund = startBlocked(sprintf(
        'app(%s::class)->handle(%s::find(%s), ["account_id" => %s, "type" => "refund", "amount" => 40, "description" => "Rest", "transaction_date" => "2026-11-21", "refund_of_id" => %s]);',
        SaveTransaction::class,
        User::class, var_export($this->user->id, true),
        var_export($this->account->id, true),
        var_export($purchase->id, true),
    ));

    $this->other->commit();
    $refund->wait();

    // Only 30 was left once the other refund was in: this one is refused.
    expect($refund->isSuccessful())->toBeFalse()
        ->and($refund->getErrorOutput().$refund->getOutput())->toContain('left to refund')
        ->and((int) Transaction::where('refund_of_id', $purchase->id)->sum('amount'))->toBe(7000);
});

/** A committed purchase, a committed refund of it, and the other session booking a second refund under the purchase's lock. */
function purchaseWithRacingRefund(int $firstRefundCents, int $otherRefundCents): array
{
    $purchase = Transaction::create([
        'user_id' => test()->user->id, 'account_id' => test()->account->id, 'type' => 'expense',
        'amount' => 100, 'currency' => 'CAD', 'description' => 'Shoes', 'transaction_date' => '2026-11-10',
    ]);
    $first = Transaction::create([
        'user_id' => test()->user->id, 'account_id' => test()->account->id, 'type' => 'refund', 'refund_of_id' => $purchase->id,
        'amount' => $firstRefundCents / 100, 'currency' => 'CAD', 'description' => 'First', 'transaction_date' => '2026-11-20',
    ]);

    test()->other->beginTransaction();
    test()->other->table('transactions')->where('id', $purchase->id)->lockForUpdate()->first();
    test()->other->table('transactions')->insert([
        'id' => (string) Str::uuid7(), 'user_id' => test()->user->id, 'account_id' => test()->account->id,
        'type' => 'refund', 'amount' => $otherRefundCents, 'currency' => 'CAD', 'description' => 'Second',
        'transaction_date' => '2026-11-21', 'refund_of_id' => $purchase->id, 'is_recurring' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$purchase, $first];
}

test('editing a refund up while another refund of the purchase commits can\'t over-refund', function () {
    [$purchase, $first] = purchaseWithRacingRefund(5000, 5000);

    $edit = startBlocked(sprintf(
        'app(%s::class)->handle(%s::find(%s), ["account_id" => %s, "type" => "refund", "amount" => 100, "description" => "First", "transaction_date" => "2026-11-20"], %s::find(%s));',
        SaveTransaction::class, User::class, var_export($this->user->id, true), var_export($this->account->id, true),
        Transaction::class, var_export($first->id, true),
    ));
    $this->other->commit();
    $edit->wait();

    expect($edit->isSuccessful())->toBeFalse()
        ->and((int) Transaction::where('refund_of_id', $purchase->id)->sum('amount'))->toBe(10000);
});

test('making a purchase cheaper while a refund of it commits can\'t leave it over-refunded', function () {
    [$purchase] = purchaseWithRacingRefund(5000, 5000);

    $edit = startBlocked(sprintf(
        'app(%s::class)->handle(%s::find(%s), ["account_id" => %s, "type" => "expense", "amount" => 60, "description" => "Shoes", "transaction_date" => "2026-11-10"], %s::find(%s));',
        SaveTransaction::class, User::class, var_export($this->user->id, true), var_export($this->account->id, true),
        Transaction::class, var_export($purchase->id, true),
    ));
    $this->other->commit();
    $edit->wait();

    expect($edit->isSuccessful())->toBeFalse()
        ->and(Transaction::find($purchase->id)->amount)->toEqual(100.0);
});
