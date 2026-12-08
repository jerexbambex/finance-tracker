<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Filament\Resources\Plans\PlanResource;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\PlanAssignment;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Laravel\Cashier\Subscription;

/**
 * The user's plan: their Cashier subscriptions and the plan each one's Stripe
 * price belongs to (read-only, since Stripe owns those), plus a super-admin
 * action to assign a plan outside Stripe. See PlanAssignment for the audit.
 */
class SubscriptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'subscriptions';

    protected static ?string $title = 'Plan';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('ViewAny:Plan');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        /** @var User $user */
        $user = $this->getOwnerRecord();
        $plans = [];
        $planFor = function (Subscription $subscription) use (&$plans): ?Plan {
            $price = $subscription->stripe_price;

            return $plans[$price ?? ''] ??= Plan::forStripePrice($price);
        };

        return $table
            ->description(fn () => $this->currentPlanText($user))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('plan')
                    ->label('Plan')
                    ->state(fn (Subscription $record) => $planFor($record)?->name ?? 'Unknown price')
                    ->url(fn (Subscription $record) => ($plan = $planFor($record)) && auth()->user()?->can('Update:Plan')
                        ? PlanResource::getUrl('edit', ['record' => $plan])
                        : null),
                TextColumn::make('stripe_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active', 'trialing' => 'success',
                        'past_due', 'incomplete' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')->label('Started')->date()->sortable(),
                TextColumn::make('trial_ends_at')->label('Trial ends')->date()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ends_at')->label('Ends')->date()->placeholder('—'),
                TextColumn::make('stripe_id')->label('Stripe ID')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([$this->changePlanAction($user)])
            ->emptyStateHeading('No subscription')
            ->emptyStateDescription(fn () => $user->assigned_plan_id ? 'The assigned plan applies.' : 'On '.$user->plan()->name.', the default plan.');
    }

    private function currentPlanText(User $user): string
    {
        $text = 'Current plan: '.$user->plan()->name;

        if ($user->assigned_plan_id) {
            $by = $user->planAssignedBy?->name ?? 'a former admin';
            $text .= " (assigned by {$by}, {$user->plan_assigned_at?->toFormattedDateString()}; overrides any subscription)";
        }

        return $text;
    }

    private function changePlanAction(User $user): Action
    {
        $canChange = fn (): bool => (bool) auth()->user()?->hasRole('super_admin');

        return Action::make('changePlan')
            ->label('Change plan')
            ->icon('heroicon-o-arrows-right-left')
            ->visible($canChange)
            ->authorize($canChange)
            ->modalDescription(fn () => 'Assigns a plan without Stripe: no charge, and it overrides any subscription until removed. Every change is recorded in the Activity Log.'
                .($user->subscription('default')?->valid()
                    ? ' This user has a paid subscription, which keeps billing them; cancel it in Stripe if they shouldn’t pay.'
                    : ''))
            ->fillForm(fn () => ['plan_id' => $user->assigned_plan_id ?? 'none'])
            ->schema([
                Select::make('plan_id')
                    ->label('Plan')
                    ->options(fn () => ['none' => 'No assigned plan (use subscription or default)']
                        + Plan::where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all())
                    ->required(),
                Textarea::make('reason')
                    ->label('Reason')
                    ->helperText('Kept in the Activity Log with the change.')
                    ->required()
                    ->maxLength(500),
            ])
            ->action(function (array $data, PlanAssignment $assignment) use ($user) {
                $plan = $data['plan_id'] === 'none' ? null : Plan::where('is_active', true)->findOrFail($data['plan_id']);

                $assignment->assign($user, $plan, auth()->user(), $data['reason']);

                Notification::make()
                    ->title($plan ? "{$user->name} is now on {$plan->name}" : "Removed {$user->name}’s assigned plan")
                    ->success()
                    ->send();
            });
    }
}
