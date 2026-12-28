<?php

namespace Tests\Feature;

use App\Assistant\EstimationRepas;
use App\Assistant\PropositionMenu;
use Prism\Prism\Schema\ObjectSchema;
use Tests\TestCase;

/**
 * Les schémas de sortie structurée restent dans le sous-ensemble JSON Schema
 * accepté par les fournisseurs : Anthropic refuse par exemple `minimum` sur un
 * nombre, ou une énumération qui admet null (erreur 400). Les bornes sont appliquées par Miam à la traduction
 * de la réponse, pas par le schéma. Toute classe de `App\Assistant` dotée d'une
 * méthode `schema()` est contrôlée, sans inscription.
 */
class SchemasAssistantTest extends TestCase
{
    private const CONTRAINTES_REFUSEES = ['minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'minLength', 'maxLength', 'minItems', 'maxItems'];

    public function test_les_schemas_n_emploient_aucune_contrainte_refusee_par_les_fournisseurs(): void
    {
        $schemas = $this->schemas();

        $this->assertArrayHasKey(EstimationRepas::class, $schemas);
        $this->assertArrayHasKey(PropositionMenu::class, $schemas);

        foreach ($schemas as $classe => $schema) {
            $this->assertSame([], $this->contraintes($schema->toArray()), $classe);
        }
    }

    /**
     * @return array<class-string, ObjectSchema>
     */
    private function schemas(): array
    {
        $schemas = [];

        foreach (glob(app_path('Assistant/*.php')) ?: [] as $fichier) {
            $classe = 'App\\Assistant\\'.basename($fichier, '.php');

            if (method_exists($classe, 'schema')) {
                $schemas[$classe] = $classe::schema();
            }
        }

        return $schemas;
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

            if ($cle === 'enum' && is_array($valeur) && in_array(null, $valeur, true)) {
                $trouvees[] = ltrim("{$chemin}.enum (null)", '.');
            }

            if (is_array($valeur)) {
                $trouvees = [...$trouvees, ...$this->contraintes($valeur, "{$chemin}.{$cle}")];
            }
        }

        return $trouvees;
    }
}
