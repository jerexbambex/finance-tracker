<?php

use App\Ai\Agents\SpendingInsights;
use App\Filament\Resources\Plans\Pages\EditPlan;
use App\Filament\Resources\Plans\Pages\ListPlans;
use App\Jobs\ExtractPdfStatement;
use App\Jobs\GenerateAiInsights;
use App\Models\AiUsageRecord;
use App\Models\Plan;
use App\Models\StatementRead;
use App\Models\User;
use App\Services\AiUsage;
use App\Services\Statements\PageCounter;
use App\Services\Statements\PdfStatementExtractor;
use App\Services\Statements\UnreadableStatement;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    // Spend estimates below are worked out at Opus prices.
    config(['services.anthropic.statement_model' => 'claude-opus-5-5']);
    $this->extractor = Mockery::mock(PdfStatementExtractor::class);
    $this->extractor->shouldReceive('countTokens')->andReturn(8000)->byDefault();
    $this->extractor->shouldReceive('extract')->andReturn([
        'rows' => [PdfStatementExtractor::HEADERS, ['2026-12-03', 'POS Shoprite', '4500.00', '', '']],
        'reconciles' => true, 'currency' => 'NGN', 'model' => 'claude-opus-5-5', 'input_tokens' => 8000, 'output_tokens' => 3000,
    ])->byDefault();
    app()->instance(PdfStatementExtractor::class, $this->extractor);

    $this->pages = Mockery::mock(PageCounter::class);
    $this->pages->shouldReceive('count')->andReturn(4)->byDefault();
    app()->instance(PageCounter::class, $this->pages);

    $this->user = User::factory()->create(['base_currency' => 'NGN']);
});

function limitsPdf(string $body = 'statement'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.7\n{$body}\n%%EOF");
}

function previewPdf(User $user, UploadedFile $file)
{
    return test()->actingAs($user)->post(route('import.preview'), ['file' => $file], ['Accept' => 'application/json']);
}

test('everyone without a subscription is on the default Free plan', function () {
    expect($this->user->plan()->slug)->toBe('free')
        ->and($this->user->plan()->pdf_reads_per_month)->toBe(3);
});

test('a subscriber gets the plan behind their Stripe price, including an old price', function () {
    Plan::where('slug', 'plus')->first()->forceFill(['stripe_price_history' => ['price_old_plus', 'price_new_plus']])->save();
    $this->user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_1', 'stripe_status' => 'active', 'stripe_price' => 'price_old_plus']);

    expect($this->user->fresh()->plan()->slug)->toBe('plus');
});

test('a lapsed subscription falls back to Free', function () {
    Plan::where('slug', 'plus')->first()->forceFill(['stripe_price_history' => ['price_plus']])->save();
    $this->user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_1', 'stripe_status' => 'canceled', 'stripe_price' => 'price_plus', 'ends_at' => now()->subDay()]);

    expect($this->user->fresh()->plan()->slug)->toBe('free');
});

test('the Free plan reads three PDFs a month, then refuses before calling Claude', function () {
    foreach (['a', 'b', 'c'] as $body) {
        previewPdf($this->user, limitsPdf($body))->assertStatus(202);
    }
    expect(StatementRead::where('status', StatementRead::DONE)->count())->toBe(3);

    Queue::fake();
    previewPdf($this->user, limitsPdf('d'))
        ->assertUnprocessable()
        ->assertJsonPath('errors.plan.0', 'plan_reads');
    Queue::assertNothingPushed();

    // Next month, the allowance is back.
    $this->travel(1)->months();
    previewPdf($this->user, limitsPdf('d'))->assertStatus(202);
});

test('uploading a statement already read does not use another read', function () {
    $pdf = limitsPdf();
    previewPdf($this->user, $pdf)->assertStatus(202);
    previewPdf($this->user, $pdf)->assertOk();
    previewPdf($this->user, $pdf)->assertOk();

    expect(StatementRead::count())->toBe(1);
});

test('a statement longer than the plan allows is refused, so merging statements does not work', function () {
    $this->pages->shouldReceive('count')->andReturn(25);
    $this->extractor->shouldNotReceive('extract');

    previewPdf($this->user, limitsPdf())
        ->assertUnprocessable()
        ->assertJsonPath('errors.plan.0', 'plan_pages');
    expect(StatementRead::count())->toBe(0);
});

test('a statement that would cost more than the plan has left this month is refused', function () {
    // 8 pages by count, but packed: 200k input tokens is about $2.20 on Opus with output.
    $this->pages->shouldReceive('count')->andReturn(8);
    $this->extractor->shouldReceive('countTokens')->andReturn(200_000);
    $this->extractor->shouldNotReceive('extract');

    previewPdf($this->user, limitsPdf())
        ->assertUnprocessable()
        ->assertJsonPath('errors.plan.0', 'plan_budget');
});

test('when pages and tokens cannot be counted, the longest statement the plan allows is assumed', function () {
    $this->pages->shouldReceive('count')->andReturn(null);
    $this->extractor->shouldReceive('countTokens')->andReturn(null);
    Queue::fake();

    previewPdf($this->user, limitsPdf())->assertStatus(202);

    // Free: 10 pages at the per-page estimate.
    expect(StatementRead::first()->input_tokens)->toBe(10 * AiUsage::TOKENS_PER_PAGE_ESTIMATE);
});

test('a finished read records its actual tokens and cost', function () {
    previewPdf($this->user, limitsPdf())->assertStatus(202);

    $read = StatementRead::sole();
    expect($read->status)->toBe(StatementRead::DONE)
        ->and($read->input_tokens)->toBe(8000)
        ->and($read->output_tokens)->toBe(3000)
        // 8000 × $4/M + 3000 × $20/M = $0.092
        ->and($read->cost_micros)->toBe(92_000);
});

test('an unreadable statement costs spend but not a read; an API failure costs neither', function () {
    $this->extractor->shouldReceive('extract')->andThrow(new UnreadableStatement('no transactions'));
    previewPdf($this->user, limitsPdf('a'))->assertStatus(202);

    expect(StatementRead::sole()->status)->toBe(StatementRead::FAILED)
        ->and(app(AiUsage::class)->readsThisMonth($this->user))->toBe(0)
        ->and(app(AiUsage::class)->spentThisMonth($this->user))->toBeGreaterThan(0);

    // A job that failed outright (API down) gives its reservation back.
    $read = StatementRead::create(['user_id' => $this->user->id, 'model' => 'claude-opus-5-5', 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 1]);
    (new ExtractPdfStatement($this->user->id, 'hash', 'content', 'statement-imports/x.pdf', $read->id))->failed(new RuntimeException('API down'));
    expect(StatementRead::find($read->id))->toBeNull();
});

test('the app-wide monthly budget pauses PDF reading for everyone', function () {
    config(['services.anthropic.monthly_budget_usd' => 1]);
    AiUsageRecord::create(['user_id' => User::factory()->create()->id, 'feature' => 'assistant', 'model' => 'claude-opus-5-5', 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 990_000]);

    previewPdf($this->user, limitsPdf())
        ->assertUnprocessable()
        ->assertJsonMissingPath('errors.plan');
    expect(StatementRead::count())->toBe(0);
});

test('CSV imports are never limited', function () {
    Plan::query()->update(['pdf_reads_per_month' => 0, 'monthly_ai_budget_cents' => 0]);
    $csv = UploadedFile::fake()->createWithContent('s.csv', "Date,Description,Amount\n2026-12-01,Coffee,-4.50\n");

    $this->actingAs($this->user)->post(route('import.preview'), ['file' => $csv])->assertOk();
});

test('costs use the model price, and an unknown model the dearest one', function () {
    $usage = app(AiUsage::class);

    expect($usage->costMicros('claude-haiku-5-5', 100_000, 0))->toBe(10_000)
        ->and($usage->costMicros('anthropic.claude-opus-5-5', 1_000_000, 0))->toBe(4_000_000)
        ->and($usage->costMicros('claude-new-model', 0, 1_000_000))->toBe(20_000_000);
});

test('the billing page shows plans in naira for naira users, with this month\'s usage', function () {
    $this->actingAs($this->user)->get('/settings/billing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/billing')
            ->where('currency', 'NGN')
            ->has('plans', 3)
            ->where('plans.1.price_month', 150000)
            ->where('usage.reads_limit', 3)
            ->where('billingAvailable', false));
});

test('checkout is refused cleanly while Stripe is not set up', function () {
    $plus = Plan::where('slug', 'plus')->first();

    $this->actingAs($this->user)->post('/settings/billing/checkout', ['plan_id' => $plus->id, 'interval' => 'month'])
        ->assertRedirect()
        ->assertSessionHas('error');
});

test('admins with the permission can list and edit plans; plans cannot be deleted', function () {
    Role::findOrCreate('admin', 'web');
    foreach (['ViewAny:Plan', 'View:Plan', 'Update:Plan'] as $name) {
        Permission::findOrCreate($name, 'web');
    }
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $admin->givePermissionTo(['ViewAny:Plan', 'View:Plan', 'Update:Plan']);
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(ListPlans::class)->assertOk()->assertCanSeeTableRecords(Plan::all());

    $plus = Plan::where('slug', 'plus')->first();
    Livewire::test(EditPlan::class, ['record' => $plus->getRouteKey()])
        ->assertSchemaStateSet(['price_ngn_monthly' => 1500])
        ->fillForm(['price_ngn_monthly' => 1800, 'pdf_reads_per_month' => 20, 'is_default' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    $plus->refresh();
    expect($plus->price_ngn_monthly)->toBe(180000)
        ->and($plus->pdf_reads_per_month)->toBe(20)
        ->and($admin->can('delete', $plus))->toBeFalse()
        // Only one default plan.
        ->and(Plan::where('is_default', true)->pluck('slug')->all())->toBe(['plus']);
});

test('a read that does not add up is read again by the fallback model, and both reads are costed', function () {
    config(['services.anthropic.statement_model' => 'claude-haiku-5-5', 'services.anthropic.statement_fallback_model' => 'claude-sonnet-5-5']);
    $read = fn (string $model, ?bool $reconciles) => [
        'rows' => [PdfStatementExtractor::HEADERS], 'reconciles' => $reconciles, 'currency' => 'CAD',
        'model' => $model, 'input_tokens' => 9000, 'output_tokens' => 3000,
        'reads' => [['model' => $model, 'input_tokens' => 9000, 'output_tokens' => 3000]],
    ];

    $extractor = Mockery::mock(PdfStatementExtractor::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $extractor->shouldReceive('readWith')->with('claude-haiku-5-5', Mockery::any(), Mockery::any(), Mockery::any())->once()->andReturn($read('claude-haiku-5-5', false));
    $extractor->shouldReceive('readWith')->with('claude-sonnet-5-5', Mockery::any(), Mockery::any(), Mockery::any())->once()->andReturn($read('claude-sonnet-5-5', true));

    $result = $extractor->extract('%PDF');
    expect($result['model'])->toBe('claude-sonnet-5-5')
        ->and($result['reconciles'])->toBeTrue()
        ->and($result['reads'])->toHaveCount(2)
        ->and($result['input_tokens'])->toBe(18000);

    // The job charges both reads at their own model's price.
    $this->extractor->shouldReceive('extract')->andReturn($result);
    previewPdf($this->user, limitsPdf())->assertStatus(202);
    $usage = app(AiUsage::class);
    expect(StatementRead::sole()->cost_micros)
        ->toBe($usage->costMicros('claude-haiku-5-5', 9000, 3000) + $usage->costMicros('claude-sonnet-5-5', 9000, 3000));
});

test('a read that adds up is not read again', function () {
    $extractor = Mockery::mock(PdfStatementExtractor::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $extractor->shouldReceive('readWith')->once()->andReturn([
        'rows' => [PdfStatementExtractor::HEADERS], 'reconciles' => null, 'currency' => null, 'model' => 'claude-haiku-5-5',
        'input_tokens' => 1, 'output_tokens' => 1, 'reads' => [['model' => 'claude-haiku-5-5', 'input_tokens' => 1, 'output_tokens' => 1]],
    ]);

    expect($extractor->extract('%PDF')['reads'])->toHaveCount(1);
});

test('tokens read from the prompt cache are charged at a tenth, cache writes at 1.25×', function () {
    $usage = app(AiUsage::class);

    // Haiku $0.10/M input: 1,000 uncached + 2,000 read at 0.1× (200) + 1,000 written at 1.25× (1,250) = 2,450 token-equivalents.
    expect($usage->costMicros('claude-haiku-5-5', 4000, 0, 2000, 1000))->toBe(245);
});

test('spending insights are generated by a metered agent and share the plan allowance', function () {
    SpendingInsights::fake(['- Food is your biggest category.']);

    (new GenerateAiInsights($this->user))->handle();
    SpendingInsights::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'NGN'));

    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => 0]);
    $this->actingAs($this->user)->postJson('/insights/ai')
        ->assertStatus(429)
        ->assertJsonPath('status', 'limit_reached');
});

test('every page shares the AI allowance meter as a share, never in dollars', function () {
    AiUsageRecord::create(['user_id' => $this->user->id, 'feature' => 'assistant', 'model' => 'claude-haiku-5-5', 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 100_000]);
    $budgetCents = $this->user->plan()->monthly_ai_budget_cents;

    $meter = $this->actingAs($this->user)->get('/dashboard')->assertOk()->inertiaProps('aiUsage');

    expect($meter)->toHaveKeys(['plan', 'free', 'used_ratio', 'resets_on'])
        ->and($meter['used_ratio'])->toEqual(round(min(1, 10 / $budgetCents), 4))
        ->and($meter['resets_on'])->toBe(now($this->user->timezone ?: 'UTC')->addMonthNoOverflow()->startOfMonth()->toDateString())
        ->and(json_encode($meter))->not->toContain('cost');
});
