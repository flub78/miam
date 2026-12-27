<?php

namespace App\Filament\App\Widgets;

use App\Enums\Sex;
use App\Enums\TypeMesure;
use App\Enums\ZoneMasseGrasse;
use App\Filament\App\Charte;
use App\Filament\App\Widgets\Concerns\MensurationsParJour;
use App\Models\Profile;
use Laraskel\Charts\Donnees\JeuDeDonnees;
use Laraskel\Charts\Donnees\Serie;
use Laraskel\Charts\Periode;
use Laraskel\Charts\TypeGraphique;
use Laraskel\Charts\Widgets\Graphique;

/**
 * Courbe de la masse grasse (FR-66), saisie seule ou avec une pesée. Les zones et
 * le repère de `pdp` ne valent que pour un homme : sinon, la courbe est seule.
 */
class CourbeMasseGrasse extends Graphique
{
    use MensurationsParJour;

    protected ?string $heading = 'Masse grasse';

    protected bool $selecteurPeriode = true;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 8;

    protected ?string $emptyStateDescription = 'Saisissez votre masse grasse dans « Mensurations » ou avec une pesée pour voir apparaître la courbe.';

    public function getDescription(): string
    {
        return 'Mesures saisies dans « Mensurations » et celles saisies avec une pesée, à corriger dans « Pesées ». '.match ($this->sexe()) {
            Sex::Homme => 'Zones d\'un homme adulte ; en pointillés, la limite haute de la zone normale (20 %).',
            Sex::Femme => 'Les zones ne sont pas affichées : Miam ne connaît que celles des hommes.',
            null => 'Les zones dépendent du sexe : renseignez-le dans « Mon profil » (Miam ne connaît que celles des hommes).',
        };
    }

    protected function type(): TypeGraphique
    {
        return TypeGraphique::Courbe;
    }

    protected function jeuDeDonnees(?Periode $periode): JeuDeDonnees
    {
        $mesures = $this->mesuresParJour(TypeMesure::MasseGrasse);
        $jours = $this->joursMesures($mesures, $periode);
        $masses = $this->valeursAlignees($mesures, $jours);
        $valeurs = array_filter($masses, fn (?float $masse): bool => $masse !== null);

        if ($valeurs === []) {
            $this->inviterAElargir($mesures->isNotEmpty());

            return JeuDeDonnees::vide();
        }

        $unite = TypeMesure::MasseGrasse->unite();
        $series = [new Serie('Masse grasse', $masses, couleur: Charte::TEINTE_3, couleursParPoint: $this->couleursDesMesures($jours, Charte::TEINTE_3), unite: $unite)];
        $avecZones = $this->sexe() === Sex::Homme;

        if ($avecZones) {
            $valeurs[] = ZoneMasseGrasse::REPERE;
            $series[] = new Serie('Limite de la zone normale', array_fill(0, count($jours), ZoneMasseGrasse::REPERE), couleur: Charte::TEINTE_4, pointilles: true, unite: $unite);
        }

        $marge = max(2, (max($valeurs) - min($valeurs)) * 0.2);

        return new JeuDeDonnees(
            $this->etiquettes($jours),
            $series,
            axeY: $unite,
            minimumY: max(0.0, floor(min($valeurs) - $marge)),
            maximumY: ceil(max($valeurs) + $marge),
            bandes: $avecZones ? ZoneMasseGrasse::bandes() : [],
        );
    }

    private function sexe(): ?Sex
    {
        return once(fn (): ?Sex => Profile::query()->first()?->sex);
    }
}
