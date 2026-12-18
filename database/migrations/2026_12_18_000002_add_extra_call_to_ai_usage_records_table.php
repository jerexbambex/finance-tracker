<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A re-read follows its first read within this many seconds (a scan holds its lock for 60). */
    private const RE_READ_WINDOW_SECONDS = 120;

    public function up(): void
    {
        Schema::table('ai_usage_records', function (Blueprint $table) {
            // Another call for the same use, such as the stronger model reading
            // a receipt again: costed like any call, but not another use of the
            // plan's allowance (a receipt scan).
            $table->boolean('extra_call')->default(false)->after('feature');
        });

        $this->markReceiptReReads();
    }

    public function down(): void
    {
        Schema::table('ai_usage_records', function (Blueprint $table) {
            $table->dropColumn('extra_call');
        });
    }

    /**
     * Re-reads recorded before this column counted as scans of their own.
     * Receipt scanning has always read with the cheap model first and only
     * re-read with the fallback, so a fallback-model call right after a
     * first read by the same user is that scan's re-read.
     */
    private function markReceiptReReads(): void
    {
        $first = (string) config('services.anthropic.receipt_model');
        $fallback = (string) config('services.anthropic.receipt_fallback_model');
        if ($first === '' || $fallback === '' || $first === $fallback) {
            return;
        }

        DB::table('ai_usage_records')
            ->where('feature', 'receipt')
            ->where('model', 'like', '%'.$fallback.'%')
            ->orderBy('id')
            ->get(['id', 'user_id', 'created_at'])
            ->each(function ($row) use ($first) {
                $at = Carbon::parse($row->created_at);
                $followsFirstRead = DB::table('ai_usage_records')
                    ->where('user_id', $row->user_id)
                    ->where('feature', 'receipt')
                    ->where('model', 'like', '%'.$first.'%')
                    ->whereBetween('created_at', [$at->copy()->subSeconds(self::RE_READ_WINDOW_SECONDS), $at])
                    ->exists();

                if ($followsFirstRead) {
                    DB::table('ai_usage_records')->where('id', $row->id)->update(['extra_call' => true]);
                }
            });
    }
};
