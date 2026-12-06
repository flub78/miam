<?php

namespace App\Assistant;

use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;

/**
 * Garde commune aux fonctionnalités de l'assistant : sans modèle de langage
 * branché (fournisseur « simulation » de la brique), Miam refuse la demande
 * avec un message explicite plutôt que de présenter une réponse fictive comme
 * un conseil ou une estimation.
 */
final class ModeleBranche
{
    /**
     * @throws EchecLlm assistant non configuré
     */
    public static function verifier(Assistant $assistant): void
    {
        if ($assistant->estSimule()) {
            throw new EchecLlm('L\'assistant n\'est pas configuré sur ce serveur (aucun modèle de langage branché) : l\'administrateur doit renseigner LARASKEL_LLM_FOURNISSEUR, LARASKEL_LLM_MODELE et la clé d\'API du fournisseur.');
        }
    }
}
