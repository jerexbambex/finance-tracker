<?php

namespace App\Http\Controllers\Api;

use App\Actions\Transactions\CreateTransfer;
use App\Http\Requests\Api\Transfers\StoreTransferRequest;
use App\Http\Resources\Api\TransactionResource;
use Illuminate\Http\JsonResponse;

class TransferController extends ApiController
{
    /** Moves money between two of the user's accounts; answers with both legs, out first. */
    public function store(StoreTransferRequest $request, CreateTransfer $creator): JsonResponse
    {
        $user = $request->user();

        $groupId = $creator->handle(
            $user,
            $user->accounts()->findOrFail($request->validated('fromAccountId')),
            $user->accounts()->findOrFail($request->validated('toAccountId')),
            $request->validated('amount'),
            $request->validated('date'),
            $request->validated('description'),
            errorKey: 'toAccountId',
        );

        $legs = $user->transactions()
            ->with(['account', 'category', 'splits', 'tags', 'media'])
            ->where('transfer_group_id', $groupId)
            ->orderByRaw("transfer_direction = 'in'")
            ->get();

        return response()->apiSuccess([
            'transferGroupId' => $groupId,
            'legs' => TransactionResource::collection($legs)->resolve($request),
        ], status: 201);
    }
}
