<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('health answers in the success envelope', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'ok');
});

test('an unknown API route answers 404 in the error envelope', function () {
    $this->get('/api/v1/nope')
        ->assertNotFound()
        ->assertExactJson(['success' => false, 'message' => 'Not found.']);
});

test('a protected route without a token answers 401 JSON, even without an Accept header', function () {
    $this->get('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertExactJson(['success' => false, 'message' => 'Unauthenticated.']);
});

test('a web session does not sign in to the API', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();
});

test('validation errors answer 422 with field errors', function () {
    $this->postJson('/api/v1/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['email', 'password']);
});

test('server errors hide their message unless debugging', function () {
    config(['app.debug' => false]);
    Route::middleware('api')->get('/api/v1/boom', fn () => throw new RuntimeException('secret detail'));

    $this->getJson('/api/v1/boom')
        ->assertServerError()
        ->assertExactJson(['success' => false, 'message' => 'Server error.']);
});
