<?php

use App\Models\User;
use App\Notifications\PinChanged;
use App\Services\Auth\PinLogin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

test('the first PIN needs nothing else', function () {
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.hasPin', false);

    $this->putJson('/api/v1/auth/pin', ['pin' => '482913'])
        ->assertOk()
        ->assertJsonPath('data.hasPin', true)
        ->assertJsonPath('message', 'Your PIN is set. Use it to log in.');

    $user = $this->user->fresh();
    expect(Hash::check('482913', $user->pin))->toBeTrue()
        ->and($user->pin)->not->toBe('482913')
        ->and($user->pin_set_at)->not->toBeNull()
        ->and($user->toArray())->not->toHaveKey('pin');
    Notification::assertNothingSent();
});

test('a PIN that is easy to guess is refused', function (string $pin) {
    $this->putJson('/api/v1/auth/pin', ['pin' => $pin])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('pin');
})->with(['111111', '123456', '654321', '890123', '121212', '123123', '12345', '1234567', 'abcdef']);

describe('changing it', function () {
    beforeEach(function () {
        $this->user->forceFill(['pin' => '482913', 'pin_set_at' => now()])->save();
    });

    test('takes the current PIN or the password', function () {
        $this->putJson('/api/v1/auth/pin', ['pin' => '730518'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currentPin');

        $this->putJson('/api/v1/auth/pin', ['pin' => '730518', 'currentPin' => '482913'])
            ->assertOk()
            ->assertJsonPath('message', 'Your PIN is changed.');

        $this->putJson('/api/v1/auth/pin', ['pin' => '264809', 'currentPassword' => 'password'])->assertOk();

        expect(Hash::check('264809', $this->user->fresh()->pin))->toBeTrue();
        Notification::assertSentToTimes($this->user, PinChanged::class, 2);
    });

    test('a wrong current PIN counts toward the lock', function () {
        $this->putJson('/api/v1/auth/pin', ['pin' => '730518', 'currentPin' => '000000'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.currentPin.0', "That PIN isn't right. 4 tries left.");

        $this->putJson('/api/v1/auth/pin', ['pin' => '730518', 'currentPassword' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currentPassword');

        expect($this->user->fresh()->pin_failures)->toBe(1)
            ->and(Hash::check('482913', $this->user->fresh()->pin))->toBeTrue();
    });

    test('the password sets a new PIN over a locked one', function () {
        $this->user->forceFill(['pin_failures' => PinLogin::MAX_PIN_FAILURES])->save();

        $this->putJson('/api/v1/auth/pin', ['pin' => '730518', 'currentPin' => '482913'])
            ->assertStatus(423)
            ->assertJsonPath('errors.currentPin.0', PinLogin::LOCKED);

        $this->putJson('/api/v1/auth/pin', ['pin' => '730518', 'currentPassword' => 'password'])->assertOk();

        expect($this->user->fresh()->pin_failures)->toBe(0);
    });
});

describe('checking it', function () {
    beforeEach(function () {
        $this->user->forceFill(['pin' => '482913', 'pin_set_at' => now()])->save();
    });

    test('the right PIN is confirmed and changes nothing', function () {
        $this->postJson('/api/v1/auth/pin/check', ['pin' => '482913'])
            ->assertOk()
            ->assertExactJson(['success' => true, 'data' => ['verified' => true]]);

        expect(Hash::check('482913', $this->user->fresh()->pin))->toBeTrue();
        Notification::assertNothingSent();
    });

    test('a wrong PIN counts toward the lock, and a locked one answers 423', function () {
        $this->postJson('/api/v1/auth/pin/check', ['pin' => '000001'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.pin.0', "That PIN isn't right. 4 tries left.");
        expect($this->user->fresh()->pin_failures)->toBe(1);

        $this->user->forceFill(['pin_failures' => PinLogin::MAX_PIN_FAILURES])->save();
        $this->postJson('/api/v1/auth/pin/check', ['pin' => '482913'])
            ->assertStatus(423)
            ->assertJsonPath('errors.pin.0', PinLogin::LOCKED);
    });

    test('an account with no PIN has nothing to check', function () {
        $this->user->forceFill(['pin' => null])->save();

        $this->postJson('/api/v1/auth/pin/check', ['pin' => '482913'])->assertStatus(423);
    });
});
