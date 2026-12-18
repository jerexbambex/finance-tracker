<?php

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('sign-ups are rate limited', function () {
    $attempt = fn () => $this->post(route('register.store'), ['name' => 'Test', 'email' => 'not-an-email', 'password' => 'x', 'password_confirmation' => 'y']);

    foreach (range(1, 5) as $i) {
        $attempt()->assertRedirect();
    }

    $attempt()->assertTooManyRequests();
});
