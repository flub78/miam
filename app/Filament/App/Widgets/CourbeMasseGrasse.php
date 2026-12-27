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
 * le repère dépendent du sexe et de l'âge actuel : sans eux, ou avant 20 ans, la
 * courbe est seule.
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
        return 'Mesures saisies dans « Mensurations » et celles saisies avec une pesée, à corriger dans « Pesées ». '.$this->descriptionDesZones();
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
        $criteres = $this->criteresDesZones();

        if ($criteres !== null) {
            $repere = ZoneMasseGrasse::repere(...$criteres);
            $valeurs[] = $repere;
            $series[] = new Serie('Limite de la zone normale', array_fill(0, count($jours), $repere), couleur: Charte::TEINTE_4, pointilles: true, unite: $unite);
        }

        $marge = max(2, (max($valeurs) - min($valeurs)) * 0.2);

        return new JeuDeDonnees(
            $this->etiquettes($jours),
            $series,
            axeY: $unite,
            minimumY: max(0.0, floor(min($valeurs) - $marge)),
            maximumY: ceil(max($valeurs) + $marge),
            bandes: $criteres !== null ? ZoneMasseGrasse::bandes(...$criteres) : [],
        );
    }

    private function descriptionDesZones(): string
    {
        if ($this->profil()?->sex === null) {
            return 'Les zones dépendent du sexe et de l\'âge : renseignez-les dans « Mon profil ».';
        }

        $criteres = $this->criteresDesZones();

        if ($criteres === null) {
            return 'Les zones ne valent que pour un adulte : elles s\'affichent à partir de '.ZoneMasseGrasse::AGE_MINIMUM.' ans.';
        }

        [$sexe, $age] = $criteres;

        return 'Zones d\''.($sexe === Sex::Femme ? 'une femme' : 'un homme')." de {$age} ans ; en pointillés, la limite haute de la zone normale (".ZoneMasseGrasse::repere($sexe, $age).' %).';
    }

    /**
     * Sexe et âge actuel, `null` si les zones ne sont pas définies pour ce profil.
     *
     * @return ?array{Sex, int}
     */
    private function criteresDesZones(): ?array
    {
        $profil = $this->profil();

        if ($profil?->sex === null || $profil->birthdate->age < ZoneMasseGrasse::AGE_MINIMUM) {
            return null;
        }

        return [$profil->sex, $profil->birthdate->age];
    }

    private function profil(): ?Profile
    {
        return once(fn (): ?Profile => Profile::query()->first());
    }
}
