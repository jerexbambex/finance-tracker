<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Plan;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PlanPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Plan');
    }

    public function view(AuthUser $authUser, Plan $plan): bool
    {
        return $authUser->can('View:Plan');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Plan');
    }

    public function update(AuthUser $authUser, Plan $plan): bool
    {
        return $authUser->can('Update:Plan');
    }

    /** Never deleted: subscribers may still be on its Stripe prices. */
    public function delete(AuthUser $authUser, Plan $plan): bool
    {
        return false;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return false;
    }
}
