<?php

namespace App\Filament\Resources\ActivityLogs\Tables;

use App\Filament\Resources\ActivityLogs\ActivityResource;
use App\Services\Billing\PlanAssignment;
use App\Support\ActivityLog\LoginActivityLogger;
use App\Support\ActivityLog\NotificationActivityLogger;
use App\Support\ActivityLog\ResourceActivityObserver;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

class ActivitiesTable
{
    /**
     * Badge colour per log name. The default log holds what models using
     * LogsActivity (User, Account, Transaction) record about themselves.
     *
     * @return array<string, string>
     */
    public static function logColors(): array
    {
        return [
            ResourceActivityObserver::LOG_NAME => 'success',
            config('activitylog.default_log_name') => 'warning',
            LoginActivityLogger::LOG_NAME => 'danger',
            NotificationActivityLogger::LOG_NAME => 'gray',
            PlanAssignment::LOG_NAME => 'info',
        ];
    }

    public static function logLabel(?string $logName): string
    {
        return $logName === config('activitylog.default_log_name') ? 'Model' : ucwords((string) $logName);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('log_name')
                    ->label('Type')
                    ->badge()
                    ->color(fn (?string $state): string => self::logColors()[$state] ?? 'primary')
                    ->formatStateUsing(fn (?string $state): string => self::logLabel($state))
                    ->sortable(),

                TextColumn::make('event')
                    ->sortable(),

                TextColumn::make('description')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->wrap(),

                TextColumn::make('subject_type')
                    ->label('Subject')
                    ->formatStateUsing(fn (?string $state, Activity $record): string => self::subjectLabel($state, $record)),

                TextColumn::make('causer.name')
                    ->label('User'),

                TextColumn::make('created_at')
                    ->label('Logged At')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([ViewAction::make()])
            ->toolbarActions([])
            ->filters([
                SelectFilter::make('log_name')
                    ->label('Type')
                    ->options(fn (): array => collect(self::logColors())
                        ->keys()
                        ->mapWithKeys(fn (string $logName) => [$logName => self::logLabel($logName)])
                        ->all()),

                SelectFilter::make('subject_type')
                    ->label('Subject type')
                    ->options(fn (): array => self::subjectTypeOptions()),

                self::changeFilter('old_values', 'old', 'Old'),
                self::changeFilter('new_values', 'attributes', 'New'),

                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('logged_at')
                            ->label('Logged At')
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['logged_at'] ?? null,
                        fn (Builder $query, $date): Builder => $query->whereDate('created_at', $date),
                    )),
            ]);
    }

    public static function subjectLabel(?string $type, Activity $record): string
    {
        return $type ? Str::of($type)->afterLast('\\')->headline().' # '.$record->subject_id : '-';
    }

    /**
     * Search one side of the tracked changes ("old" or "attributes") for a key
     * or value. Filament defers filters, so until one is applied its state is
     * an empty array: every read here tolerates a missing key.
     */
    private static function changeFilter(string $name, string $side, string $label): Filter
    {
        return Filter::make($name)
            ->schema([
                TextInput::make('value')
                    ->label($label)
                    ->hint('Can be key or value'),
            ])
            ->indicateUsing(fn (array $data): ?string => filled($data['value'] ?? null)
                ? "{$label} attribute or value: {$data['value']}"
                : null)
            ->query(fn (Builder $query, array $data): Builder => $query->when(
                $data['value'] ?? null,
                fn (Builder $query, string $value): Builder => $query->where("attribute_changes->{$side}", 'like', "%{$value}%"),
            ));
    }

    /**
     * @return array<class-string, string>
     */
    private static function subjectTypeOptions(): array
    {
        return collect(Filament::getResources())
            ->reject(fn (string $resource) => $resource === ActivityResource::class)
            ->mapWithKeys(fn (string $resource) => [
                $resource::getModel() => Str::of(class_basename($resource::getModel()))->headline()->toString(),
            ])
            ->all();
    }
}
