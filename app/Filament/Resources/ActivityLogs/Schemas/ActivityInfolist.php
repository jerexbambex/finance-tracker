<?php

namespace App\Filament\Resources\ActivityLogs\Schemas;

use App\Filament\Resources\ActivityLogs\Tables\ActivitiesTable;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

class ActivityInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                Section::make()
                    ->columnSpan(3)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('causer.name')
                            ->label('User')
                            ->placeholder('-'),

                        TextEntry::make('subject_type')
                            ->label('Subject')
                            ->placeholder('-')
                            ->formatStateUsing(fn (?string $state, Activity $record): string => ActivitiesTable::subjectLabel($state, $record)),

                        TextEntry::make('description')
                            ->columnSpanFull(),
                    ]),

                Section::make()
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('log_name')
                            ->label('Type')
                            ->formatStateUsing(fn (?string $state): string => $state ? ActivitiesTable::logLabel($state) : '-'),

                        TextEntry::make('event')
                            ->placeholder('-')
                            ->formatStateUsing(fn (?string $state): string => $state ? ucwords($state) : '-'),

                        TextEntry::make('created_at')
                            ->label('Logged At')
                            ->dateTime('d/m/Y H:i:s'),
                    ]),

                Section::make()
                    ->columns()
                    ->columnSpan(4)
                    ->visible(fn (Activity $record): bool => filled($record->properties?->all()) || filled($record->attribute_changes?->all()))
                    ->schema(fn (Activity $record): array => array_values(array_filter([
                        self::entry('properties', 'Properties', $record->properties)?->columnSpanFull(),
                        self::entry('old', 'Old', collect($record->attribute_changes?->get('old'))),
                        self::entry('attributes', 'New', collect($record->attribute_changes?->get('attributes'))),
                    ]))),
            ]);
    }

    /**
     * Key-value entries only render scalars: nested values (arrays, JSON
     * casts) are shown as JSON so one odd attribute can't break the page.
     */
    private static function entry(string $name, string $label, ?Collection $values): ?KeyValueEntry
    {
        if (blank($values?->all())) {
            return null;
        }

        return KeyValueEntry::make($name)
            ->label($label)
            ->state($values->map(fn ($value) => is_scalar($value) || $value === null ? $value : json_encode($value))->all());
    }
}
