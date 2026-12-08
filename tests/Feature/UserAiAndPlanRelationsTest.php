<?php

use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\RelationManagers\AiUsageRecordsRelationManager;
use App\Filament\Resources\Users\RelationManagers\SubscriptionsRelationManager;
use App\Models\AiUsageRecord;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\PlanAssignment;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['ViewAny:AiUsageRecord', 'ViewAny:Plan'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $this->admin = User::factory()->create();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->user = User::factory()->create();
});

function relationManager(string $class, User $owner)
{
    return Livewire::test($class, ['ownerRecord' => $owner, 'pageClass' => ViewUser::class]);
}

it('lists only this user’s AI calls with their cost', function () {
    $this->admin->givePermissionTo('ViewAny:AiUsageRecord');
    $other = User::factory()->create();
    $mine = AiUsageRecord::create(['user_id' => $this->user->id, 'feature' => 'assistant', 'model' => 'claude-haiku-5-5', 'input_tokens' => 1000, 'output_tokens' => 100, 'cost_micros' => 250_000]);
    $theirs = AiUsageRecord::create(['user_id' => $other->id, 'feature' => 'statement', 'model' => 'claude-haiku-5-5', 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 1]);

    $this->actingAs($this->admin);

    relationManager(AiUsageRecordsRelationManager::class, $this->user)
        ->assertOk()
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs])
        ->assertSee('$0.2500');
});

it('hides AI usage from admins who may not see the ledger', function () {
    $this->actingAs($this->admin);

    expect(AiUsageRecordsRelationManager::canViewForRecord($this->user, ViewUser::class))->toBeFalse();
});

it('shows the user’s subscriptions with the plan behind each price', function () {
    $this->admin->givePermissionTo('ViewAny:Plan');
    Plan::where('slug', 'pro')->update(['stripe_price_history' => json_encode(['price_pro_monthly'])]); // plans are seeded by their migration
    $subscription = $this->user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_123', 'stripe_status' => 'active', 'stripe_price' => 'price_pro_monthly', 'quantity' => 1,
    ]);

    $this->actingAs($this->admin);

    relationManager(SubscriptionsRelationManager::class, $this->user)
        ->assertOk()
        ->assertCanSeeTableRecords([$subscription])
        ->assertSee('Current plan: Pro')
        ->assertSee('active');
});

it('says which plan a user without a subscription is on', function () {
    $this->admin->givePermissionTo('ViewAny:Plan');
    // Free is the default plan, seeded by the plans migration.
    $this->actingAs($this->admin);

    relationManager(SubscriptionsRelationManager::class, $this->user)
        ->assertOk()
        ->assertSee('No subscription')
        ->assertSee('On Free, the default plan.');
});

it('hides plans from admins who may not see them', function () {
    $this->actingAs($this->admin);

    expect(SubscriptionsRelationManager::canViewForRecord($this->user, ViewUser::class))->toBeFalse();
});

