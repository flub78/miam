<?php

namespace App\Assistant;

use App\Models\User;
use Illuminate\Support\Str;
use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\Models\EchangeLlm;
use Laraskel\Llm\ReponseLlm;

/**
 * Cas d'usage « dialogue de coaching » (FR-44 à FR-46) : une question, avec
 * une photo facultative, posée à l'assistant diététicien qui reçoit une synthèse
 * du suivi de l'utilisateur (FR-45) et les derniers échanges de la conversation.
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
            ->systeme('dieteticien', ['contexte' => AssistantContext::depuisConfiguration()->pourCoaching($utilisateur)])
            ->gabarit('coaching', [
                'historique' => self::historiqueBorne($historique),
                'question' => $question,
                'avecImage' => $cheminPhoto !== null,
            ])
            ->jetonsMax(self::JETONS_MAX);

        if ($cheminPhoto !== null) {
            $requete->image($cheminPhoto);
        }

        $reponse = $requete->executer();

        // le journal technique, lisible par l'administrateur, ne garde pas le texte des
        // conversations : il resterait après leur suppression (FR-86)
        EchangeLlm::query()->whereKey($reponse->echangeId)->update(['extrait_reponse' => null]);

        return $reponse;
    }

    /**
     * Derniers messages de la conversation, chacun tronqué : la taille de
     * l'appel reste bornée quelle que soit la longueur des échanges. Le tout
     * dernier, auquel la question fait suite, garde plus de texte, et sa fin :
     * une réponse coupée doit pouvoir être poursuivie.
     *
     * @param  list<array{role: string, texte: string}>  $historique
     * @return list<array{role: string, texte: string}>
     */
    public static function historiqueBorne(array $historique): array
    {
        $nombre = max(0, (int) config('miam.assistant.echanges', 6));

        if ($nombre === 0 || $historique === []) {
            return [];
        }

        $longueur = max(1, (int) config('miam.assistant.longueur_message', 1000));
        $messages = array_slice($historique, -$nombre);
        $dernier = array_pop($messages);

        return [
            ...array_map(fn (array $message): array => ['role' => $message['role'], 'texte' => Str::limit($message['texte'], $longueur)], $messages),
            ['role' => $dernier['role'], 'texte' => self::sansMilieu($dernier['texte'], max(2, (int) config('miam.assistant.longueur_dernier_message', 4000)))],
        ];
    }

    /**
     * Texte réduit à son début et à sa fin s'il dépasse la longueur donnée.
     */
    private static function sansMilieu(string $texte, int $longueur): string
    {
        if (mb_strlen($texte) <= $longueur) {
            return $texte;
        }

        $moitie = intdiv($longueur, 2);

        return mb_substr($texte, 0, $moitie)."\n[…]\n".mb_substr($texte, -$moitie);
    }
}
