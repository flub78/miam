<?php

namespace App\Filament\App\Widgets;

use App\Services\ReviewSchedule;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

/**
 * Bilan dû (FR-37) : signalé en tête du tableau de bord, où mène la connexion,
 * avec le choix de le faire ou de le reporter. Absent si aucun bilan n'est dû.
 */
class RappelBilan extends Widget
{
    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.app.widgets.rappel-bilan';

    public static function canView(): bool
    {
        return ReviewSchedule::utilisateurCourant()->estDu(CarbonImmutable::today());
    }

    public function reporter(): void
    {
        $date = ReviewSchedule::reporter(CarbonImmutable::today());

        Notification::make()->success()->title('Bilan reporté au '.$date->format('d/m/Y'))->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $calendrier = ReviewSchedule::utilisateurCourant();

        return [
            'du' => $calendrier->estDu(CarbonImmutable::today()),
            'retard' => (int) $calendrier->prochain()?->diffInDays(CarbonImmutable::today()),
        ];
    }
}
