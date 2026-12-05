<?php

use App\Models\User;
use Database\Seeders\DefaultCategoriesSeeder;
use Database\Seeders\TestDataSeeder;

it('seeds consistent demo data once', function () {
    $this->seed(DefaultCategoriesSeeder::class);
    $user = User::factory()->create(['email' => 'admin@example.com']);

    $this->seed(TestDataSeeder::class);
    $count = $user->transactions()->count();
    $this->seed(TestDataSeeder::class);

    // A second run must not add anything.
    expect($user->transactions()->count())->toBe($count)
        ->and($count)->toBeGreaterThan(20)
        ->and($user->accounts()->count())->toBe(4)
        ->and($user->budgets()->count())->toBe(5);

    // Every balance equals the sum of its transactions (nothing set directly).
    foreach ($user->accounts()->with('transactions')->get() as $account) {
        $sum = $account->transactions->sum(fn ($t) => in_array($t->type, ['income', 'opening']) || $t->transfer_direction === 'in'
            ? $t->amount
            : -$t->amount);
        expect(round((float) $account->balance, 2))->toBe(round($sum, 2));
    }

    // The card is spent on more than it is paid off, so it shows as owed.
    expect((float) $user->accounts()->where('type', 'credit_card')->value('balance'))->toBeLessThan(0);
});
