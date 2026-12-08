<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('the checklist is shown until it is dismissed', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/onboarding')->assertOk()->assertJsonStructure(['data' => ['steps']]);
    $this->postJson('/api/v1/onboarding/dismiss')->assertOk()->assertJsonPath('data', null);
    $this->getJson('/api/v1/onboarding')->assertOk()->assertJsonPath('data', null);
});
