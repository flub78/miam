<?php

namespace App\Filament\App\Resources\JournalEntries;

use App\Filament\App\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Models\JournalEntry;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Journal de suivi (FR-47, FR-48) : décisions et constats datés, le plus récent
 * en premier, saisis ou issus d'un bilan. Isolation par le global scope du
 * modèle et `JournalEntryPolicy` (FR-5).
 */
class JournalEntryResource extends Resource
{
    protected static ?string $model = JournalEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Suivi';

    protected static ?string $navigationLabel = 'Journal';

    protected static ?string $modelLabel = 'entrée de journal';

    protected static ?string $pluralModelLabel = 'Journal de suivi';

    protected static ?string $slug = 'journal';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                DatePicker::make('entered_on')
                    ->label('Date')
                    ->default(now())
                    ->maxDate(now()->endOfDay())
                    ->required()
                    ->validationMessages(['before_or_equal' => 'Une entrée ne peut pas être datée dans le futur.']),
                Textarea::make('body')
                    ->label('Texte')
                    ->placeholder('Ex. : je remplace le goûter sucré par un fruit pendant deux semaines')
                    ->rows(8)
                    ->required()
                    ->maxLength(5000),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderByDesc('entered_on')->orderByDesc('id'))
            ->emptyStateHeading('Journal vide')
            ->emptyStateDescription('Notez une décision ou un constat ; chaque bilan y ajoute aussi ses conclusions.')
            ->columns([
                TextColumn::make('entered_on')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->description(fn (JournalEntry $entree): ?string => $entree->review_id === null ? null : 'Bilan')
                    ->verticallyAlignStart(),
                TextColumn::make('body')
                    ->label('Texte')
                    ->formatStateUsing(fn (string $state): string => nl2br(e($state)))
                    ->html()
                    ->wrap()
                    ->searchable(),
                TextColumn::make('regularite')
                    ->label('Saisies sur 7 jours')
                    ->state(fn (JournalEntry $entree): string => $entree->regularite())
                    ->visibleFrom('md')
                    ->verticallyAlignStart(),
            ])
            ->recordActions([
                EditAction::make()->button()->labeledFrom('md'),
                DeleteAction::make()->button()->labeledFrom('md'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageJournalEntries::route('/'),
        ];
    }
}
