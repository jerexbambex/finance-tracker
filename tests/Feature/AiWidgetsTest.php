<?php

use App\Filament\Resources\AiUsageRecords\Pages\ListAiUsageRecords;
use App\Filament\Widgets\AiSpendTrend;
use App\Filament\Widgets\AiStatsOverview;
use App\Filament\Widgets\TopAiUsers;
use App\Models\AiUsageRecord;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Cache::flush();
    Permission::findOrCreate('ViewAny:AiUsageRecord', 'web');
    $this->admin = User::factory()->create();
    $this->admin->givePermissionTo('ViewAny:AiUsageRecord');
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->heavy = User::factory()->create(['name' => 'Heavy User']);
    $light = User::factory()->create(['name' => 'Light User']);
    foreach ([[$this->heavy, 'assistant', 300_000], [$this->heavy, 'statement', 100_000], [$light, 'insights', 500]] as [$user, $feature, $cost]) {
        AiUsageRecord::create(['user_id' => $user->id, 'feature' => $feature, 'model' => 'claude-haiku-5-5', 'input_tokens' => 1000, 'output_tokens' => 100, 'cache_read_tokens' => 500, 'cost_micros' => $cost]);
    }
});

it('shows this month’s AI spend, tokens and users', function () {
    $this->actingAs($this->admin);

    Livewire::test(AiStatsOverview::class)
        ->assertOk()
        ->assertSee('$0.40')     // 300,000 + 100,000 + 500 micros
        ->assertSee('3.3K')      // 3,000 in + 300 out
        ->assertSee('50% from cache');
});

it('charts daily cost by feature', function () {
    $this->actingAs($this->admin);

    Livewire::test(AiSpendTrend::class)->assertOk();
});

it('ranks users by AI cost, with their share of the plan allowance', function () {
    $this->actingAs($this->admin);

    Livewire::test(TopAiUsers::class)
        ->assertOk()
        ->assertSeeInOrder(['Heavy User', 'Light User'])
        ->assertSee('80%'); // $0.40 of the Free plan’s $0.50
});

it('is only shown to admins who may see AI costs', function () {
    $this->actingAs(User::factory()->create());

    expect(AiStatsOverview::canView())->toBeFalse()
        ->and(AiSpendTrend::canView())->toBeFalse()
        ->and(TopAiUsers::canView())->toBeFalse();

    $this->actingAs($this->admin);
    expect(AiStatsOverview::canView())->toBeTrue();
});

it('shows the overview above the list of AI calls', function () {
    $this->admin->givePermissionTo(Permission::findOrCreate('View:AiUsageRecord', 'web'));
    Role::findOrCreate('admin', 'web');
    $this->admin->assignRole('admin');
    $this->actingAs($this->admin);

    Livewire::test(ListAiUsageRecords::class)
        ->assertOk()
        ->assertSeeLivewire(AiStatsOverview::class)
        ->assertSeeLivewire(AiSpendTrend::class)
        ->assertSeeLivewire(TopAiUsers::class);
});
