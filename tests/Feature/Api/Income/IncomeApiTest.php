<?php

use App\Ai\Agents\SpendingInsights as InsightsAgent;
use App\Jobs\GenerateAiInsights;
use App\Models\Account;
use App\Models\Category;
use App\Models\IncomeAnswer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Income\MoneyInSender;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-24 10:00:00');
    Storage::fake('local');
    $this->user = User::factory()->create(['base_currency' => 'NGN', 'timezone' => 'Africa/Lagos']);
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN', 'balance' => 0]);
    Sanctum::actingAs($this->user);
});

function creditsStatement(array $extra = []): string
{
    $file = UploadedFile::fake()->createWithContent('gtbank.csv', implode("\n", [
        'Date,Description,Amount',
        '2026-12-01,ACME LTD SALARY DEC,2000000',
        '2026-12-03,NIP/OPAY/ADA OKAFOR/0012,300000',
        '2026-12-05,NIP/OPAY/ADA OKAFOR/0077,200000',
        '2026-12-06,TRF FROM GTBANK 000123,50000',
        '2026-12-07,Shoprite Lekki,-4500',
        '2026-12-08,POS REFUND Shoprite,1000',
        ...$extra,
    ]));

    return test()->post('/api/v1/statements', ['file' => $file], ['Accept' => 'application/json'])->assertCreated()->json('data.statementId');
}

function moneyIn(User $user, Account $account, array $attributes = []): Transaction
{
    return Transaction::factory()->create($attributes + [
        'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => null, 'type' => 'income',
        'amount' => 1000, 'currency' => 'NGN', 'description' => 'NIP/ADA OKAFOR', 'transaction_date' => '2026-12-10',
    ]);
}

test('until the month ends the basis is the declared income, then what was confirmed', function () {
    $this->putJson('/api/v1/income', ['amount' => 2000000])->assertOk()
        ->assertJsonPath('data.declared', 2000000)
        ->assertJsonPath('data.currency', 'NGN');
    moneyIn($this->user, $this->account, ['amount' => 1800000]);
    moneyIn($this->user, $this->account, ['amount' => 1700000, 'transaction_date' => '2026-11-30']);

    $this->getJson('/api/v1/income')->assertOk()
        ->assertJsonPath('data.month', '2026-12')
        ->assertJsonPath('data.confirmed', 1800000)
        ->assertJsonPath('data.basis', ['amount' => 2000000, 'source' => 'declared']);
    $this->getJson('/api/v1/income?month=2026-11')->assertOk()
        ->assertJsonPath('data.basis', ['amount' => 1700000, 'source' => 'confirmed']);

    // December over: what came in.
    $this->travelTo('2027-01-01 00:30:00');
    $this->getJson('/api/v1/income?month=2026-12')->assertJsonPath('data.basis', ['amount' => 1800000, 'source' => 'confirmed']);
});

test('the month ends in the user’s timezone', function () {
    $this->putJson('/api/v1/income', ['amount' => 2000000])->assertOk();
    // Already January in Lagos.
    $this->travelTo('2026-12-31 23:30:00');
    $this->getJson('/api/v1/income')->assertJsonPath('data.month', '2027-01');
    $this->getJson('/api/v1/income?month=2026-12')->assertJsonPath('data.basis.source', 'confirmed');
});

test('an account balance never counts, and nothing declared falls back to what was confirmed', function () {
    $this->account->update(['balance' => 900000]);

    $this->getJson('/api/v1/income')->assertOk()
        ->assertJsonPath('data.declared', null)
        ->assertJsonPath('data.basis', ['amount' => 0, 'source' => 'confirmed']);
    $this->putJson('/api/v1/income', ['amount' => 5])->assertOk();
    $this->putJson('/api/v1/income', ['amount' => null])->assertOk()->assertJsonPath('data.declared', null);
    $this->putJson('/api/v1/income', [])->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->getJson('/api/v1/income?month=december')->assertUnprocessable();
});

test('the first onboarding answer is the declared income, and does not overwrite a later one', function () {
    $answers = ['status' => 'completed', 'currency' => 'NGN', 'monthlyIncome' => 450000];
    $this->putJson('/api/v1/onboarding/answers', $answers)->assertOk();
    $this->getJson('/api/v1/income')->assertJsonPath('data.declared', 450000);

    $this->putJson('/api/v1/income', ['amount' => 600000])->assertOk();
    $this->putJson('/api/v1/onboarding/answers', $answers)->assertOk();
    $this->getJson('/api/v1/income')->assertJsonPath('data.declared', 600000);
});

test('the preview asks about money in by sender, largest first, and guesses without applying it', function () {
    $id = creditsStatement();
    $response = $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $this->account->id, 'confirmIncome' => true])->assertOk();

    expect($response->json('data.moneyIn'))->toHaveCount(3)
        ->and($response->json('data.moneyIn.0'))->toMatchArray(['key' => 'acme ltd salary', 'answer' => null, 'suggestion' => 'income'])
        ->and($response->json('data.moneyIn.1'))->toMatchArray(['key' => 'ada okafor', 'count' => 2, 'total' => 500000, 'lines' => [3, 4], 'answer' => null])
        // Names nobody: asked about on its own.
        ->and($response->json('data.moneyIn.2.key'))->toBe('line:5')
        ->and($response->json('data.rows.0'))->toMatchArray(['type' => 'neutral', 'neutralKind' => 'unconfirmed'])
        ->and($response->json('data.rows.5.type'))->toBe('refund');
});

test('money in counts as income only once confirmed, and the answer is remembered', function () {
    $id = creditsStatement();
    $this->postJson("/api/v1/statements/{$id}/import", [
        'accountId' => $this->account->id,
        'confirmIncome' => true,
        'moneyIn' => [['key' => 'acme ltd salary', 'answer' => 'income'], ['key' => 'ada okafor', 'answer' => 'held'], ['key' => 'line:99', 'answer' => 'loan']],
    ])->assertOk()->assertJsonPath('data.imported', 6)->assertJsonPath('data.unconfirmed', 1);

    // All of it is in the account; only the salary is income.
    expect((float) $this->account->fresh()->balance)->toBe(2546500.0);
    $this->getJson('/api/v1/income')
        ->assertJsonPath('data.confirmed', 2000000)
        ->assertJsonPath('data.unconfirmed', ['count' => 1, 'total' => 50000]);
    $this->getJson('/api/v1/dashboard')
        ->assertJsonPath('data.income.current.NGN', 2000000)
        ->assertJsonPath('data.expenses.current.NGN', 3500)
        ->assertJsonPath('data.incomeBasis.basis.amount', 2000000);
    expect(IncomeAnswer::where('user_id', $this->user->id)->orderBy('sender')->pluck('answer', 'sender')->all())
        ->toBe(['acme ltd salary' => 'income', 'ada okafor' => 'held']);

    // The next statement: the same rows are duplicates, and Ada's new money is known.
    $id = creditsStatement(['2026-12-20,NIP/OPAY/ADA OKAFOR/0099,70000']);
    $preview = $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $this->account->id, 'confirmIncome' => true])->assertOk();
    expect($preview->json('data.summary.duplicates'))->toBe(6)
        ->and($preview->json('data.moneyIn'))->toHaveCount(1)
        ->and($preview->json('data.moneyIn.0'))->toMatchArray(['key' => 'ada okafor', 'answer' => 'held', 'source' => 'remembered', 'total' => 70000]);
});

test('a client that does not ask imports credits as income, as before', function () {
    $id = creditsStatement();
    $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $this->account->id])
        ->assertJsonPath('data.moneyIn', null)->assertJsonPath('data.rows.1.type', 'income');
    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => $this->account->id])->assertOk()->assertJsonPath('data.unconfirmed', 0);

    expect($this->account->transactions()->where('type', 'income')->count())->toBe(4)
        ->and(IncomeAnswer::count())->toBe(0);
});

test('an answer that does not exist is refused', function () {
    $id = creditsStatement();
    $this->postJson("/api/v1/statements/{$id}/import", [
        'accountId' => $this->account->id, 'confirmIncome' => true, 'moneyIn' => [['key' => 'ada okafor', 'answer' => 'unconfirmed']],
    ])->assertUnprocessable();
    expect($this->account->transactions()->count())->toBe(0);
});

test('recorded money in can be confirmed or put right without moving the balance', function () {
    $category = Category::factory()->create(['user_id' => $this->user->id, 'type' => 'income']);
    $waiting = moneyIn($this->user, $this->account, ['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => 'unconfirmed', 'description' => 'NIP/BIG CLIENT', 'amount' => 500]);
    $counted = moneyIn($this->user, $this->account, ['category_id' => $category->id]);
    $expense = moneyIn($this->user, $this->account, ['type' => 'expense']);
    $theirs = moneyIn($other = User::factory()->create(), Account::factory()->for($other)->create(['currency' => 'NGN']));
    $balance = $this->account->fresh()->balance;

    $this->postJson('/api/v1/income/confirm', ['answers' => [
        ['id' => $waiting->id, 'answer' => 'income'],
        ['id' => $counted->id, 'answer' => 'loan'],
        ['id' => $expense->id, 'answer' => 'held'],
        ['id' => $theirs->id, 'answer' => 'held'],
    ]])->assertOk()->assertJsonPath('data', ['updated' => 2, 'skipped' => 2]);

    expect($waiting->fresh()->only(['type', 'transfer_direction', 'neutral_kind']))->toBe(['type' => 'income', 'transfer_direction' => null, 'neutral_kind' => null])
        ->and($counted->fresh()->only(['type', 'transfer_direction', 'neutral_kind', 'category_id']))->toBe(['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => 'loan', 'category_id' => null])
        ->and($expense->fresh()->type)->toBe('expense')
        ->and($theirs->fresh()->type)->toBe('income')
        ->and($this->account->fresh()->balance)->toBe($balance)
        ->and(IncomeAnswer::where('user_id', $this->user->id)->count())->toBe(2);
});

test('an id is the same transaction in upper or lower case', function () {
    $waiting = moneyIn($this->user, $this->account, ['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => 'unconfirmed']);
    $id = strtoupper($waiting->id);

    $this->postJson('/api/v1/income/confirm', ['answers' => [['id' => $id, 'answer' => 'income'], ['id' => $waiting->id, 'answer' => 'loan']]])
        ->assertUnprocessable();
    $this->postJson('/api/v1/income/confirm', ['answers' => [['id' => $id, 'answer' => 'income']]])
        ->assertOk()->assertJsonPath('data', ['updated' => 1, 'skipped' => 0]);

    expect($waiting->fresh()->type)->toBe('income');
});

test('money passed on is neutral out: it leaves the account without being spending', function () {
    $body = ['accountId' => $this->account->id, 'type' => 'neutral', 'amount' => 300, 'description' => 'Sent Ada’s money on', 'date' => '2026-12-11'];
    $this->postJson('/api/v1/transactions', $body)->assertUnprocessable()->assertJsonValidationErrors('transferDirection');
    $this->postJson('/api/v1/transactions', $body + ['transferDirection' => 'out'])->assertUnprocessable()->assertJsonValidationErrors('neutralKind');
    $this->postJson('/api/v1/transactions', ['type' => 'expense'] + $body + ['neutralKind' => 'held'])->assertUnprocessable()->assertJsonValidationErrors('neutralKind');
    $this->postJson('/api/v1/transactions', $body + ['transferDirection' => 'in', 'neutralKind' => 'unconfirmed'])->assertUnprocessable();

    $category = Category::factory()->create(['user_id' => $this->user->id, 'type' => 'expense']);
    $id = $this->postJson('/api/v1/transactions', $body + ['transferDirection' => 'out', 'neutralKind' => 'held', 'categoryId' => $category->id])
        ->assertCreated()->assertJsonPath('data.neutralKind', 'held')->assertJsonPath('data.categoryId', null)->json('data.id');

    expect((float) $this->account->fresh()->balance)->toBe(-300.0);
    expect($this->getJson('/api/v1/dashboard')->json('data.expenses.current'))->toBe([]);
    $this->getJson('/api/v1/transactions?type=neutral&neutralKind=held')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/transactions?neutralKind=loan')->assertJsonCount(0, 'data');

    // An edit that leaves them out keeps them; saying it's spending drops them.
    $this->putJson("/api/v1/transactions/{$id}", ['amount' => 200] + $body)->assertOk()->assertJsonPath('data.transferDirection', 'out')->assertJsonPath('data.neutralKind', 'held');
    $this->putJson("/api/v1/transactions/{$id}", ['type' => 'expense'] + $body)->assertOk()->assertJsonPath('data.transferDirection', null)->assertJsonPath('data.neutralKind', null);
    expect((float) $this->account->fresh()->balance)->toBe(-300.0);
});

test('the database sums and the balance agree on neutral money', function () {
    moneyIn($this->user, $this->account, ['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => 'held', 'amount' => 500]);
    moneyIn($this->user, $this->account, ['type' => 'neutral', 'transfer_direction' => 'out', 'neutral_kind' => 'held', 'amount' => 200]);
    $sums = DB::table('transactions')->selectRaw(
        'SUM(CASE WHEN '.Transaction::SQL_MONEY_IN.' THEN amount ELSE 0 END) as i, SUM(CASE WHEN '.Transaction::SQL_MONEY_OUT.' THEN amount ELSE 0 END) as o'
    )->first();

    expect([(int) $sums->i, (int) $sums->o])->toBe([50000, 20000])
        ->and((float) $this->account->fresh()->balance)->toBe(300.0);
});

test('the AI analysis gets shares of the income, and is told what is not confirmed', function () {
    $this->putJson('/api/v1/income', ['amount' => 2000000])->assertOk();
    $savings = Category::factory()->create(['user_id' => $this->user->id, 'type' => 'expense', 'name' => 'My savings']);
    moneyIn($this->user, $this->account, ['type' => 'expense', 'amount' => 200000, 'category_id' => $savings->id]);
    moneyIn($this->user, $this->account, ['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => 'unconfirmed', 'amount' => 500000]);
    InsightsAgent::fake(['Fine.']);

    (new GenerateAiInsights($this->user->fresh()))->handle();

    InsightsAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'My savings: NGN 200,000.00 (10% of income)')
        && str_contains($prompt->prompt, 'not confirmed as income (may not be theirs): NGN 500,000.00')
        && str_contains($prompt->prompt, 'Income received so far: NGN 0.00'));
});

test('on the web a neutral transaction can be edited as it is, or said to be income', function () {
    $this->actingAs($this->user, 'web');
    $transaction = moneyIn($this->user, $this->account, ['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => 'unconfirmed']);
    $body = ['account_id' => $this->account->id, 'amount' => 1000, 'description' => 'Renamed', 'transaction_date' => '2026-12-10'];

    $this->put("/transactions/{$transaction->id}", $body + ['type' => 'neutral'])->assertRedirect(route('transactions.index'))->assertSessionHasNoErrors();
    expect($transaction->fresh()->only(['description', 'neutral_kind', 'transfer_direction']))->toBe(['description' => 'Renamed', 'neutral_kind' => 'unconfirmed', 'transfer_direction' => 'in']);
    $this->put("/transactions/{$transaction->id}", $body + ['type' => 'income'])->assertSessionHasNoErrors();
    expect($transaction->fresh()->type)->toBe('income');
    $this->put("/transactions/{$transaction->id}", $body + ['type' => 'neutral'])->assertSessionHasErrors('type');
});

test('a sender is what is left of the description without references, banks and jargon', function (string $description, ?string $key) {
    expect(MoneyInSender::key($description))->toBe($key);
})->with([
    ['NIP/OPAY/ADA OKAFOR/TRF 001283', 'ada okafor'],
    ['Transfer from Ada Okafor', 'ada okafor'],
    ['TRF FROM GTBANK 000123', null],
    ['ACME LTD SALARY NOV 2026', 'acme ltd salary'],
]);

test('income needs a signed-in user', function () {
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/income')->assertUnauthorized();
});
