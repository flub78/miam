<?php

namespace App\Filament\App\Resources\Meals\Pages;

use App\Filament\App\Pages\TableauDeBord;
use App\Filament\App\Resources\Meals\Concerns\DiscuteDuRepas;
use App\Filament\App\Resources\Meals\MealResource;
use App\Models\Meal;
use App\Models\MenuItem;
use App\Services\MealRecorder;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

/**
 * Enregistrement d'un repas : le total suit les aliments détaillés et la table
 * de référence apprend des quantités précises (FR-23, FR-24).
 */
class CreateMeal extends CreateRecord
{
    use DiscuteDuRepas;

    protected static string $resource = MealResource::class;

    protected static bool $canCreateAnother = false;

    protected static ?string $title = 'Nouveau repas';

    /**
     * Le formulaire est long : ses boutons restent visibles en bas de l'écran.
     */
    public static bool $formActionsAreSticky = true;

    /**
     * Reprise d'un repas du menu de la semaine (FR-55) : moment, description et
     * calories indicatives pré-remplis, à ajuster avant d'enregistrer. Un repas
     * de menu introuvable (supprimé, ou d'un autre utilisateur) est signalé.
     */
    protected function afterFill(): void
    {
        $identifiant = request()->query('repas_du_menu');

        if ($identifiant === null) {
            return;
        }

        $repasDuMenu = MenuItem::query()->whereHas('weeklyMenu')->find($identifiant);

        if (! $repasDuMenu instanceof MenuItem) {
            Notification::make()->warning()->title('Repas du menu introuvable')->body('Il a peut-être été supprimé : saisissez le repas normalement.')->send();

            return;
        }

        $this->data['moment'] = $repasDuMenu->moment;
        $this->data['description'] = $repasDuMenu->description;
        $this->data['estimated_kcal'] = $repasDuMenu->indicative_kcal;

        Notification::make()->info()->title('Repris du menu')->body('Ajustez la date, la description ou les calories si le repas réel diffère du menu, puis enregistrez.')->send();
    }

    protected function afterCreate(): void
    {
        /** @var Meal $repas */
        $repas = $this->getRecord();
        MealResource::signalerLignesEcartees(MealRecorder::finaliser($repas));
    }

    protected function getRedirectUrl(): string
    {
        return TableauDeBord::getUrl();
    }
}
