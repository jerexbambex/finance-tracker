<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan cards now write the PDF, page and assistant message limits from the
 * limit columns (Plan::displayFeatures), so the hand-typed copies in
 * features would show twice, and could disagree with the real limits.
 */
return new class extends Migration
{
    private const TYPED_LIMIT = '/^\s*([\d,]+ PDF statements? a month|Statements up to [\d,]+ pages|[\d,]+ assistant messages? a month)\s*$/i';

    public function up(): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
            $features = json_decode($plan->features ?? '[]', true) ?: [];
            $kept = array_values(array_filter($features, fn ($line) => ! (is_string($line) && preg_match(self::TYPED_LIMIT, $line))));

            if ($kept !== $features) {
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($kept)]);
            }
        }
    }

    public function down(): void
    {
        // Nothing to restore: the cards still show the limits, from the columns.
    }
};
