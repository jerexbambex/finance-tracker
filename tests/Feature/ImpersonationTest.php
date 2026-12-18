<?php

use App\Models\User;
use Filament\Facades\Filament;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use STS\FilamentImpersonate\Facades\Impersonation;

beforeEach(function () {
    Role::findOrCreate('admin', 'web');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->user = User::factory()->create();

    $this->actingAs($this->admin);
});

it('shares no impersonation banner data for a normal session', function () {
    $this->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('impersonating', null));
});

it('flags the impersonated user to the frontend and restores the admin on leave', function () {
    expect(Impersonation::enter($this->admin, $this->user, 'web'))->toBeTrue();

    $this->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('impersonating.email', $this->user->email)
            ->where('auth.user.id', $this->user->id));

    $this->get(route('filament-impersonate.leave'))->assertRedirect();

    $this->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('impersonating', null)
            ->where('auth.user.id', $this->admin->id));
});

it('lets a non-admin reach the panel only while being impersonated', function () {
    $panel = Filament::getPanel('admin');

    expect($this->user->canAccessPanel($panel))->toBeFalse();

    Impersonation::enter($this->admin, $this->user, 'web');

    expect($this->user->canAccessPanel($panel))->toBeTrue();
});

it('lets only super admins impersonate, and never another member of staff', function () {
    Role::findOrCreate('super_admin', 'web');
    $super = User::factory()->create();
    $super->assignRole('super_admin');

    // The panel's Impersonate action checks both (STS\FilamentImpersonate\Actions\Impersonate).
    expect($this->admin->canImpersonate())->toBeFalse()
        ->and($super->canImpersonate())->toBeTrue()
        ->and($this->user->canBeImpersonated())->toBeTrue()
        ->and($this->admin->canBeImpersonated())->toBeFalse()
        ->and($super->canBeImpersonated())->toBeFalse();
});

it('records who impersonated whom', function () {
    Impersonation::enter($this->admin, $this->user, 'web');
    $this->get(route('filament-impersonate.leave'));

    $logged = Activity::whereIn('event', ['Impersonation started', 'Impersonation ended'])->get();

    expect($logged->pluck('event')->sort()->values()->all())->toBe(['Impersonation ended', 'Impersonation started'])
        ->and($logged->every(fn (Activity $activity) => $activity->causer_id === $this->admin->id && $activity->subject_id === $this->user->id))->toBeTrue();
});
