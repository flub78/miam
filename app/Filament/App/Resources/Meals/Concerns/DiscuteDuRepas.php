<?php

namespace App\Filament\App\Resources\Meals\Concerns;

use Livewire\Attributes\Locked;

/**
 * Discussion avec l'assistant sur le repas en cours de saisie (FR-74). Comme
 * celle de la page « Assistant », elle vit dans la page et n'est ni enregistrée
 * ni modifiable depuis le navigateur.
 */
trait DiscuteDuRepas
{
    /**
     * Messages, du plus ancien au plus récent.
     *
     * @var list<array{role: string, texte: string, changements: list<string>, mention: ?string}>
     */
    #[Locked]
    public array $messagesDuRepas = [];
}
