<?php

namespace App\Http\Controllers\Api;

use App\Actions\Accounts\CreateAccount;
use App\Actions\Accounts\SetOpeningBalance;
use App\Http\Requests\Api\Accounts\SetOpeningBalanceRequest;
use App\Http\Requests\Api\Accounts\StoreAccountRequest;
use App\Http\Requests\Api\Accounts\UpdateAccountRequest;
use App\Http\Resources\Api\AccountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $accounts = $request->user()->accounts()
            ->withCount('transactions')
            ->when($request->boolean('activeOnly'), fn ($query) => $query->where('is_active', true))
            ->orderBy('created_at')
            ->get();

        return response()->apiSuccess(AccountResource::collection($accounts)->resolve($request));
    }

    public function store(StoreAccountRequest $request, CreateAccount $creator): JsonResponse
    {
        $account = $creator->handle($request->user(), $request->toAccountData());

        return response()->apiSuccess(AccountResource::make($account)->resolve($request), status: 201);
    }

    /** The account, with money in and out this month. */
    public function show(Request $request, string $account): JsonResponse
    {
        $account = $request->user()->accounts()->withCount('transactions')->findOrFail($account);

        return response()->apiSuccess([
            ...AccountResource::make($account)->resolve($request),
            'thisMonth' => $account->moneyInOut(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()),
            'openingBalance' => $account->openingBalance(),
        ]);
    }

    /** Sets where the account starts; the balance follows. 0 removes it. */
    public function openingBalance(SetOpeningBalanceRequest $request, string $account, SetOpeningBalance $setter): JsonResponse
    {
        $account = $request->user()->accounts()->findOrFail($account);
        $setter->handle($account, (float) $request->validated('amount'), $request->validated('date'));
        $account->refresh();

        return response()->apiSuccess([
            ...AccountResource::make($account)->resolve($request),
            'openingBalance' => $account->openingBalance(),
        ]);
    }

    public function update(UpdateAccountRequest $request, string $account): JsonResponse
    {
        $account = $request->user()->accounts()->findOrFail($account);
        $account->update($request->toAccountData());

        return response()->apiSuccess(AccountResource::make($account)->resolve($request));
    }

    /** Deletes the account and its transactions. */
    public function destroy(Request $request, string $account): JsonResponse
    {
        $request->user()->accounts()->findOrFail($account)->delete();

        return response()->apiSuccess(message: 'Account deleted.');
    }
}
