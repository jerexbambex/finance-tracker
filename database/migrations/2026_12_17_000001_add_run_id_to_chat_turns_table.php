<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_turns', function (Blueprint $table) {
            // The Converse run that answered the message, so a failed run gives back
            // its own message. No foreign key: runs are pruned, counted messages aren't.
            $table->uuid('run_id')->nullable()->unique()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('chat_turns', function (Blueprint $table) {
            $table->dropUnique(['run_id']);
            $table->dropColumn('run_id');
        });
    }
};
