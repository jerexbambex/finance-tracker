<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeSms;

beforeEach(function () {
    $this->sms = FakeSms::bind();
    $this->user = User::factory()->create();
});

test('the profile page shows the phone number settings', function () {
    $this->actingAs($this->user)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('phone.number', null)
            ->where('phone.pending', null)
            ->where('phone.canAdd', true));
});

test('a number is texted a code and added once the code is entered', function () {
    $this->actingAs($this->user)
        ->from(route('profile.edit'))
        ->post(route('phone.store'), ['phone' => '0803 123 4567'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('status', 'phone-code-sent');

    $this->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('phone.pending', '+2348031234567'));

    $this->from(route('profile.edit'))
        ->post(route('phone.verify'), ['code' => $this->sms->lastCode()])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'phone-added');

    expect($this->user->fresh()->phone)->toBe('+2348031234567');
});

test('a wrong code is refused', function () {
    $this->actingAs($this->user)->post(route('phone.store'), ['phone' => '08031234567']);
    $wrong = $this->sms->lastCode() === '000000' ? '111111' : '000000';

    $this->post(route('phone.verify'), ['code' => $wrong])->assertSessionHasErrors('code');

    expect($this->user->fresh()->phone)->toBeNull();
});

test('changing or removing the number takes the current password', function () {
    $this->user->forceFill(['phone' => '+2348031234567', 'phone_verified_at' => now()])->save();

    $this->actingAs($this->user)
        ->post(route('phone.store'), ['phone' => '08091234567'])
        ->assertSessionHasErrors('current_password');
    $this->delete(route('phone.destroy'))->assertSessionHasErrors('current_password');

    $this->delete(route('phone.destroy'), ['current_password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'phone-removed');

    expect($this->user->fresh()->phone)->toBeNull();
});

test('a server that cannot text says numbers cannot be added', function () {
    FakeSms::bind(available: false);

    $this->actingAs($this->user)
        ->post(route('phone.store'), ['phone' => '08031234567'])
        ->assertSessionHasErrors(['phone' => "Phone numbers can't be added right now."]);
});

test('texts go only to accounts with a verified email', function () {
    $unverified = User::factory()->unverified()->create();

    $this->actingAs($unverified)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('phone.canAdd', false));

    $this->post(route('phone.store'), ['phone' => '0803 123 4567'])->assertRedirect(route('verification.notice'));

    expect($this->sms->sent)->toBe([]);
});
