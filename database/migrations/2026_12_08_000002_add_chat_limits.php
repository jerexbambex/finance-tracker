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
            // Messages to the finance assistant per month; null = unlimited.
            $table->unsignedInteger('chat_messages_per_month')->nullable()->after('max_pages_per_statement');
        });

        foreach (['free' => 30, 'plus' => 300, 'pro' => 1000] as $slug => $messages) {
            $plan = DB::table('plans')->where('slug', $slug)->first();
            if (! $plan) {
                continue;
            }
            $features = json_decode($plan->features ?? '[]', true) ?: [];
            $features[] = number_format($messages).' assistant messages a month';
            DB::table('plans')->where('slug', $slug)->update(['chat_messages_per_month' => $messages, 'features' => json_encode($features)]);
        }

        // One row per message to the assistant, with what answering it cost.
        // Shares the plan's monthly AI spending cap with statement reads.
        Schema::create('chat_turns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cost_micros')->default(0); // millionths of a US dollar
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_turns');
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('chat_messages_per_month'));
    }
};
