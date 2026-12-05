<?php

namespace App\Http\Controllers;

use App\Currency;
use App\Models\Account;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:checking,savings,credit_card,investment,cash',
            'balance' => 'required|numeric|min:0',
            'currency' => 'required|string|size:3',
            'description' => 'nullable|string',
        ]);

        $openingBalance = (float) $validated['balance'];
        // Start at zero; the opening-balance transaction (below) populates it via the
        // observer, so the ledger reconstructs from transactions for account #1 onward.
        $validated['balance'] = 0;

        DB::transaction(function () use ($validated, $openingBalance) {
            $account = auth()->user()->accounts()->create($validated);

            if ($openingBalance > 0) {
                $account->transactions()->create([
                    'user_id' => auth()->id(),
                    'type' => 'opening',
                    'amount' => $openingBalance,
                    'currency' => $account->currency,
                    'description' => 'Opening balance',
                    'transaction_date' => now(),
                ]);
            }
        });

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

        // Money in/out this month, signed the same way the balance is:
        // incoming transfer legs count as in, outgoing legs as out.
        $month = $account->transactions()
            ->whereBetween('transaction_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->selectRaw("
                SUM(CASE WHEN type IN ('income', 'opening') OR (type = 'transfer' AND transfer_direction = 'in') THEN amount ELSE 0 END) as money_in,
                SUM(CASE WHEN type = 'expense' OR (type = 'transfer' AND (transfer_direction IS NULL OR transfer_direction <> 'in')) THEN amount ELSE 0 END) as money_out
            ")
            ->first();

        return Inertia::render('accounts/Show', [
            'account' => $account,
            'monthStats' => [
                'in' => ((int) ($month->money_in ?? 0)) / 100,
                'out' => ((int) ($month->money_out ?? 0)) / 100,
                'label' => now()->format('F Y'),
            ],
        ]);
    }

    public function edit(Account $account)
    {
        $this->authorize('update', $account);

        return Inertia::render('accounts/Edit', [
            'account' => $account,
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

    public function destroy(Account $account)
    {
        $this->authorize('delete', $account);

        $account->delete();

        return redirect()->route('accounts.index');
    }
}
