<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_transactions', function (Blueprint $table) {
            // Day of month a monthly/quarterly/yearly schedule is meant to fall
            // on, so a schedule on the 31st survives short months.
            $table->unsignedTinyInteger('anchor_day')->nullable()->after('next_due_date');
        });

        // Existing schedules keep the day they currently fall on. One that has
        // already drifted (e.g. from the 31st to the 3rd) stays where it is; the
        // owner can set its date again to re-anchor it.
        DB::table('recurring_transactions')
            ->select(['id', 'next_due_date'])
            ->orderBy('id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('recurring_transactions')
                        ->where('id', $row->id)
                        ->update(['anchor_day' => (int) substr((string) $row->next_due_date, 8, 2)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('recurring_transactions', function (Blueprint $table) {
            $table->dropColumn('anchor_day');
        });
    }
};
