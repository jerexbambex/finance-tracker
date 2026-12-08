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

        // One row per message to the assistant, for the plan's message allowance.
        // What answering cost is in ai_usage_records.
        Schema::create('chat_turns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        // Every model call the app makes, whatever the feature: the tokens and
        // cost behind each user's monthly AI allowance and the app-wide ceiling.
        Schema::create('ai_usage_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 20); // statement, assistant, insights
            $table->string('model');
            $table->unsignedInteger('input_tokens'); // total, cache reads and writes included
            $table->unsignedInteger('output_tokens');
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('cost_micros'); // millionths of a US dollar
            $table->timestamp('created_at')->index();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_records');
        Schema::dropIfExists('chat_turns');
        // Take back the feature line up() added.
        foreach (DB::table('plans')->get(['id', 'features', 'chat_messages_per_month']) as $plan) {
            if ($plan->chat_messages_per_month === null) {
                continue;
            }
            $line = number_format($plan->chat_messages_per_month).' assistant messages a month';
            $features = array_values(array_filter(json_decode($plan->features ?? '[]', true) ?: [], fn ($f) => $f !== $line));
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }

        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('chat_messages_per_month'));
    }
};
