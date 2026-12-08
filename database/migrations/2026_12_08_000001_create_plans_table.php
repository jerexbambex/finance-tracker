<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Subscription plans, edited in the admin panel. Prices are in minor
        // units (kobo, cents). Null limits mean unlimited.
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->json('features')->nullable();
            $table->unsignedInteger('price_ngn_monthly')->default(0);
            $table->unsignedInteger('price_ngn_yearly')->default(0);
            $table->unsignedInteger('price_usd_monthly')->default(0);
            $table->unsignedInteger('price_usd_yearly')->default(0);
            $table->unsignedInteger('pdf_reads_per_month')->nullable();
            $table->unsignedInteger('max_pages_per_statement')->nullable();
            // Hard cap on what this plan's users can cost in AI reads per month, US cents.
            $table->unsignedInteger('monthly_ai_budget_cents')->nullable();
            $table->string('stripe_product_id')->nullable();
            // {"ngn_month": {"id": "price_…", "amount": 150000}, …} for the current prices.
            $table->json('stripe_prices')->nullable();
            // Every price id this plan has had, so subscribers on an old price keep the plan.
            $table->json('stripe_price_history')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // One row per paid PDF read: the cost ledger behind plan limits and
        // spending caps. Holds no statement data, so it isn't pruned.
        $this->seedPlans();

        Schema::create('statement_reads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            // pending: reserved when the read starts, with estimated tokens and cost, so
            // reads started side by side all count; done: actual usage; failed: the
            // API was paid but no rows came back (counts toward spend, not reads).
            $table->string('status', 10)->default('pending');
            $table->string('model');
            $table->unsignedInteger('pages')->nullable();
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            $table->unsignedInteger('cost_micros'); // millionths of a US dollar
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Starting plans, so production has them without running a seeder.
     * Everything here can be changed in the admin panel.
     */
    private function seedPlans(): void
    {
        $now = now();
        $plans = [
            ['name' => 'Free', 'slug' => 'free', 'description' => 'Everything you need to track your money.', 'is_default' => true,
                'features' => ['Unlimited accounts, budgets and goals', 'Unlimited CSV and Excel imports', '3 PDF statements a month'],
                'ngn' => [0, 0], 'usd' => [0, 0], 'reads' => 3, 'pages' => 10, 'budget' => 50],
            ['name' => 'Plus', 'slug' => 'plus', 'description' => 'For keeping every account up to date.', 'is_default' => false,
                'features' => ['Everything in Free', '15 PDF statements a month', 'Statements up to 20 pages'],
                'ngn' => [150000, 1500000], 'usd' => [200, 2000], 'reads' => 15, 'pages' => 20, 'budget' => 150],
            ['name' => 'Pro', 'slug' => 'pro', 'description' => 'For households and small businesses.', 'is_default' => false,
                'features' => ['Everything in Plus', '50 PDF statements a month', 'Statements up to 40 pages'],
                'ngn' => [350000, 3500000], 'usd' => [500, 5000], 'reads' => 50, 'pages' => 40, 'budget' => 400],
        ];

        foreach ($plans as $i => $plan) {
            DB::table('plans')->insert([
                'id' => (string) Str::uuid7(),
                'name' => $plan['name'],
                'slug' => $plan['slug'],
                'description' => $plan['description'],
                'features' => json_encode($plan['features']),
                'price_ngn_monthly' => $plan['ngn'][0],
                'price_ngn_yearly' => $plan['ngn'][1],
                'price_usd_monthly' => $plan['usd'][0],
                'price_usd_yearly' => $plan['usd'][1],
                'pdf_reads_per_month' => $plan['reads'],
                'max_pages_per_statement' => $plan['pages'],
                'monthly_ai_budget_cents' => $plan['budget'],
                'is_default' => $plan['is_default'],
                'is_active' => true,
                'sort_order' => $i,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('statement_reads');
        Schema::dropIfExists('plans');
    }
};
