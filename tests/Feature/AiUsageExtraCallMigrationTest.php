<?php

use App\Models\AiUsageRecord;
use App\Models\User;
use App\Services\AiUsage;

/**
 * Re-reads recorded before extra calls were marked counted as scans of their
 * own; the migration that adds the mark finds them.
 */
beforeEach(function () {
    config(['services.anthropic.receipt_model' => 'claude-haiku-5-5', 'services.anthropic.receipt_fallback_model' => 'claude-sonnet-5-5']);
    $this->travelTo('2026-12-17 10:00:00');
    $this->user = User::factory()->create();
});

function usageRow(User $user, string $model, string $at, string $feature = AiUsageRecord::RECEIPT): AiUsageRecord
{
    $row = AiUsageRecord::create(['user_id' => $user->id, 'feature' => $feature, 'model' => $model, 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 1]);
    $row->forceFill(['created_at' => $at])->save();

    return $row;
}

function runExtraCallMigration(): void
{
    $migration = require database_path('migrations/2026_12_18_000002_add_extra_call_to_ai_usage_records_table.php');
    $migration->down();
    $migration->up();
}

test('a re-read right after its first read is marked, and the scan counts once', function () {
    usageRow($this->user, 'claude-haiku-5-5', '2026-12-17 09:00:00');
    $reRead = usageRow($this->user, 'claude-sonnet-5-5', '2026-12-17 09:00:08');
    usageRow($this->user, 'claude-haiku-5-5', '2026-12-17 09:01:00');     // the next scan, read once

    runExtraCallMigration();

    expect($reRead->fresh()->extra_call)->toBeTrue()
        ->and(AiUsageRecord::where('extra_call', true)->count())->toBe(1)
        ->and(app(AiUsage::class)->receiptScansThisMonth($this->user))->toBe(2);
});

test('nothing else is marked: other users, other features, a stronger-model call with no first read before it', function () {
    $other = User::factory()->create();
    usageRow($other, 'claude-haiku-5-5', '2026-12-17 09:00:00');
    usageRow($this->user, 'claude-sonnet-5-5', '2026-12-17 09:00:05');                       // no first read of this user's
    usageRow($this->user, 'claude-haiku-5-5', '2026-12-17 08:00:00');
    usageRow($this->user, 'claude-sonnet-5-5', '2026-12-17 08:30:00');                       // half an hour later
    usageRow($this->user, 'claude-sonnet-5-5', '2026-12-17 09:00:06', AiUsageRecord::ASSISTANT);

    runExtraCallMigration();

    expect(AiUsageRecord::where('extra_call', true)->count())->toBe(0);
});
