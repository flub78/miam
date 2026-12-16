<?php

namespace Tests\Feature;

use App\Assistant\EstimationRepas;
use App\Assistant\PropositionMenu;
use Tests\TestCase;

/**
 * Les schémas de sortie structurée restent dans le sous-ensemble JSON Schema
 * accepté par les fournisseurs : Anthropic refuse par exemple `minimum` sur un
 * nombre (erreur 400). Les bornes sont appliquées par Miam à la traduction
 * de la réponse, pas par le schéma.
 */
class SchemasAssistantTest extends TestCase
{
    private const CONTRAINTES_REFUSEES = ['minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'minLength', 'maxLength', 'minItems', 'maxItems'];

    public function test_les_schemas_n_emploient_aucune_contrainte_refusee_par_les_fournisseurs(): void
    {
        foreach ([EstimationRepas::schema(), PropositionMenu::schema()] as $schema) {
            $this->assertSame([], $this->contraintes($schema->toArray()), $schema->name);
        }
    }

    /**
     * @param  array<mixed>  $noeud
     * @return list<string>
     */
    private function contraintes(array $noeud, string $chemin = ''): array
    {
        $trouvees = [];

        foreach ($noeud as $cle => $valeur) {
            if (in_array($cle, self::CONTRAINTES_REFUSEES, true)) {
                $trouvees[] = ltrim("{$chemin}.{$cle}", '.');
            }

            if (is_array($valeur)) {
                $trouvees = [...$trouvees, ...$this->contraintes($valeur, "{$chemin}.{$cle}")];
            }
        }

        return $trouvees;
    }
}
