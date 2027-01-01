<?php

namespace App\Filament\App\Resources\Meals\Pages;

use App\Filament\App\Pages\TableauDeBord;
use App\Filament\App\Resources\Meals\Concerns\DiscuteDuRepas;
use App\Filament\App\Resources\Meals\MealResource;
use App\Models\Meal;
use App\Services\MealRecorder;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Correction d'un repas (FR-20) ; mêmes effets qu'à la création.
 */
class EditMeal extends EditRecord
{
    use DiscuteDuRepas;

    protected static string $resource = MealResource::class;

    protected static ?string $title = 'Corriger le repas';

    /**
     * Le formulaire est long : ses boutons restent visibles en bas de l'écran.
     */
    public static bool $formActionsAreSticky = true;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * Lignes du repas avant correction : seules les lignes ajoutées ou modifiées
     * enrichissent la table de référence.
     *
     * @var array<int, array{kcal: string, protein_g: string}>
     */
    private array $empreintesAvant = [];

    protected function beforeSave(): void
    {
        /** @var Meal $repas */
        $repas = $this->getRecord();
        $this->empreintesAvant = MealRecorder::empreintes($repas);
    }

    protected function afterSave(): void
    {
        /** @var Meal $repas */
        $repas = $this->getRecord();
        MealResource::signalerLignesEcartees(MealRecorder::finaliser($repas, $this->empreintesAvant));
    }

    protected function getRedirectUrl(): string
    {
        return TableauDeBord::getUrl();
    }
}
