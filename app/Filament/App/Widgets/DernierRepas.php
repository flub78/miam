<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\Meals\MealResource;
use App\Models\Meal;
use Filament\Widgets\Widget;

/**
 * Dernier repas en date, à ouvrir pour le corriger (FR-78). Absent sans repas.
 */
class DernierRepas extends Widget
{
    protected static ?int $sort = -5;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.app.widgets.dernier-repas';

    public static function canView(): bool
    {
        return Meal::query()->exists();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $repas = Meal::query()->latest('eaten_at')->latest('id')->first();

        return [
            'repas' => $repas,
            'quand' => match (true) {
                $repas === null => null,
                $repas->eaten_at->isToday() => "Aujourd'hui",
                $repas->eaten_at->isYesterday() => 'Hier',
                default => ucfirst($repas->eaten_at->translatedFormat('l j F')),
            },
            'url' => $repas === null ? null : MealResource::getUrl('edit', ['record' => $repas]),
        ];
    }
}
