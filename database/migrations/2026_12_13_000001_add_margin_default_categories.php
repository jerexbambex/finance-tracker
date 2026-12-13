<?php

use App\Models\Category;
use Database\Seeders\DefaultCategoriesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Brings an install's built-in categories up to date: adds the Margin
     * app's list and gives the built-in ones their icons. Nothing that's
     * there changes. A fresh install gets them all when it's seeded, so
     * this waits for the defaults to have been seeded once.
     */
    public function up(): void
    {
        if (Category::whereNull('user_id')->exists()) {
            (new DefaultCategoriesSeeder)->run();
        }
    }

    /**
     * The categories stay: transactions and budgets may use them by now.
     */
    public function down(): void {}
};
