<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Filament\Resources\Plans\PlanResource;
use App\Models\Plan;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Laravel\Cashier\Subscription;

/**
 * The user's plan history: their Cashier subscriptions and the plan each one's
 * Stripe price belongs to. Read-only, since Stripe owns subscription changes.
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
            ->description(fn () => 'Current plan: '.$user->plan()->name)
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
            ->emptyStateHeading('No subscription')
            ->emptyStateDescription(fn () => 'On '.$user->plan()->name.', the default plan.');
    }
}
