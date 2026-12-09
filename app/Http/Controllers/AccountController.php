<?php

namespace App\Http\Controllers;

use App\Actions\Accounts\CreateAccount;
use App\Actions\Accounts\SetOpeningBalance;
use App\Currency;
use App\Http\Requests\Api\Accounts\SetOpeningBalanceRequest;
use App\Models\Account;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AccountController extends Controller
{
    use AuthorizesRequests;

    public function index()
    {
        $accounts = auth()->user()->accounts()->withCount('transactions')->get();

        return Inertia::render('accounts/Index', [
            'accounts' => $accounts,
            'currencies' => collect(Currency::cases())->map(fn ($currency) => [
                'value' => $currency->value,
                'label' => $currency->label(),
                'symbol' => $currency->symbol(),
            ]),
        ]);
    }

    public function create()
    {
        return Inertia::render('accounts/Create', [
            'defaultCurrency' => auth()->user()->base_currency ?: 'USD',
            'currencies' => collect(Currency::cases())->map(fn ($currency) => [
                'value' => $currency->value,
                'label' => $currency->label(),
                'symbol' => $currency->symbol(),
            ]),
        ]);
    }

    public function store(Request $request, CreateAccount $creator)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:checking,savings,credit_card,investment,cash',
            // Below zero for an overdraft, or what is owed on a card.
            'balance' => 'required|numeric|decimal:0,2|between:-'.SetOpeningBalanceRequest::MAX.','.SetOpeningBalanceRequest::MAX,
            'currency' => 'required|string|size:3',
            'description' => 'nullable|string',
        ]);

        $creator->handle($request->user(), $validated);

        return redirect()->route('accounts.index');
    }

    public function show(Account $account)
    {
        $this->authorize('view', $account);

        // Only the latest page is shown here; "See all" goes to the filtered
        // transactions list. Loading every row made big accounts slow.
        $account->load(['transactions' => function ($query) {
            $query->with('category')
                ->latest('transaction_date')
                ->latest('created_at')
                ->limit(20);
        }]);
        $account->loadCount('transactions');

        $month = $account->moneyInOut(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());

        return Inertia::render('accounts/Show', [
            'account' => $account,
            'monthStats' => [...$month, 'label' => now()->format('F Y')],
        ]);
    }

    public function edit(Account $account)
    {
        $this->authorize('update', $account);

        return Inertia::render('accounts/Edit', [
            'account' => $account,
            'openingBalance' => $account->openingBalance(),
            // The opening balance can't come after it; the form defaults to the day before.
            'firstTransactionDate' => $account->firstTransactionDate(),
            'currencies' => collect(Currency::cases())->map(fn ($currency) => [
                'value' => $currency->value,
                'label' => $currency->label(),
                'symbol' => $currency->symbol(),
            ]),
        ]);
    }

    public function update(Request $request, Account $account)
    {
        $this->authorize('update', $account);

        // balance is intentionally NOT editable — it is derived from the transaction
        // ledger by TransactionObserver. To correct it, add/adjust transactions.
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:checking,savings,credit_card,investment,cash',
            'currency' => 'string|size:3',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $account->update($validated);

        return redirect()->route('accounts.index');
    }

    /**
     * Where the account starts. The balance follows from it and the
     * transactions; the generic transaction edit refuses opening balances.
     */
    public function openingBalance(Request $request, Account $account, SetOpeningBalance $setter)
    {
        $this->authorize('update', $account);

        $validated = $request->validate(SetOpeningBalanceRequest::fields());

        $opening = $setter->handle($account, (float) $validated['amount'], $validated['date']);

        return back()->with('success', $opening === null ? 'Opening balance removed.' : 'Opening balance updated.');
    }

    public function destroy(Account $account)
    {
        $this->authorize('delete', $account);

        $account->delete();

        return redirect()->route('accounts.index');
    }
}
