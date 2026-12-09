<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statement_extractions', function (Blueprint $table) {
            // The statement's printed opening balance, so an import can start the account from it. Encrypted.
            $table->text('opening_balance')->nullable()->after('reconciles');
        });
    }

    public function down(): void
    {
        Schema::table('statement_extractions', function (Blueprint $table) {
            $table->dropColumn('opening_balance');
        });
    }
};
