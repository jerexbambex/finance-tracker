<?php

use App\Models\Category;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

const CATEGORIES_API = '/api/v1/categories';

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

test('lists the user\'s and system categories, not other users\' or hidden ones', function () {
    Category::factory()->global()->create(['name' => 'Food']);
    Category::factory()->for($this->user)->create(['name' => 'Gym']);
    Category::factory()->for($this->user)->create(['name' => 'Old', 'is_active' => false]);
    Category::factory()->create(['name' => 'Theirs']);

    $this->getJson(CATEGORIES_API)
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Food', 'Gym'])
        ->assertJsonPath('data.0.isSystem', true)
        ->assertJsonPath('data.1.isSystem', false);
});

test('filters by type', function () {
    Category::factory()->for($this->user)->create(['name' => 'Salary', 'type' => 'income']);
    Category::factory()->for($this->user)->create(['name' => 'Rent', 'type' => 'expense']);

    $this->getJson('/api/v1/categories?type=income')
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Salary']);
});

test('creates, renames and hides a category', function () {
    $id = $this->postJson(CATEGORIES_API, ['name' => 'Pets', 'type' => 'expense', 'color' => '#aabbcc'])
        ->assertCreated()
        ->json('data.id');

    $this->putJson("/api/v1/categories/{$id}", ['name' => 'Dogs', 'type' => 'expense'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Dogs');

    $this->deleteJson("/api/v1/categories/{$id}")->assertOk();

    expect(Category::find($id)->is_active)->toBeFalse();
});

test('system and other users\' categories can\'t be changed', function () {
    $system = Category::factory()->global()->create();
    $theirs = Category::factory()->create();

    foreach ([$system, $theirs] as $category) {
        $this->putJson("/api/v1/categories/{$category->id}", ['name' => 'Hijacked', 'type' => 'expense'])->assertNotFound();
        $this->deleteJson("/api/v1/categories/{$category->id}")->assertNotFound();
    }
});

test('saves an icon from the set and refuses any other', function () {
    $id = $this->postJson(CATEGORIES_API, ['name' => 'Diesel', 'type' => 'expense', 'icon' => 'generator'])
        ->assertCreated()
        ->assertJsonPath('data.icon', 'generator')
        ->json('data.id');

    $this->putJson("/api/v1/categories/{$id}", ['name' => 'Diesel', 'type' => 'expense', 'icon' => 'rocket'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('icon');

    $this->putJson("/api/v1/categories/{$id}", ['name' => 'Diesel', 'type' => 'expense', 'icon' => null])
        ->assertOk()
        ->assertJsonPath('data.icon', null);
});
