<?php

namespace App\Filament\App\Widgets;

use App\Enums\Sex;
use App\Enums\TypeHistorique;
use App\Enums\TypeMesure;
use App\Enums\ZoneMasseGrasse;
use App\Filament\App\Charte;
use App\Filament\App\Widgets\Concerns\JoursSuivis;
use App\Models\Profile;
use App\Models\SuspensionPeriod;
use App\Models\User;
use App\Services\ExportHistorique;
use App\Services\WeightTrend;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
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
    use JoursSuivis;

    protected ?string $heading = 'Masse grasse';

    protected bool $selecteurPeriode = true;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 8;

    protected ?string $emptyStateDescription = 'Saisissez votre masse grasse dans « Mensurations » ou avec une pesée pour voir apparaître la courbe.';

    public function getDescription(): string
    {
        return match ($this->sexe()) {
            Sex::Homme => 'Mesures saisies seules ou avec une pesée, sur les zones d\'un homme adulte ; en pointillés, la limite haute de la zone normale (20 %).',
            Sex::Femme => 'Mesures saisies seules ou avec une pesée. Les zones ne sont pas affichées : Miam ne connaît que celles des hommes.',
            null => 'Mesures saisies seules ou avec une pesée. Les zones dépendent du sexe : renseignez-le dans « Mon profil » (Miam ne connaît que celles des hommes).',
        };
    }

    protected function type(): TypeGraphique
    {
        return TypeGraphique::Courbe;
    }

    protected function jeuDeDonnees(?Periode $periode): JeuDeDonnees
    {
        $utilisateur = Auth::user();
        // moyenne du jour, comme pour les pesées
        $mesures = ! $utilisateur instanceof User ? new Collection : ExportHistorique::lignes($utilisateur, TypeHistorique::MassesGrasses)
            ->groupBy(fn (array $ligne): string => (string) $ligne[0])
            ->map(fn (Collection $duJour): float => round((float) $duJour->avg(fn (array $ligne): float => (float) $ligne[1]), 1));
        $premier = $mesures->keys()->first();
        $jours = $this->joursDepuis($premier === null ? null : CarbonImmutable::parse($premier), $periode);
        $masses = array_map(fn (CarbonImmutable $jour): ?float => $mesures->get($jour->toDateString()), $jours);
        $valeurs = array_filter($masses, fn (?float $masse): bool => $masse !== null);

        if ($valeurs === []) {
            $this->inviterAElargir($mesures->isNotEmpty());

            return JeuDeDonnees::vide();
        }

        $unite = TypeMesure::MasseGrasse->unite();
        $suspensions = new WeightTrend(new Collection, SuspensionPeriod::query()->get());
        $series = [new Serie('Masse grasse', $masses, couleur: Charte::TEINTE_3, couleursParPoint: $this->couleursDesPoints($suspensions, $jours, Charte::TEINTE_3), unite: $unite)];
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
        return Profile::query()->first()?->sex;
    }
}
