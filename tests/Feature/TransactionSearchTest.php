<?php

use App\Models\Account;
use App\Models\Transaction;

/** Marks a user's history as long, as if they had Transaction::SEARCH_INDEX_FROM transactions. */
function withLongHistory(string $userId): string
{
    $histories = new ReflectionProperty(Transaction::class, 'longHistories');
    $histories->setValue(null, [...$histories->getValue(), $userId => [true, time() + 600]]);

    return $userId;
}

function searchTxn(Account $account, string $description): void
{
    Transaction::factory()->create([
        'account_id' => $account->id,
        'user_id' => $account->user_id,
        'description' => $description,
        'transaction_date' => now()->toDateString(),
    ]);
}

test('on MySQL, a long history searches the full-text index for indexed words and LIKE for the rest', function () {
    // Only builds the SQL: nothing is sent to a MySQL server.
    $query = Transaction::on('mysql')->searchDescription('  IO Transfer-to credit_card  ', withLongHistory('user-1'))->getQuery();

    expect($query->toSql())
        ->toContain('match (`transactions`.`description`) against (? in boolean mode)')
        ->toContain("transactions.description LIKE ? ESCAPE '!'")
        ->and($query->getBindings())->toBe(['+transfer* +credit_card*', '%io%', '%to%']);
});

test('on MySQL, a search of only short words or stopwords falls back to LIKE', function () {
    $query = Transaction::on('mysql')->searchDescription('to 50%', withLongHistory('user-2'))->getQuery();

    expect($query->toSql())->not->toContain('match')
        ->and($query->getBindings())->toBe(['%to 50!%%']);
});

test('an empty search adds no condition', function () {
    expect(Transaction::on('mysql')->searchDescription('   ', withLongHistory('user-3'))->getQuery()->wheres)->toBe([]);
});

test('a short history searches with LIKE, even on MySQL', function () {
    $account = Account::factory()->create();
    searchTxn($account, 'Coffee');

    expect(Transaction::hasLongHistory($account->user_id))->toBeFalse();

    $query = Transaction::on('mysql')->searchDescription('coffee shop', $account->user_id)->getQuery();
    expect($query->toSql())->not->toContain('match')
        ->and($query->getBindings())->toBe(['%coffee shop%']);
});

test('elsewhere, search matches part of the description', function () {
    $account = Account::factory()->create();
    searchTxn($account, 'Coffee at the corner');
    searchTxn($account, 'Rent 100% paid');
    searchTxn($account, 'Groceries');

    $find = fn (string $term) => Transaction::searchDescription($term, $account->user_id)->pluck('description')->all();

    expect($find('coffee'))->toBe(['Coffee at the corner'])
        ->and($find('100%'))->toBe(['Rent 100% paid'])
        // % is literal, not a wildcard.
        ->and($find('%'))->toBe(['Rent 100% paid']);
});
