<?php

use App\Models\OnboardingAnswers;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

$nothing = [
    'status' => 'notStarted',
    'answeredAt' => null,
    'currency' => null,
    'monthlyIncome' => null,
    'topExpense' => null,
    'goal' => null,
    'goalAmount' => null,
    'notifications' => null,
];

test('nothing is saved until the app sends the answers', function () use ($nothing) {
    $this->getJson('/api/v1/onboarding/answers')
        ->assertOk()
        ->assertExactJson(['success' => true, 'data' => $nothing]);
});

test('saved answers come back on the next device', function () {
    $this->travelTo('2026-12-13 09:30:00');

    $answers = [
        'status' => 'completed',
        'currency' => 'NGN',
        'monthlyIncome' => 450000.5,
        'topExpense' => 'Food & groceries',
        'goal' => 'Emergency fund',
        'goalAmount' => 1000000,
        'notifications' => true,
    ];

    $this->putJson('/api/v1/onboarding/answers', $answers)
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.answeredAt', '2026-12-13T09:30:00+00:00');

    $data = $this->getJson('/api/v1/onboarding/answers')->assertOk()->json('data');

    expect($data)->toMatchArray([...$answers, 'answeredAt' => '2026-12-13T09:30:00+00:00'])
        ->and(OnboardingAnswers::sole()->getRawOriginal('monthly_income'))->toBe(45000050);
});

test('skipping saves that the questions were dealt with, with no answers', function () {
    $this->putJson('/api/v1/onboarding/answers', ['status' => 'skipped'])
        ->assertOk()
        ->assertJsonPath('data.status', 'skipped')
        ->assertJsonPath('data.currency', null)
        ->assertJsonPath('data.notifications', null);

    expect($this->getJson('/api/v1/onboarding/answers')->json('data.answeredAt'))->not->toBeNull();
});

test('saving again replaces the answers, clearing what is left out', function () {
    $this->putJson('/api/v1/onboarding/answers', ['status' => 'completed', 'currency' => 'NGN', 'goal' => 'Car', 'goalAmount' => 5000000, 'notifications' => false])->assertOk();
    $this->putJson('/api/v1/onboarding/answers', ['status' => 'completed', 'currency' => 'ZAR', 'monthlyIncome' => 30000])
        ->assertOk()
        ->assertJsonPath('data.currency', 'ZAR')
        ->assertJsonPath('data.monthlyIncome', 30000)
        ->assertJsonPath('data.goal', null)
        ->assertJsonPath('data.goalAmount', null)
        ->assertJsonPath('data.notifications', null);

    expect(OnboardingAnswers::count())->toBe(1);
});

test('bad answers are refused field by field', function () {
    $this->putJson('/api/v1/onboarding/answers', [
        'status' => 'done',
        'currency' => 'XYZ',
        'monthlyIncome' => -1,
        'goalAmount' => 'lots',
        'topExpense' => str_repeat('a', 101),
        'notifications' => 'maybe',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status', 'currency', 'monthlyIncome', 'goalAmount', 'topExpense', 'notifications']);

    $this->putJson('/api/v1/onboarding/answers', [])->assertUnprocessable()->assertJsonValidationErrors('status');

    expect(OnboardingAnswers::count())->toBe(0);
});

test('one user never sees another\'s answers', function () use ($nothing) {
    $other = User::factory()->create();
    $other->onboardingAnswers()->create(['status' => 'completed', 'currency' => 'GBP', 'answered_at' => now()]);

    $this->getJson('/api/v1/onboarding/answers')->assertOk()->assertJsonPath('data', $nothing);
    $this->putJson('/api/v1/onboarding/answers', ['status' => 'skipped'])->assertOk();

    expect($other->onboardingAnswers()->value('status'))->toBe('completed')
        ->and(OnboardingAnswers::count())->toBe(2);
});

test('the answers go when the account is deleted', function () {
    $this->putJson('/api/v1/onboarding/answers', ['status' => 'completed', 'currency' => 'AED'])->assertOk();

    $this->user->delete();

    expect(OnboardingAnswers::count())->toBe(0);
});

test('an unverified user is asked to verify first', function () {
    Sanctum::actingAs(User::factory()->unverified()->create());

    $this->getJson('/api/v1/onboarding/answers')->assertForbidden();
    $this->putJson('/api/v1/onboarding/answers', ['status' => 'skipped'])->assertForbidden();
});

test('the new currencies can be chosen', function (string $code) {
    $this->putJson('/api/v1/onboarding/answers', ['status' => 'completed', 'currency' => $code])
        ->assertOk()
        ->assertJsonPath('data.currency', $code);

    $this->postJson('/api/v1/accounts', ['name' => "{$code} wallet", 'type' => 'cash', 'currency' => $code])
        ->assertCreated()
        ->assertJsonPath('data.currency', $code);
})->with(['SAR', 'AED', 'ZAR']);
