<?php

namespace App\Ai\Contracts;

use App\Models\User;

/**
 * An agent whose model calls are recorded against a user's monthly AI
 * allowance (see App\Listeners\RecordAgentUsage).
 */
interface MetersUsage
{
    /** Whose allowance the calls count against; null records nothing. */
    public function usageOwner(): ?User;

    /** One of AiUsageRecord::FEATURES. */
    public function usageFeature(): string;
}
