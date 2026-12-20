<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['phone' => '+2348031234567', 'phone_verified_at' => now()]);
});

test('the log-in form takes the phone number, however it is typed', function (string $typed) {
    $this->post(route('login.store'), ['email' => $typed, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($this->user);
})->with(['08031234567', '0803 123 4567', '+2348031234567']);

test('a wrong password with the phone number is refused', function () {
    $this->post(route('login.store'), ['email' => '08031234567', 'password' => 'wrong'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('a number no account has is refused', function () {
    $this->post(route('login.store'), ['email' => '08091234567', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('the email still logs in', function () {
    $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($this->user);
});

test('wrong passwords are limited per number, however it is typed', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('login.store'), ['email' => $i % 2 ? '08031234567' : '+234 803 123 4567', 'password' => 'wrong']);
    }

    $this->post(route('login.store'), ['email' => '2348031234567', 'password' => 'password'])
        ->assertTooManyRequests();
});
