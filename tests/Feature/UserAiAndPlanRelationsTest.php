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

describe('changing a user’s plan', function () {
    beforeEach(function () {
        Role::findOrCreate('super_admin', 'web');
        $this->admin->givePermissionTo('ViewAny:Plan');
        $this->admin->assignRole('super_admin');
        $this->pro = Plan::where('slug', 'pro')->first();
    });

    it('lets a super admin assign a plan, and records who, why and what changed', function () {
        $this->actingAs($this->admin);

        relationManager(SubscriptionsRelationManager::class, $this->user)
            ->callTableAction('changePlan', data: ['plan_id' => $this->pro->id, 'reason' => 'Beta tester comp'])
            ->assertHasNoTableActionErrors();

        $this->user->refresh();
        expect($this->user->plan()->is($this->pro))->toBeTrue()
            ->and($this->user->plan_assigned_by)->toBe($this->admin->id)
            ->and($this->user->plan_assigned_at)->not->toBeNull();

        $entry = Activity::where('log_name', 'Billing')->sole();
        expect($entry->event)->toBe('Plan assigned')
            ->and($entry->causer->is($this->admin))->toBeTrue()
            ->and($entry->subject->is($this->user))->toBeTrue()
            ->and($entry->properties['reason'])->toBe('Beta tester comp')
            ->and($entry->attribute_changes['old'])->toMatchArray(['assigned_plan' => null, 'effective_plan' => 'Free'])
            ->and($entry->attribute_changes['attributes'])->toMatchArray(['assigned_plan' => 'Pro', 'effective_plan' => 'Pro']);
    });

    it('removes an assigned plan, back to the default, and logs that too', function () {
        app(PlanAssignment::class)->assign($this->user, $this->pro, $this->admin, 'Comp');
        $this->actingAs($this->admin);

        relationManager(SubscriptionsRelationManager::class, $this->user)
            ->assertSee('assigned by '.$this->admin->name)
            ->callTableAction('changePlan', data: ['plan_id' => 'none', 'reason' => 'Comp ended']);

        $this->user->refresh();
        expect($this->user->assigned_plan_id)->toBeNull()
            ->and($this->user->plan()->name)->toBe('Free');

        $entry = Activity::where('log_name', 'Billing')->latest('id')->first();
        expect($entry->event)->toBe('Plan assignment removed')
            ->and($entry->properties['reason'])->toBe('Comp ended')
            ->and($entry->attribute_changes['attributes'])->toMatchArray(['assigned_plan' => null, 'effective_plan' => 'Free']);
    });

    it('requires a reason', function () {
        $this->actingAs($this->admin);

        relationManager(SubscriptionsRelationManager::class, $this->user)
            ->callTableAction('changePlan', data: ['plan_id' => $this->pro->id, 'reason' => ''])
            ->assertHasTableActionErrors(['reason' => 'required']);

        expect($this->user->refresh()->assigned_plan_id)->toBeNull();
    });

    it('is not offered to admins who are not super admins', function () {
        $this->admin->removeRole('super_admin');
        $this->actingAs($this->admin);

        relationManager(SubscriptionsRelationManager::class, $this->user)
            ->assertTableActionHidden('changePlan');
    });

    it('overrides a paid subscription and stops the user buying another plan', function () {
        Plan::where('slug', 'plus')->update(['stripe_price_history' => json_encode(['price_plus'])]);
        $this->user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_9', 'stripe_status' => 'active', 'stripe_price' => 'price_plus', 'quantity' => 1]);
        app(PlanAssignment::class)->assign($this->user, $this->pro, $this->admin, 'Upgrade on us');

        expect($this->user->fresh()->plan()->name)->toBe('Pro');

        $this->actingAs($this->user)
            ->post(route('billing.checkout'), ['plan_id' => Plan::where('slug', 'plus')->value('id'), 'interval' => 'month'])
            ->assertSessionHas('error');
    });
});
