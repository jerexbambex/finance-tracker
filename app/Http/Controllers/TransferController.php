<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class TransferController extends Controller
{
    public function create()
    {
        $accounts = auth()->user()->accounts()->where('is_active', true)->get();

        return Inertia::render('transfers/Create', [
            'accounts' => $accounts,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'from_account_id' => 'required|exists:accounts,id|different:to_account_id',
            'to_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'nullable|string|max:255',
            'transfer_date' => 'required|date',
        ]);

        $fromAccount = Account::findOrFail($validated['from_account_id']);
        $toAccount = Account::findOrFail($validated['to_account_id']);

        // Verify user owns both accounts
        if ($fromAccount->user_id !== auth()->id() || $toAccount->user_id !== auth()->id()) {
            abort(403);
        }

        // Cross-currency transfers need an FX rate, which we don't model yet.
        // Moving equal nominal amounts between different currencies would corrupt
        // both balances, so block it with a clear error.
        if ($fromAccount->currency !== $toAccount->currency) {
            return back()->withErrors([
                'to_account_id' => "Both accounts must use the same currency ({$fromAccount->currency} → {$toAccount->currency} is not supported).",
            ]);
        }

        DB::transaction(function () use ($validated, $fromAccount, $toAccount) {
            $groupId = (string) Str::uuid();

            // Observer applies balance effects from transfer_direction:
            // 'out' decrements the source, 'in' increments the destination.
            Transaction::create([
                'user_id' => auth()->id(),
                'account_id' => $fromAccount->id,
                'type' => 'transfer',
                'transfer_group_id' => $groupId,
                'transfer_direction' => 'out',
                'amount' => $validated['amount'],
                'currency' => $fromAccount->currency,
                'description' => $validated['description'] ?? "Transfer to {$toAccount->name}",
                'transaction_date' => $validated['transfer_date'],
            ]);

            Transaction::create([
                'user_id' => auth()->id(),
                'account_id' => $toAccount->id,
                'type' => 'transfer',
                'transfer_group_id' => $groupId,
                'transfer_direction' => 'in',
                'amount' => $validated['amount'],
                'currency' => $toAccount->currency,
                'description' => $validated['description'] ?? "Transfer from {$fromAccount->name}",
                'transaction_date' => $validated['transfer_date'],
            ]);
        });

        // The dashboard's quick-transfer widget stays put; the full form
        // goes on to the accounts list as before.
        if ($request->input('return_to') === 'dashboard') {
            return redirect()->route('dashboard')->with('success', 'Transfer completed successfully');
        }

        return redirect()->route('accounts.index')->with('success', 'Transfer completed successfully');
    }
}
