<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A plan a super admin gives a user from the admin panel (a comp, a support
 * or test account). It overrides the subscription until removed. Who set it
 * and when is kept here for display; the full history, with each change's
 * reason, is in the activity log under "Billing".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('assigned_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->foreignUuid('plan_assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('plan_assigned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_plan_id');
            $table->dropConstrainedForeignId('plan_assigned_by');
            $table->dropColumn('plan_assigned_at');
        });
    }
};
