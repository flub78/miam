<?php

namespace App\Filament\App\Pages;

use App\Models\HabitAnalysis;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Analyse des habitudes (FR-49) : le document vivant de l'utilisateur (freins,
 * leviers, hypothèses à tester, stratégies), en Markdown, que l'assistant lit
 * (FR-45). Un seul document par utilisateur, créé au premier enregistrement.
 * Lecture, droits et modification : brique `laraskel-markdown`, d'après la
 * déclaration de {@see HabitAnalysis::declarerTexte()}.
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
}
