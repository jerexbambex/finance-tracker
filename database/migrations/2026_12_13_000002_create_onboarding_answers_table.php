<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a user answered in the Margin app's first-run questions (or that
     * they skipped them), one row per user, so a new device doesn't ask
     * again. Not the dashboard's getting-started checklist, which lives in
     * users.onboarding.
     */
    public function up(): void
    {
        Schema::create('onboarding_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20); // completed | skipped
            $table->char('currency', 3)->nullable();
            $table->unsignedBigInteger('monthly_income')->nullable(); // stored in cents
            $table->string('top_expense', 100)->nullable();
            $table->string('goal', 100)->nullable();
            $table->unsignedBigInteger('goal_amount')->nullable(); // stored in cents
            $table->boolean('notifications')->nullable();
            $table->timestamp('answered_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_answers');
    }
};
