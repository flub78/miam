<?php

namespace App\Assistant;

use App\Models\User;
use Illuminate\Support\Str;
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

    /**
     * Plafond de jetons de la réponse : le défaut de la brique (1 024) coupait
     * les réponses réelles, pourtant demandées concises.
     */
    public const JETONS_MAX = 4000;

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
                'historique' => self::historiqueBorne($historique),
                'question' => $question,
                'avecImage' => $cheminPhoto !== null,
            ])
            ->jetonsMax(self::JETONS_MAX);

        if ($cheminPhoto !== null) {
            $requete->image($cheminPhoto);
        }

        return $requete->executer();
    }

    /**
     * Derniers messages de la conversation, chacun tronqué : la taille de
     * l'appel reste bornée quelle que soit la longueur des échanges.
     *
     * @param  list<array{role: string, texte: string}>  $historique
     * @return list<array{role: string, texte: string}>
     */
    private static function historiqueBorne(array $historique): array
    {
        $longueur = max(1, (int) config('miam.assistant.longueur_message', 4000));

        return array_map(
            fn (array $message): array => ['role' => $message['role'], 'texte' => Str::limit($message['texte'], $longueur)],
            array_slice($historique, -max(0, (int) config('miam.assistant.echanges', 10))),
        );
    }
}
