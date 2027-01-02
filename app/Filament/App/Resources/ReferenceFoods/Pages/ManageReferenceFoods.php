<?php

namespace App\Filament\App\Resources\ReferenceFoods\Pages;

use App\Enums\OrigineAliment;
use App\Filament\App\Actions\ScanAliment;
use App\Filament\App\Resources\ReferenceFoods\Actions\ProposerNutriments;
use App\Filament\App\Resources\ReferenceFoods\ReferenceFoodResource;
use App\Models\ReferenceFood;
use App\Services\ListeAliments;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Livewire\Attributes\Locked;

/**
 * Table de référence : ajout, correction et suppression en fenêtre modale ; un
 * onglet par table à afficher (FR-79).
 */
class ManageReferenceFoods extends ManageRecords
{
    protected static string $resource = ReferenceFoodResource::class;

    /**
     * Valeurs que l'utilisateur a refusées ou que l'assistant n'a pas su donner,
     * à ne pas reproposer pendant cette visite.
     *
     * @var list<string>
     */
    #[Locked]
    public array $nutrimentsEcartes = [];

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'les-deux' => Tab::make('Les deux'),
            'ma-table' => Tab::make('Ma table'),
            'officielle' => Tab::make('Table officielle'),
        ];
    }

    /**
     * Tables affichées par l'onglet choisi.
     *
     * @return list<OrigineAliment>
     */
    public function origines(): array
    {
        return match ($this->activeTab) {
            'officielle' => [OrigineAliment::Officielle],
            'ma-table' => [OrigineAliment::Personnelle],
            default => [OrigineAliment::Personnelle, OrigineAliment::Officielle],
        };
    }

    /**
     * Retrouve l'aliment d'une action même si la liste affichée a changé entre-temps.
     */
    protected function resolveTableRecord(?string $key): ?ReferenceFood
    {
        return $key === null ? null : ListeAliments::trouver((int) $key);
    }

    /**
     * Une recherche ou un filtre réduit la liste.
     */
    public function estFiltree(): bool
    {
        return filled($this->getTableSearch()) || filled($this->tableFilters['par_portion']['value'] ?? null);
    }

    /**
     * Ouverte par le scan d'un code inconnu ; sans bouton à elle.
     */
    public function produitScanneAction(): Action
    {
        return ScanAliment::nouveau(fn () => null);
    }

    protected function getHeaderActions(): array
    {
        return [
            ScanAliment::scanner(fn (ReferenceFood $aliment) => $this->replaceMountedAction('edit', [], ['table' => true, 'recordKey' => (string) $aliment->id])),
            ProposerNutriments::make(),
            CreateAction::make()->label('Ajouter un aliment')->createAnother(false),
        ];
    }
}
