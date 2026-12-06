<?php

namespace App\Filament\App\Pages;

use App\Models\HabitAnalysis;
use BackedEnum;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Analyse des habitudes (FR-49) : le document vivant de l'utilisateur (freins,
 * leviers, hypothèses à tester, stratégies), en Markdown, que l'assistant lit
 * (FR-45). Un seul document par utilisateur, créé au premier enregistrement.
 *
 * @property-read Schema $form
 */
class AnalyseHabitudes extends Page
{
    protected static ?string $slug = 'analyse-habitudes';

    protected static ?string $title = 'Analyse des habitudes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static string|UnitEnum|null $navigationGroup = 'Mon profil';

    protected static ?string $navigationLabel = 'Analyse des habitudes';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.app.pages.analyse-habitudes';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['body' => HabitAnalysis::query()->value('body') ?? HabitAnalysis::MODELE]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                MarkdownEditor::make('body')
                    ->hiddenLabel()
                    ->required()
                    ->maxLength(20000)
                    ->toolbarButtons([['bold', 'italic', 'link'], ['heading'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                    ->helperText(function (): string {
                        $miseAJour = HabitAnalysis::query()->value('updated_at');

                        return $miseAJour === null
                            ? 'Pas encore enregistrée : complétez le plan proposé puis enregistrez.'
                            : 'Dernière mise à jour : '.Carbon::parse($miseAJour)->translatedFormat('j F Y à H:i').'.';
                    }),
            ]);
    }

    public function enregistrer(): void
    {
        $corps = (string) $this->form->getState()['body'];
        $analyse = HabitAnalysis::query()->firstOrNew();
        $analyse->body = $corps;
        $analyse->save();

        Notification::make()->success()->title('Analyse des habitudes enregistrée')->body('L\'assistant en tiendra compte dans ses prochaines réponses.')->send();
    }
}
