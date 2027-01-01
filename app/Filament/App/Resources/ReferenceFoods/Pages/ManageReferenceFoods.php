<?php

namespace App\Filament\App\Resources\ReferenceFoods\Pages;

use App\Enums\OrigineAliment;
use App\Filament\App\Resources\ReferenceFoods\ReferenceFoodResource;
use App\Models\ReferenceFood;
use App\Services\ListeAliments;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * Table de référence : ajout, correction et suppression en fenêtre modale ; un
 * onglet par table à afficher (FR-79).
 */
class ManageReferenceFoods extends ManageRecords
{
    protected static string $resource = ReferenceFoodResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'ma-table' => Tab::make('Ma table'),
            'officielle' => Tab::make('Table officielle'),
            'les-deux' => Tab::make('Les deux'),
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
            'les-deux' => [OrigineAliment::Personnelle, OrigineAliment::Officielle],
            default => [OrigineAliment::Personnelle],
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

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Ajouter un aliment')->createAnother(false),
        ];
    }
}
