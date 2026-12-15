<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            // Receipts read by AI per month; null = unlimited. Edited in the admin panel.
            $table->unsignedInteger('receipt_scans_per_month')->nullable()->after('chat_messages_per_month');
        });

        // Starting values for the seeded plans; a scan costs about a tenth of a cent.
        foreach (['free' => 10, 'plus' => 100, 'pro' => 300] as $slug => $scans) {
            DB::table('plans')->where('slug', $slug)->update(['receipt_scans_per_month' => $scans]);
        }
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('receipt_scans_per_month'));
    }
};
