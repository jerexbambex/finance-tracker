<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            // Day of month a recurring reminder is meant to fall on, carried
            // from one occurrence to the next so the 31st survives February.
            $table->unsignedTinyInteger('anchor_day')->nullable()->after('due_date');
        });

        // Existing reminders keep the day they currently fall on.
        DB::table('reminders')
            ->select(['id', 'due_date'])
            ->orderBy('id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('reminders')
                        ->where('id', $row->id)
                        ->update(['anchor_day' => (int) substr((string) $row->due_date, 8, 2)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->dropColumn('anchor_day');
        });
    }
};
