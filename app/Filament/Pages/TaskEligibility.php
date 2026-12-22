<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\Task;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

final class TaskEligibility extends Page
{
    protected static ?string $slug = 'eligibilite-taches';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Éligibilité';

    protected static ?string $title = 'Quand une tâche est-elle éligible ?';

    protected ?string $subheading = 'Pour la dispense de précompte professionnel, ce qui compte n’est pas seulement le type de prestation, mais aussi la manière dont elle est réalisée.';

    protected Width|string|null $maxContentWidth = Width::SixExtraLarge;

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Task::class);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['lg' => 2])
                    ->schema([
                        Section::make('Éligible')
                            ->description('Les trois conditions doivent être réunies.')
                            ->icon(Heroicon::OutlinedCheckCircle)
                            ->iconColor('success')
                            ->schema([
                                self::bulletList([
                                    'Il s’agit de travaux immobiliers : construction, transformation, rénovation, réparation, entretien, nettoyage ou démolition d’un bien immeuble (bâtiments communaux, voiries, trottoirs, égouts, mobilier fixe, espaces verts, etc.).',
                                    'Ils sont réalisés en équipe, par au moins deux ouvriers.',
                                    'Ils ont lieu sur place (sur le chantier ou le site concerné).',
                                ]),
                            ]),
                        Section::make('Non éligible')
                            ->description('Ne rentrent pas dans la dispense :')
                            ->icon(Heroicon::OutlinedXCircle)
                            ->iconColor('danger')
                            ->schema([
                                self::bulletList([
                                    'Les tâches administratives, la préparation au dépôt, la gestion du magasin.',
                                    'Les trajets et transports seuls (livraison de matériel, conduite sans intervention sur chantier).',
                                    'Les tâches sans lien avec un immeuble (entretien des véhicules, manutention, événements, collecte des déchets, etc.).',
                                    'Le travail réalisé par un ouvrier seul.',
                                ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @param  list<string>  $items
     */
    private static function bulletList(array $items): UnorderedList
    {
        return UnorderedList::make(array_map(
            fn (string $item): Text => Text::make($item)
                ->size(TextSize::Small)
                ->color('neutral'),
            $items,
        ))
            ->columns(1)
            ->size(TextSize::Small);
    }
}
