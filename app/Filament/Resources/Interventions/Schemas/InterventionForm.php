<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Schemas;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\User;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

final class InterventionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Demande')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('Intitulé')
                            ->required()
                            ->minLength(5)
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('description')
                            ->label('Description')
                            ->required()
                            ->rows(5)
                            ->columnSpanFull(),
                        Select::make('category_id')
                            ->label('Catégorie')
                            ->relationship('category', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->default(fn (): ?int => Category::query()->where('name', 'Intervention')->value('id'))
                            ->required()
                            ->native(false),
                        Select::make('priority_id')
                            ->label('Priorité')
                            ->relationship('priority', 'name', fn (Builder $query): Builder => $query->orderBy('level'))
                            ->default(fn (): ?int => Priority::query()->where('name', 'Normal')->value('id'))
                            ->required()
                            ->native(false),
                        self::statusField(),
                        Select::make('domain_id')
                            ->label('Type')
                            ->relationship('domain', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->searchable()
                            ->preload(),
                        Select::make('building_id')
                            ->label('Bâtiment')
                            ->relationship('building', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->searchable()
                            ->preload(),
                        Select::make('service_id')
                            ->label('Service')
                            ->relationship('service', 'name', fn (Builder $query): Builder => $query->orderBy('name')),
                        DatePicker::make('introduced_on')
                            ->label("Date d'introduction")
                            ->default(now())
                            ->required()
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('reminder_on')
                            ->label('Date de rappel')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ]),
                Section::make('Affectation')
                    ->columns(2)
                    ->schema([
                        Textarea::make('assignment')
                            ->label('Affectation')
                            ->rows(3)
                            ->columnSpanFull(),
                        DatePicker::make('execution_on')
                            ->label('À réaliser à partir du')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('submitted_on')
                            ->label('Soumis le')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        Toggle::make('is_transmitted')
                            ->label('Transmis'),
                        Toggle::make('is_assigned_to_private')
                            ->label('Affecté à un privé'),
                        Toggle::make('needs_visit')
                            ->label("Besoin d'une visite")
                            ->helperText('Une visite sur place est nécessaire'),
                    ]),
                Section::make('Solution et coûts')
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(fn (string $operation): bool => $operation === 'create')
                    ->schema([
                        Textarea::make('solution')
                            ->label('Solution')
                            ->rows(4)
                            ->columnSpanFull(),
                        DatePicker::make('solved_on')
                            ->label('Date de solution')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        TextInput::make('labour_cost')
                            ->label("Coût main d'œuvre")
                            ->numeric()
                            ->step(0.01)
                            ->minValue(0)
                            ->maxValue(9999999.99)
                            ->prefix('€'),
                        TextInput::make('material_cost')
                            ->label('Coût matériel')
                            ->numeric()
                            ->step(0.01)
                            ->minValue(0)
                            ->maxValue(9999999.99)
                            ->prefix('€'),
                    ]),
            ]);
    }

    /**
     * Admin/Redacteur may pick any status; others only the initial one or the record's current one.
     */
    public static function canPickAnyStatus(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasAnyRole(Role::Admin, Role::Redacteur);
    }

    private static function statusField(): Select
    {
        return Select::make('status_id')
            ->label('État')
            ->relationship(
                'status',
                'name',
                fn (Builder $query, ?Intervention $record): Builder => $query
                    ->when(! self::canPickAnyStatus(), fn (Builder $query): Builder => $query->where(
                        fn (Builder $query): Builder => $query
                            ->where('is_initial', true)
                            ->when($record, fn (Builder $query, Intervention $record): Builder => $query->orWhereKey($record->status_id)),
                    ))
                    ->orderBy('position'),
            )
            ->default(fn (): ?int => Status::query()->where('is_initial', true)->value('id'))
            ->required()
            ->native(false)
            ->rules([
                fn (?Intervention $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (self::canPickAnyStatus()) {
                        return;
                    }

                    $allowed = Status::query()->where('is_initial', true)->pluck('id')
                        ->push($record?->status_id)
                        ->filter()
                        ->map(fn (mixed $id): int => (int) $id);

                    if (! $allowed->contains((int) $value)) {
                        $fail("Vous ne pouvez choisir que l'état initial.");
                    }
                },
            ]);
    }
}
