<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two indexes for the transactions list on long histories:
 *
 * - (user_id, amount) serves the amount sort. InnoDB appends the primary
 *   key, so it also covers the `id` tiebreak and cursor paging.
 * - A full-text index on description serves search (Transaction::
 *   scopeSearchDescription), which LIKE '%…%' could only do by reading
 *   every one of the user's rows. MySQL/MariaDB only: elsewhere search
 *   stays on LIKE.
 *
 * The first full-text index on an InnoDB table rebuilds it (to add
 * FTS_DOC_ID), blocking writes to transactions while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['user_id', 'amount'], 'transactions_user_id_amount_index');
        });

        if ($this->supportsFullText()) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->fullText('description', 'transactions_description_fulltext');
            });
        }
    }

    public function down(): void
    {
        if ($this->supportsFullText()) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropFullText('transactions_description_fulltext');
            });
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_user_id_amount_index');
        });
    }

    private function supportsFullText(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
