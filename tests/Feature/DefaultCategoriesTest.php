<?php

use App\Models\Category;
use App\Models\User;
use App\Support\CategoryIcons;
use Database\Seeders\DefaultCategoriesSeeder;

test('the defaults are the web\'s categories and the Margin app\'s, each with an icon', function () {
    $this->seed(DefaultCategoriesSeeder::class);

    $system = Category::whereNull('user_id')->get();

    expect($system)->toHaveCount(79)
        ->and($system->unique(fn ($c) => $c->name.'|'.$c->type))->toHaveCount(79)
        ->and($system->pluck('icon')->diff(CategoryIcons::KEYS))->toBeEmpty()
        ->and($system->pluck('name'))->toContain('Food & Dining', 'Miscellaneous', 'Generator Fuel/Diesel', 'Aso-Ebi', 'Tithes/Offerings', 'Ajo/Esusu (Thrift)', 'Side Hustle');
});

test('categories that are there keep their name and colour and only gain a missing icon', function () {
    $housing = Category::factory()->global()->create(['name' => 'Housing', 'type' => 'expense', 'color' => '#123456', 'icon' => null]);
    $salary = Category::factory()->global()->create(['name' => 'Salary', 'type' => 'income', 'color' => '#654321', 'icon' => 'cash']);

    $this->seed(DefaultCategoriesSeeder::class);
    $this->seed(DefaultCategoriesSeeder::class);

    expect($housing->fresh())->color->toBe('#123456')->icon->toBe('home')
        ->and($salary->fresh())->color->toBe('#654321')->icon->toBe('cash')
        ->and(Category::whereNull('user_id')->count())->toBe(79);
});

test('the migration brings an install seeded before up to date, and leaves a fresh one to the seeder', function () {
    $migration = app('files')->getRequire(database_path('migrations/2026_12_13_000001_add_margin_default_categories.php'));

    $migration->up();
    expect(Category::count())->toBe(0);

    Category::factory()->global()->create(['name' => 'Housing', 'type' => 'expense', 'icon' => null]);
    Category::factory()->for(User::factory())->create(['name' => 'Rent/Mortgage', 'type' => 'expense']);
    $migration->up();

    expect(Category::whereNull('user_id')->count())->toBe(79)
        ->and(Category::whereNull('user_id')->where('name', 'Housing')->value('icon'))->toBe('home')
        ->and(Category::whereNotNull('user_id')->count())->toBe(1);
});

test('the website can draw every icon the server accepts', function () {
    $tsx = file_get_contents(resource_path('js/components/category-icons.tsx'));
    preg_match_all("/^ {4}'?([a-z0-9-]+)'?: [(<]/m", $tsx, $matches);

    expect($matches[1])->toBe(CategoryIcons::KEYS);
});

test('a category made on the website can have an icon from the set, and no other', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/categories', ['name' => 'Diesel', 'type' => 'expense', 'color' => '#5d4037', 'icon' => 'generator'])
        ->assertRedirect(route('categories.index'));
    $this->actingAs($user)
        ->post('/categories', ['name' => 'Odd', 'type' => 'expense', 'icon' => 'rocket'])
        ->assertSessionHasErrors('icon');

    expect($user->categories()->pluck('icon', 'name')->all())->toBe(['Diesel' => 'generator']);
});
