<?php

namespace App\Assistant;

use App\Models\User;
use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\ReponseLlm;

/**
 * Cas d'usage « dialogue de coaching » (FR-44 à FR-46) : une question, avec
 * une photo facultative, posée à l'assistant diététicien qui reçoit le contexte
 * de l'utilisateur (FR-45) et les derniers échanges de la conversation.
 *
 * La brique envoie un seul message par appel : les échanges précédents sont
 * repris dans le gabarit, bornés à `miam.assistant.echanges` messages pour
 * limiter la taille (et le coût) de chaque appel.
 */
final class Coaching
{
    public const CAS_USAGE = 'coaching';

    public function __construct(private readonly Assistant $assistant) {}

    /**
     * @param  list<array{role: string, texte: string}>  $historique  messages précédents, du plus ancien au plus récent ; rôle « utilisateur » ou « assistant »
     *
     * @throws EchecLlm assistant indisponible ou non configuré (message prêt à afficher)
     */
    public function repondre(User $utilisateur, array $historique, string $question, ?string $cheminPhoto): ReponseLlm
    {
        $question = trim($question);

        if ($question === '') {
            throw new EchecLlm('Écrivez votre question à l\'assistant.');
        }

        ModeleBranche::verifier($this->assistant);

        $requete = $this->assistant->pour(self::CAS_USAGE)
            ->systeme('dieteticien', ['contexte' => AssistantContext::depuisConfiguration()->pour($utilisateur)])
            ->gabarit('coaching', [
                'historique' => array_slice($historique, -max(0, (int) config('miam.assistant.echanges', 10))),
                'question' => $question,
                'avecImage' => $cheminPhoto !== null,
            ]);

        if ($cheminPhoto !== null) {
            $requete->image($cheminPhoto);
        }

        return $requete->executer();
    }
}
