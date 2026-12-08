<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Gives a user a plan from the admin panel, or takes it away, without Stripe:
 * no charge, and it overrides any subscription until removed.
 *
 * Every change is audited under the "Billing" activity log: who made it, the
 * reason they gave, the assigned plan before and after, and the plan whose
 * limits applied before and after (which can differ, e.g. when removing an
 * assignment drops the user back to their subscription).
 */
class PlanAssignment
{
    public const LOG_NAME = 'Billing';

    public function assign(User $user, ?Plan $plan, User $admin, string $reason): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new InvalidArgumentException('A reason is required to change a user’s plan.');
        }

        if ($plan?->id === $user->assigned_plan_id) {
            return;
        }

        DB::transaction(function () use ($user, $plan, $admin, $reason) {
            $before = $this->snapshot($user);

            $user->forceFill([
                'assigned_plan_id' => $plan?->id,
                'plan_assigned_by' => $plan ? $admin->id : null,
                'plan_assigned_at' => $plan ? now() : null,
            ])->save();
            $user->forgetPlan();

            $after = $this->snapshot($user);

            activity(self::LOG_NAME)
                ->event($plan ? 'Plan assigned' : 'Plan assignment removed')
                ->performedOn($user)
                ->causedBy($admin)
                ->withChanges(['old' => $before, 'attributes' => $after])
                ->withProperties(['reason' => $reason, 'ip' => request()->ip()])
                ->log($plan
                    ? "{$admin->name} assigned the {$plan->name} plan to {$user->email}"
                    : "{$admin->name} removed the assigned plan from {$user->email}");
        });
    }

    /** @return array<string, string|null> */
    private function snapshot(User $user): array
    {
        $assigned = $user->assigned_plan_id ? $user->assignedPlan : null;

        return [
            'assigned_plan' => $assigned?->name,
            'assigned_plan_id' => $assigned?->id,
            'effective_plan' => $user->plan()->name,
        ];
    }
}
