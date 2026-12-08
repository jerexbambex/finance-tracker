<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiUsageRecord;
use Illuminate\Foundation\Auth\User as AuthUser;

/** The usage ledger is read-only: it records what was paid for. */
class AiUsageRecordPolicy
{
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:AiUsageRecord');
    }

    public function view(AuthUser $authUser, AiUsageRecord $record): bool
    {
        return $authUser->can('View:AiUsageRecord');
    }

    public function create(AuthUser $authUser): bool
    {
        return false;
    }

    public function update(AuthUser $authUser, AiUsageRecord $record): bool
    {
        return false;
    }

    public function delete(AuthUser $authUser, AiUsageRecord $record): bool
    {
        return false;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return false;
    }
}
