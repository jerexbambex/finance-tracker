<?php

namespace App\Http\Controllers;

use App\Actions\Transactions\CreateTransfer;
use App\Models\Account;
use Illuminate\Http\Request;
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

    public function store(Request $request, CreateTransfer $creator)
    {
        $validated = $request->validate([
            'from_account_id' => 'required|exists:accounts,id|different:to_account_id',
            'to_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'nullable|string|max:255',
            'transfer_date' => 'required|date',
        ]);

        $creator->handle(
            $request->user(),
            Account::findOrFail($validated['from_account_id']),
            Account::findOrFail($validated['to_account_id']),
            $validated['amount'],
            $validated['transfer_date'],
            $validated['description'] ?? null,
        );

        // The dashboard's quick-transfer widget stays put; the full form
        // goes on to the accounts list as before.
        if ($request->input('return_to') === 'dashboard') {
            return redirect()->route('dashboard')->with('success', 'Transfer completed successfully');
        }

        return redirect()->route('accounts.index')->with('success', 'Transfer completed successfully');
    }
}
