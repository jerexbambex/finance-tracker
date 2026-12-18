<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A transaction can be the payment of a bill: a reminder (one due date
     * each), or one due date of a recurring schedule. Each due date is paid
     * once, so recording it twice (the schedule and the owner, a retried
     * request, two runs of the job) is refused by the database too.
     *
     * Deleting the bill keeps its payments (they still happened) and just
     * drops the link.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignUuid('reminder_id')->nullable()->after('refund_of_id')
                ->unique()->constrained()->nullOnDelete();
            $table->foreignUuid('recurring_transaction_id')->nullable()->after('reminder_id')
                ->constrained()->nullOnDelete();
            $table->date('bill_due_date')->nullable()->after('recurring_transaction_id');
            $table->unique(['recurring_transaction_id', 'bill_due_date']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['recurring_transaction_id', 'bill_due_date']);
            $table->dropConstrainedForeignId('recurring_transaction_id');
            $table->dropUnique(['reminder_id']);
            $table->dropConstrainedForeignId('reminder_id');
            $table->dropColumn('bill_due_date');
        });
    }
};
