<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money in isn't always income. A `neutral` transaction moves an
     * account's balance without counting as income or spending, and
     * neutral_kind says why. income_answers remembers what the user said a
     * sender's money is. The declared income is what the user says they earn
     * a month; it starts from their onboarding answer.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('neutral_kind', 20)->nullable()->after('transfer_direction');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('declared_income')->nullable(); // a month, stored in cents
            $table->char('declared_income_currency', 3)->nullable();
        });

        Schema::create('income_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('sender', 191);
            $table->string('answer', 20); // income | loan | held | own_transfer
            $table->timestamps();
            $table->unique(['user_id', 'sender']);
        });

        DB::table('onboarding_answers')
            ->join('users', 'users.id', '=', 'onboarding_answers.user_id')
            ->where('onboarding_answers.monthly_income', '>', 0)
            ->select('onboarding_answers.id', 'users.id as user_id', 'monthly_income', 'currency', 'base_currency')
            ->orderBy('onboarding_answers.id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('users')->where('id', $row->user_id)->update([
                        'declared_income' => $row->monthly_income,
                        'declared_income_currency' => $row->currency ?: ($row->base_currency ?: 'USD'),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('income_answers');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['declared_income', 'declared_income_currency']));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('neutral_kind'));
    }
};
